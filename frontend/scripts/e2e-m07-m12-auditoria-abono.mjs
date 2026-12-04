import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m07_m12_auditoria_abono_meta.json'), 'utf8'))
const pdfComprobante = join(here, '../test-fixtures/comprobante-e2e.pdf')

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m07_m12_auditoria_abono.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (c) => (c === 0 ? resolveP() : reject(new Error('prepare'))))
  })
}

async function abrirPeriodo(page, mes) {
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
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

async function login(page, email, password, redirect = '/directorio/aportes') {
  await page.goto(`http://127.0.0.1:5173/login?perfil=directorio&redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
}

const browser = await chromium.launch({ headless: true })
try {
  if (!process.env.M11_E2E_SKIP_PREPARE) await prepare()

  const page = await browser.newPage()
  await login(page, meta.auditoria_email, meta.auditoria_password)
  await abrirPeriodo(page, meta.periodo)
  await page.getByTestId('aportes-abono-panel').waitFor({ timeout: 20_000 })
  const abonoAdj = page.getByTestId('aportes-abono-adjuntar')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/directorio/documentos') && r.request().method() === 'POST' && r.ok()),
    abonoAdj.setInputFiles(pdfComprobante),
  ])
  await page.getByTestId('aportes-abono-monto').fill('75000')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/abonos') && r.request().method() === 'POST' && r.ok()),
    page.getByTestId('aportes-abono-registrar').click(),
  ])
  await page.getByTestId('aportes-movimientos-panel').waitFor({ timeout: 15_000 })
  await page.getByTestId('aportes-revertir-abono').first().click()
  await page.getByTestId('aportes-reverso-motivo').fill('Reverso E2E M12')
  const revAdj = page.getByTestId('aportes-reverso-adjuntar')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/directorio/documentos') && r.request().method() === 'POST' && r.ok()),
    revAdj.setInputFiles(pdfComprobante),
  ])
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/revertir') && r.request().method() === 'POST' && r.ok()),
    page.getByTestId('aportes-reverso-confirmar').click(),
  ])

  await page.goto('http://127.0.0.1:5173/directorio/auditoria', { waitUntil: 'networkidle' })
  await page.getByTestId('filtro-auditoria-modulo').fill('M07')
  await page.getByTestId('filtro-auditoria-accion').fill('ABONO_REGISTRADO')
  const listResp = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/auditoria/eventos') && r.ok()),
    page.getByTestId('auditoria-buscar').click(),
  ]).then(([r]) => r)
  const listJson = await listResp.json()
  if (!(listJson.data ?? []).some((e) => e.accion === 'ABONO_REGISTRADO')) {
    throw new Error('API sin ABONO_REGISTRADO en bitácora M07')
  }
  const filaAbono = page.getByTestId('auditoria-listado').locator('tr').filter({ hasText: 'ABONO_REGISTRADO' }).first()
  await filaAbono.waitFor({ timeout: 15_000 })
  await filaAbono.getByTestId('auditoria-abrir').click()
  await page.getByTestId('auditoria-detalle').waitFor()

  await page.getByTestId('filtro-auditoria-accion').fill('REVERSO_REGISTRADO')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/auditoria/eventos') && r.ok()),
    page.getByTestId('auditoria-buscar').click(),
  ])
  const filaRev = page.getByTestId('auditoria-listado').locator('tr').filter({ hasText: 'REVERSO_REGISTRADO' }).first()
  await filaRev.waitFor({ timeout: 15_000 })
  await filaRev.getByTestId('auditoria-abrir').click()
  await page.getByTestId('auditoria-detalle').waitFor()

  console.log('E2E_M07_M12_AUDITORIA_ABONO_OK')
  await page.close()
} finally {
  await browser.close()
}