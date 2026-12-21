import { copyFileSync, readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawnSync } from 'node:child_process'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

if (process.env.M13_REPORTES_SKIP_PREPARE !== '1') {
  spawnSync('php', ['scripts/prepare_e2e_m10_m13_directorio_cartola.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
}

const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m10_m13_directorio_cartola_meta.json'), 'utf8'))
const targetDb = join(root, 'backend/database/database.sqlite')
copyFileSync(meta.sqlite, targetDb)

async function apiLogin(request, email, password) {
  const res = await request.post(`${apiBase}/api/auth/login`, {
    data: { email, password, perfil: 'directorio' },
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  })
  if (!res.ok()) throw new Error(`login ${email} ${res.status()}`)
  return (await res.json()).token
}

async function versionControl(request, token) {
  const res = await request.get(`${apiBase}/api/directorio/seguridad/politicas`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  if (!res.ok()) throw new Error(`politicas ${res.status()}`)
  return (await res.json()).meta.version_control
}

async function revocarExportacion(request) {
  const adminToken = await apiLogin(request, meta.admin_email, meta.admin_password)
  const auth = { Authorization: `Bearer ${adminToken}`, Accept: 'application/json' }
  let vc = await versionControl(request, adminToken)
  const borrador = await request.post(`${apiBase}/api/directorio/seguridad/politicas`, {
    headers: { ...auth, 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-m13-rep-borrador' },
    data: { version_control: vc, motivo: 'E2E reportes quitar exportación' },
  })
  if (!borrador.ok()) throw new Error(`borrador ${borrador.status()}`)
  const b = await borrador.json()
  const borradorId = b.data.politica_id
  let revision = b.data.revision
  vc = b.data.version_control ?? vc
  const patch = await request.patch(`${apiBase}/api/directorio/seguridad/politicas/${borradorId}`, {
    headers: { ...auth, 'Content-Type': 'application/json' },
    data: {
      version_control: vc,
      revision,
      rol_permisos_quitar: [{ rol_codigo: 'FUNCIONAL_REF', permiso_codigo: 'reportes.reporte.exportar' }],
    },
  })
  if (!patch.ok()) throw new Error(`patch ${patch.status()}`)
  const p = await patch.json()
  revision = p.data.revision
  vc = p.data.version_control ?? vc
  const pub = await request.post(`${apiBase}/api/directorio/seguridad/politicas/${borradorId}/publicar`, {
    headers: { ...auth, 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-m13-rep-publicar' },
    data: {
      version_control: vc,
      revision,
      evidencia_id: meta.evidencia_publicacion ?? 91099,
      motivo: 'E2E revocar reportes.reporte.exportar',
    },
  })
  if (!pub.ok()) throw new Error(`publicar ${pub.status()}`)
}

async function uiLogin(page, email, password) {
  await page.goto(`${webBase}/login?perfil=directorio&redirect=${encodeURIComponent('/directorio/reportes')}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await page.getByRole('button', { name: 'Ingresar' }).click()
  await page.waitForURL((url) => url.pathname.includes('/directorio/reportes'), { timeout: 20000 })
}

async function launchChromium() {
  try {
    return await chromium.launch({ headless: true })
  } catch {
    return await chromium.launch({ headless: true, channel: 'chrome' })
  }
}

const browser = await launchChromium()
try {
  const ctx = await browser.newContext()
  const page = await ctx.newPage()
  await uiLogin(page, meta.directorio_email, meta.directorio_password)
  await page.waitForSelector('[data-testid="reportes-centro"]')
  await page.getByTestId('reportes-socio').selectOption(String(meta.socio_id))
  await page.getByTestId('reportes-seccion').getByLabel('Salud (reembolsos)').check()
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
  const preview = await page.getByTestId('reportes-vista-previa').innerText()
  if (!preview.includes(String(meta.anio))) throw new Error('Vista previa sin año: ' + preview.slice(0, 200))

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }
  const exportar = await page.request.post(`${apiBase}/api/directorio/socios/${meta.socio_id}/reportes/cartola`, {
    headers: { ...headers, 'Idempotency-Key': 'e2e-reportes-dir' },
    data: {
      tipo: 'CARTOLA_SOCIO',
      anio: meta.anio,
      secciones: ['salud'],
      revision_cartola: meta.revision_cartola,
    },
  })
  if (!exportar.ok()) throw new Error('export ' + exportar.status())
  const reporteId = (await exportar.json()).data.reporte_id

  await page.getByTestId('reportes-exportar').click()
  await page.waitForTimeout(1500)

  await revocarExportacion(ctx.request)
  await page.context().clearCookies()
  await page.evaluate(() => localStorage.clear())
  await uiLogin(page, meta.directorio_email, meta.directorio_password)
  await page.waitForSelector('[data-testid="reportes-socio"]')
  await page.getByTestId('reportes-socio').selectOption(String(meta.socio_id))
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 15000 })
  const disabledExport = await page.getByTestId('reportes-exportar').isDisabled()
  if (!disabledExport) throw new Error('Exportar debería estar deshabilitado sin reportes.reporte.exportar')

  if (process.env.M13_REPORTES_MUNICIPAL === '1') {
    const teso = await browser.newPage()
    await teso.goto(`${webBase}/login?perfil=directorio`)
    await teso.getByLabel('Correo').fill('tesoreria@peralillo.demo')
    await teso.getByLabel('Contraseña').fill('Peralillo2026')
    await teso.getByRole('button', { name: 'Ingresar' }).click()
    await teso.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 20000 })
    const navTeso = await teso.locator('nav').innerText()
    if (navTeso.includes('Reportes')) throw new Error('Tesorería no debe ver Reportes')
    await teso.goto(`${webBase}/directorio/reportes`)
    await teso.waitForSelector('[data-testid="reportes-sin-permiso"]', { timeout: 10000 })
    await teso.close()
  }

  await ctx.close()
  console.log(`E2E_M13_REPORTES_DIRECTORIO_OK socio=${meta.socio_id} reporte=${reporteId} export_revocado_ui=1`)
} finally {
  await browser.close()
}