import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m10_m13_directorio_cartola_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

const adminEmail = meta.admin_email ?? 'admin.pol@synth'
const adminPassword = meta.admin_password ?? 'synth-test'
const evidenciaId = meta.evidencia_publicacion ?? 91099

async function login(page, email, password, redirect) {
  await page.goto(`${webBase}/login?perfil=directorio&redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
}

async function apiLogin(request, email, password) {
  const res = await request.post(`${apiBase}/api/auth/login`, {
    data: { email, password, perfil: 'directorio' },
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  })
  if (!res.ok()) throw new Error(`login ${email} ${res.status()}`)
  const body = await res.json()
  return body.token
}

async function versionControl(request, token) {
  const res = await request.get(`${apiBase}/api/directorio/seguridad/politicas`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  if (!res.ok()) throw new Error(`politicas ${res.status()}`)
  const body = await res.json()
  return body.meta.version_control
}

async function revocarExportacionDesdeAdmin(request) {
  const adminToken = await apiLogin(request, adminEmail, adminPassword)
  const auth = { Authorization: `Bearer ${adminToken}`, Accept: 'application/json' }
  let vc = await versionControl(request, adminToken)

  const borrador = await request.post(`${apiBase}/api/directorio/seguridad/politicas`, {
    headers: { ...auth, 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-m10-m13-borrador' },
    data: { version_control: vc, motivo: 'E2E quitar exportación cartola directorio' },
  })
  if (!borrador.ok()) throw new Error(`borrador ${borrador.status()}`)
  const borradorBody = await borrador.json()
  const borradorId = borradorBody.data.politica_id
  const revision = borradorBody.data.revision
  vc = borradorBody.data.version_control ?? vc

  const patch = await request.patch(`${apiBase}/api/directorio/seguridad/politicas/${borradorId}`, {
    headers: { ...auth, 'Content-Type': 'application/json' },
    data: {
      version_control: vc,
      revision,
      rol_permisos_quitar: [{ rol_codigo: 'FUNCIONAL_REF', permiso_codigo: 'reportes.reporte.exportar' }],
    },
  })
  if (!patch.ok()) throw new Error(`patch matriz ${patch.status()}`)
  const patchBody = await patch.json()
  const revisionNueva = patchBody.data.revision
  vc = patchBody.data.version_control ?? vc

  const pub = await request.post(`${apiBase}/api/directorio/seguridad/politicas/${borradorId}/publicar`, {
    headers: { ...auth, 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-m10-m13-publicar' },
    data: {
      version_control: vc,
      revision: revisionNueva,
      evidencia_id: evidenciaId,
      motivo: 'E2E revocar reportes.reporte.exportar en vigente',
    },
  })
  if (!pub.ok()) throw new Error(`publicar ${pub.status()}`)
}

async function esperarReporteListo(request, token, reporteId) {
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' }
  for (let i = 0; i < 30; i++) {
    const res = await request.get(`${apiBase}/api/directorio/reportes/${reporteId}`, { headers })
    if (!res.ok()) throw new Error(`consulta reporte ${res.status()}`)
    const body = await res.json()
    if (body.data?.estado === 'LISTO' && body.data?.descarga_disponible) return
    await new Promise((r) => setTimeout(r, 200))
  }
  throw new Error('reporte no LISTO a tiempo')
}

const browser = await chromium.launch({ headless: true })
try {
  const ctx = await browser.newContext()
  const page = await ctx.newPage()
  const ficha = `/directorio/socios/${meta.socio_id}`
  await login(page, meta.directorio_email, meta.directorio_password, ficha)
  await page.goto(`${webBase}${ficha}`, { waitUntil: 'networkidle' })
  await page.getByRole('heading', { name: /Cartola/ }).waitFor({ timeout: 15_000 })

  await page.getByRole('group', { name: 'Sección cartola' }).getByRole('button', { name: 'Ayudas' }).click()
  await page.getByRole('group', { name: 'Sección cartola' }).getByRole('button', { name: 'Salud' }).click()

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const authHeaders = { Authorization: `Bearer ${token}`, Accept: 'application/json' }

  const resumen = await page.request.get(`${apiBase}/api/directorio/socios/${meta.socio_id}/cartola/resumen?anio=${meta.anio}`, {
    headers: authHeaders,
  })
  if (!resumen.ok()) throw new Error(`resumen ${resumen.status()}`)
  const resumenBody = await resumen.json()
  if (resumenBody.data?.salud?.consumo_neto_clp !== meta.consumo_esperado) {
    throw new Error(`consumo=${resumenBody.data?.salud?.consumo_neto_clp}`)
  }

  const ajeno = await page.request.get(`${apiBase}/api/directorio/socios/99999/cartola/resumen?anio=${meta.anio}`, {
    headers: authHeaders,
  })
  if (ajeno.status() !== 404) throw new Error(`esperaba 404 ajeno, got ${ajeno.status()}`)

  const exportar = await page.request.post(
    `${apiBase}/api/directorio/socios/${meta.socio_id}/reportes/cartola`,
    {
      headers: {
        ...authHeaders,
        'Idempotency-Key': 'e2e-dir-cartola-rev',
        'Content-Type': 'application/json',
      },
      data: {
        tipo: 'CARTOLA_SOCIO',
        anio: meta.anio,
        secciones: ['salud'],
        revision_cartola: meta.revision_cartola,
      },
    },
  )
  if (!exportar.ok()) throw new Error(`export ${exportar.status()}`)
  const reporteId = (await exportar.json()).data.reporte_id
  await esperarReporteListo(page.request, token, reporteId)

  const adminCtx = await browser.newContext()
  await revocarExportacionDesdeAdmin(adminCtx.request)

  const descBloqueada = await page.request.get(`${apiBase}/api/directorio/reportes/${reporteId}/descarga`, {
    headers: authHeaders,
  })
  if (descBloqueada.status() !== 403) {
    throw new Error(`descarga bloqueada esperaba 403, got ${descBloqueada.status()}`)
  }
  const ct = descBloqueada.headers()['content-type'] ?? ''
  const raw = await descBloqueada.body()
  if (raw.length > 512 || ct.includes('spreadsheet') || ct.includes('octet-stream')) {
    throw new Error(`descarga entregó bytes (${raw.length}) ct=${ct}`)
  }

  const resumen2 = await page.request.get(`${apiBase}/api/directorio/socios/${meta.socio_id}/cartola/resumen?anio=${meta.anio}`, {
    headers: authHeaders,
  })
  if (!resumen2.ok()) throw new Error(`resumen tras revocación ${resumen2.status()}`)

  await page.getByRole('button', { name: 'Exportar Excel' }).click()
  await page.waitForTimeout(800)

  await adminCtx.close()
  await page.close()
  await ctx.close()

  console.log(
    `E2E_M10_M13_DIRECTORIO_CARTOLA_OK socio=${meta.socio_id} reporte=${reporteId} descarga_revocada=403 lectura_cartola=200`,
  )
} finally {
  await browser.close()
}