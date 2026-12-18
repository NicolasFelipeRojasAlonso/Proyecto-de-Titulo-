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
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
  const previewAyudas = await page.getByTestId('reportes-vista-previa').innerText()
  if (meta.ayuda_esperada_clp && !previewAyudas.includes(String(meta.ayuda_esperada_clp).slice(0, 2))) {
    throw new Error('Vista previa ayudas sin importe demo esperado')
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
    `E2E_MUNICIPAL_DEMO_REPORTES_OK git=${git} socio=${meta.socio_id} ayudas_export_ok=1 tesoreria_consulta=1`,
  )
} finally {
  await browser.close()
}