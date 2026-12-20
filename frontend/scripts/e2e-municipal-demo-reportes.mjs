import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const metaPath =
  process.env.DEMO_MUNICIPAL_META_PATH ?? join(root, 'backend/database/.demo_municipal_peralillo_meta.json')
const meta = JSON.parse(readFileSync(metaPath, 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8010'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

function clpEs(valor) {
  return new Intl.NumberFormat('es-CL', {
    style: 'currency',
    currency: 'CLP',
    maximumFractionDigits: 0,
  }).format(valor)
}

async function launchChromium() {
  try {
    return await chromium.launch({ headless: true })
  } catch {
    return await chromium.launch({ headless: true, channel: 'chrome' })
  }
}

async function apiLogin(request, email, password) {
  const res = await request.post(`${apiBase}/api/auth/login`, {
    data: { email, password, perfil: 'directorio' },
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  })
  if (!res.ok()) throw new Error(`login ${email} ${res.status()}`)
  return (await res.json()).token
}

async function sesionUi(page, request, email, password, path = '/directorio/reportes') {
  const token = await apiLogin(request, email, password)
  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  await page.goto(`${webBase}${path}`)
}

const browser = await launchChromium()
try {
  const ctx = await browser.newContext()
  const page = await ctx.newPage()
  await sesionUi(page, ctx.request, meta.admin, meta.clave)
  await page.waitForSelector('[data-testid="reportes-centro"]')
  await page.getByTestId('reportes-socio').selectOption(String(meta.socio_id))
  await page.getByTestId('reportes-seccion').getByLabel('Salud (reembolsos)').check()
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
  const preview = await page.getByTestId('reportes-vista-previa').innerText()
  if (!preview.includes(String(meta.anio))) throw new Error('vista previa sin año')

  await page.getByTestId('reportes-seccion').getByLabel('Ayudas y bonos acreditados').check()
  if (meta.ayudas_mes_demo) {
    await page.getByTestId('reportes-mes').selectOption(String(meta.ayudas_mes_demo))
  }
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
  const bonosDemo = meta.bonos_demo_mes ?? []
  if (bonosDemo.length >= 2) {
    await page.waitForSelector('[data-testid="reportes-bono"]', { timeout: 5000 })
    const bono = bonosDemo[0]
    await page.getByTestId('reportes-bono').selectOption(String(bono.orden_id))
    await page.getByTestId('reportes-consultar').click()
    await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
    const previewFiltrada = await page.getByTestId('reportes-vista-previa').innerText()
    const importeBono = clpEs(bono.importe_clp)
    const importeOtro = bonosDemo[1]?.importe_clp ? clpEs(bonosDemo[1].importe_clp) : ''
    if (!previewFiltrada.includes(importeBono)) {
      throw new Error('Vista previa filtrada sin importe del bono seleccionado')
    }
    if (importeOtro && previewFiltrada.includes(importeOtro)) {
      throw new Error('Vista previa filtrada incluye el otro bono del mes')
    }
  }
  const exportAyudasEnabled = await page.getByTestId('reportes-exportar').isEnabled()
  if (!exportAyudasEnabled) throw new Error('RF-18: exportar ayudas/bonos debe estar habilitado para Administración')
  await page.getByTestId('reportes-exportar').click()
  await page.waitForTimeout(2000)

  const tesoCtx = await browser.newContext()
  const teso = await tesoCtx.newPage()
  await sesionUi(teso, tesoCtx.request, meta.tesoreria, meta.clave, '/directorio/reportes')
  await teso.goto(`${webBase}/directorio/reportes`)
  await teso.waitForSelector('[data-testid="reportes-centro"]', { timeout: 15000 })
  await teso.getByTestId('reportes-socio').selectOption(String(meta.socio_id))
  await teso.getByTestId('reportes-consultar').click()
  await teso.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
  const tesoExportDisabled = await teso.getByTestId('reportes-exportar').isDisabled()
  if (!tesoExportDisabled) throw new Error('Tesorería no debe exportar reportes')

  await teso.goto(`${webBase}/directorio/finanzas`)
  await teso.waitForURL((u) => u.pathname.includes('finanzas'), { timeout: 15000 })

  const git = meta.git_ref ?? 'unknown'
  console.log(
    `E2E_MUNICIPAL_DEMO_REPORTES_OK git=${git} socio=${meta.socio_id} ayudas_export_ok=1 bono_filtro_ok=${bonosDemo.length >= 2 ? 1 : 0} tesoreria_consulta=1`,
  )
} finally {
  await browser.close()
}