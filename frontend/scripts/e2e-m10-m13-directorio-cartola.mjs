import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m10_m13_directorio_cartola_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function login(page, email, password, redirect) {
  await page.goto(`http://127.0.0.1:5173/login?perfil=directorio&redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const ficha = `/directorio/socios/${meta.socio_id}`
  await login(page, meta.directorio_email, meta.directorio_password, ficha)
  await page.goto(`http://127.0.0.1:5173${ficha}`, { waitUntil: 'networkidle' })

  await page.getByRole('button', { name: 'Ayudas' }).click()
  await page.getByRole('button', { name: 'Salud' }).click()

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const resumen = await page.request.get(`${apiBase}/api/directorio/socios/${meta.socio_id}/cartola/resumen?anio=${meta.anio}`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!resumen.ok()) throw new Error(`resumen ${resumen.status()}`)
  if (resumen.json().then) {
    const body = await resumen.json()
    if (body.data?.salud?.consumo_neto_clp !== meta.consumo_esperado) {
      throw new Error(`consumo=${body.data?.salud?.consumo_neto_clp}`)
    }
  }

  const camila = await page.request.get(`${apiBase}/api/directorio/socios/99999/cartola/resumen?anio=${meta.anio}`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (camila.status() !== 404) throw new Error(`esperaba 404 ajeno, got ${camila.status()}`)

  const exportar = await page.request.post(
    `${apiBase}/api/directorio/socios/${meta.socio_id}/reportes/cartola`,
    {
      headers: {
        Authorization: `Bearer ${token}`,
        'Idempotency-Key': 'e2e-dir-cartola',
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

  const desc1 = await page.request.get(`${apiBase}/api/directorio/reportes/${reporteId}/descarga`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!desc1.ok()) throw new Error(`descarga1 ${desc1.status()}`)

  await page.getByRole('button', { name: 'Exportar Excel' }).click()
  await page.waitForTimeout(800)

  console.log(`E2E_M10_M13_DIRECTORIO_CARTOLA_OK socio=${meta.socio_id} reporte=${reporteId}`)
  await page.close()
} finally {
  await browser.close()
}