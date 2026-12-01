/**
 * CU-04 E2E: acreditar base incompleta y reemplazar por verificable desde UI.
 * Preparar: php backend/scripts/prepare_e2e_base_periodo.php
 */
import { execSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const meta = JSON.parse(readFileSync(join(here, '../../backend/database/.e2e_base_meta.json'), 'utf8'))
const sqlite = join(here, '../../backend/database/aportes_e2e_base.sqlite')

function contarMovimientosCaja() {
  const out = execSync(`sqlite3 "${sqlite}" "SELECT COUNT(*) FROM movimientos_financieros;"`, { encoding: 'utf8' })
  return Number(out.trim())
}

async function login(page) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/aportes')
  await page.getByLabel('Correo').fill('directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill('directorio123')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.status() === 200),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
}

async function abrirPeriodo(page, mes) {
  await page.getByTestId('aportes-filtro-desde').fill(mes)
  await page.getByTestId('aportes-filtro-hasta').fill(mes)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/aportes/periodos?') && r.status() === 200),
    page.getByTestId('aportes-filtrar').click(),
  ])
  await Promise.all([
    page.waitForResponse((r) => r.url().includes(`/periodos/${mes}`) && r.status() === 200),
    page.getByTestId('aportes-periodo-abrir').first().click(),
  ])
  await page.getByTestId('aportes-periodo-consulta').waitFor()
}

async function registrarBaseUi(page, documentoId) {
  await page.getByTestId('aportes-base-abrir-formulario').click()
  await page.getByTestId('aportes-base-documento').selectOption(String(documentoId))
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/bases') && r.request().method() === 'POST'),
    page.getByTestId('aportes-base-registrar').click(),
  ])
  await page.waitForResponse(
    (r) => r.url().includes(`/periodos/${meta.periodo}`) && r.request().method() === 'GET',
  )
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  const movAntes = contarMovimientosCaja()

  await login(page)
  await abrirPeriodo(page, meta.periodo)

  await page.getByTestId('aportes-base-panel').waitFor()
  await page.getByText('Sin base acreditada').waitFor()

  await registrarBaseUi(page, meta.documento_incompleto)
  await page.getByTestId('aportes-base-estado').getByText('INCOMPLETA').waitFor({ timeout: 15_000 })
  const vIncompleta = await page
    .getByTestId('aportes-periodo-consulta')
    .locator('p.muted')
    .first()
    .innerText()
  if (!vIncompleta.includes('v2')) throw new Error(`Versión esperada v2 tras base incompleta: ${vIncompleta}`)

  const versionHistorialInicial = 2
  await page.getByTestId('aportes-historial-mes').fill(meta.periodo)
  await page.getByTestId('aportes-historial-cargar').click()
  await page.getByTestId('aportes-historial-panel').getByRole('button', { name: 'Abrir' }).first().waitFor()

  await registrarBaseUi(page, meta.documento_verificable)
  await page.getByTestId('aportes-base-estado').getByText('VERIFICADA').waitFor({ timeout: 15_000 })
  const vVerificada = await page
    .getByTestId('aportes-periodo-consulta')
    .locator('p.muted')
    .first()
    .innerText()
  if (!vVerificada.includes('v3') || !vVerificada.includes('PENDIENTE')) {
    throw new Error(`Versión/consolidación tras base verificable: ${vVerificada}`)
  }

  await page.getByTestId('aportes-periodo-previsualizar').click()
  const prev = await page.waitForResponse((r) => r.url().includes('/conciliaciones/previsualizar'))
  const prevBody = await prev.json()
  const fila = (prevBody.data?.socios ?? []).find((s) => (s.run ?? '').includes('12.345.678-5'))
  if (!fila || fila.esperado_clp !== 15_000) {
    throw new Error(`Previsualización sin esperado 15.000: ${JSON.stringify(fila)}`)
  }
  const huella = prevBody.data?.huella
  if (!huella) throw new Error('Previsualización sin huella')
  console.log(`huella_prev_base_verificada=${huella}`)

  await page.getByTestId('aportes-historial-cargar').click()
  const histText = await page.getByTestId('aportes-historial-panel').innerText()
  if (!histText.includes(String(versionHistorialInicial))) {
    throw new Error('Historial sin snapshot de la base incompleta (versión anterior)')
  }
  await page
    .getByTestId('aportes-historial-panel')
    .locator('tr', { hasText: String(versionHistorialInicial) })
    .getByRole('button', { name: 'Abrir' })
    .click()
  const detalle = await page.getByTestId('aportes-historial-detalle').innerText()
  if (!/INCOMPLETA|PENDIENTE/i.test(detalle)) {
    throw new Error(`Snapshot histórico alterado: ${detalle.slice(0, 200)}`)
  }

  const movDespues = contarMovimientosCaja()
  if (movAntes !== movDespues) {
    throw new Error(`Caja alterada: movimientos antes=${movAntes} después=${movDespues}`)
  }

  console.log('E2E_APORTES_BASE_OK')
} finally {
  await browser.close()
}