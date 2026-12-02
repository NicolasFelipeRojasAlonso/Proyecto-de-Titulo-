import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m10_cartola_salud_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? webBase

async function login(page, email, password) {
  await page.goto(`${webBase}/login?perfil=socio&redirect=${encodeURIComponent('/socio/cartola')}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/socio/, { timeout: 15_000 })
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  await login(page, meta.elena_email, meta.elena_password)
  await page.goto(`${webBase}/socio/cartola`, { waitUntil: 'networkidle' })
  await page.getByTestId('cartola-export-panel').waitFor()
  await page.getByTestId('cartola-exportar-excel').waitFor()

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const rev = await page
    .request.get(`${apiBase}/api/socio/cartola/resumen?anio=${meta.anio}`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    .then((r) => r.json())
    .then((j) => j.data.revision_cartola)

  const creado = await page.request.post(`${apiBase}/api/socio/reportes`, {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: 'application/json',
      'Idempotency-Key': `e2e-m13-export-${Date.now()}`,
      'Content-Type': 'application/json',
    },
    data: {
      tipo: 'CARTOLA_SOCIO',
      anio: meta.anio,
      secciones: ['salud'],
      revision_cartola: rev,
    },
  })
  if (!creado.ok()) throw new Error(`Solicitud exportación falló (${creado.status()})`)
  const reporteId = (await creado.json()).data.reporte_id

  for (let i = 0; i < 40; i += 1) {
    const st = await page.request.get(`${apiBase}/api/socio/reportes/${reporteId}`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    const json = await st.json()
    if (json.data?.descarga_disponible) break
    if (json.data?.resultado_codigo === 'CAMBIO_DATOS') {
      throw new Error('Exportación invalidada por cambio de datos')
    }
    await new Promise((r) => setTimeout(r, 200))
  }

  const bin = await page.request.get(`${apiBase}/api/socio/reportes/${reporteId}/descarga`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!bin.ok()) throw new Error(`Descarga falló (${bin.status()})`)
  const body = await bin.body()
  if (body.length < 1000) throw new Error('XLSX demasiado pequeño')

  await page.getByTestId('cartola-exportar-excel').click()
  await page.waitForTimeout(500)

  console.log('E2E_M13_CARTOLA_EXPORT_SALUD_OK')
  await page.close()
} finally {
  await browser.close()
}