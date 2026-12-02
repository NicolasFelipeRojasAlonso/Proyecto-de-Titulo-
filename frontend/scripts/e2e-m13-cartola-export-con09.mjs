import { readFileSync, writeFileSync, mkdtempSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawnSync } from 'node:child_process'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m13_cartola_export_con09_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function loginApi(page, email, password) {
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email, password },
  })
  if (!login.ok()) throw new Error(`Login falló (${login.status()})`)
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=socio&redirect=${encodeURIComponent('/socio/cartola')}`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  await page.goto(`${webBase}/socio/cartola`, { waitUntil: 'domcontentloaded' })
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  await loginApi(page, meta.s02_email, meta.s02_password)

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  if (!token) throw new Error('Sin token de sesión')

  const me = await page.request.get(`${apiBase}/api/auth/me`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  const meJson = await me.json()
  if (!meJson.tiene_socio) {
    throw new Error('Sesión sin socio (reinicie artisan tras prepare sobre database.sqlite)')
  }
  const revSalud = await page
    .request.get(`${apiBase}/api/socio/cartola/resumen?anio=${meta.anio}`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    .then((r) => r.json())
    .then((j) => j.data.revision_cartola)

  const revAportes = await page
    .request.get(`${apiBase}/api/socio/cartola/aportes?anio=${meta.anio}&page=1`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    .then((r) => r.json())
    .then((j) => j.meta.revision_cartola)

  const aportesJson = await page
    .request.get(`${apiBase}/api/socio/cartola/aportes?anio=${meta.anio}&mes=9`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    .then((r) => r.json())
  const fila = aportesJson.data?.find((x) => x.periodo === meta.periodo)
  if (!fila || fila.estado_etiqueta !== 'En revisión') {
    throw new Error('S-02 no está en revisión antes de exportar')
  }
  if (fila.monto_ultimo_publicado_clp !== meta.monto_s02_ultimo_publicado_clp) {
    throw new Error('Último publicado distinto al esperado')
  }

  const creado = await page.request.post(`${apiBase}/api/socio/reportes`, {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: 'application/json',
      'Idempotency-Key': `e2e-m13-con09-export-${Date.now()}`,
      'Content-Type': 'application/json',
    },
    data: {
      tipo: 'CARTOLA_SOCIO',
      anio: meta.anio,
      secciones: ['salud', 'aportes'],
      revision_cartola: revSalud,
      revision_cartola_aportes: revAportes,
    },
  })
  if (!creado.ok()) throw new Error(`Solicitud exportación falló (${creado.status()})`)
  const reporteId = (await creado.json()).data.reporte_id

  for (let i = 0; i < 60; i += 1) {
    const st = await page.request.get(`${apiBase}/api/socio/reportes/${reporteId}`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    const json = await st.json()
    if (json.data?.descarga_disponible) break
    if (json.data?.resultado_codigo === 'CAMBIO_DATOS') {
      throw new Error('Exportación invalidada por cambio de datos')
    }
    await new Promise((r) => setTimeout(r, 250))
  }

  const bin = await page.request.get(`${apiBase}/api/socio/reportes/${reporteId}/descarga`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!bin.ok()) throw new Error(`Descarga falló (${bin.status()})`)
  const body = await bin.body()
  const dir = mkdtempSync(join(tmpdir(), 'm13-xlsx-'))
  const archivo = join(dir, 'cartola.xlsx')
  writeFileSync(archivo, body)

  const ver = spawnSync(
    'php',
    [
      join(root, 'backend/scripts/verify_e2e_m13_export_con09_xlsx.php'),
      archivo,
      meta.periodo,
      String(meta.monto_s02_ultimo_publicado_clp),
      String(meta.salud_monto_clp),
      String(meta.monto_s01_clp),
    ],
    { encoding: 'utf8' },
  )
  if (ver.status !== 0) {
    throw new Error(`Verificación XLSX falló:\n${ver.stdout}\n${ver.stderr}`)
  }

  console.log('E2E_M13_CARTOLA_EXPORT_CON09_OK')
  await page.close()
} finally {
  await browser.close()
}