import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m10_cartola_aportes_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? `${webBase}`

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
  const s02 = await browser.newPage()
  await login(s02, meta.s02_email, meta.s02_password)
  await Promise.all([
    s02.waitForResponse((r) => r.url().includes('/socio/cartola/aportes') && r.ok(), { timeout: 30_000 }),
    s02.goto(`${webBase}/socio/cartola`, { waitUntil: 'networkidle' }),
  ])
  await s02.getByTestId('cartola-salud-section').waitFor()
  await s02.getByTestId('cartola-aportes-section').waitFor()
  const filaS02 = s02.getByTestId('cartola-aporte-fila').filter({ hasText: meta.periodo })
  await filaS02.waitFor()
  const montoTxt = await filaS02.getByTestId('cartola-aporte-monto').innerText()
  if (!montoTxt.includes(String(meta.monto_s02_clp).replace(/\B(?=(\d{3})+(?!\d))/g, '.'))) {
    throw new Error(`Monto S-02 inesperado en UI: ${montoTxt}`)
  }

  const tokenS02 = await s02.evaluate(() => localStorage.getItem('bienestar_token'))
  const apiS02 = await s02.request.get(
    `${apiBase}/api/socio/cartola/aportes?anio=${meta.anio}&mes=9`,
    { headers: { Accept: 'application/json', Authorization: `Bearer ${tokenS02}` } },
  )
  const jsonS02 = await apiS02.json()
  if (jsonS02.data?.[0]?.monto_propio_clp !== meta.monto_s02_clp) {
    throw new Error('API S-02 monto distinto al esperado')
  }

  const s01 = await browser.newPage()
  await login(s01, meta.s01_email, meta.s01_password)
  const tokenS01 = await s01.evaluate(() => localStorage.getItem('bienestar_token'))
  const apiS01 = await s01.request.get(
    `${apiBase}/api/socio/cartola/aportes?anio=${meta.anio}&mes=9`,
    { headers: { Accept: 'application/json', Authorization: `Bearer ${tokenS01}` } },
  )
  const jsonS01 = await apiS01.json()
  if (jsonS01.data?.[0]?.monto_propio_clp !== meta.monto_s01_clp) {
    throw new Error('API S-01 monto distinto al esperado')
  }
  if (jsonS01.data?.[0]?.monto_propio_clp === jsonS02.data?.[0]?.monto_propio_clp) {
    throw new Error('Ambos socios recibieron el mismo monto')
  }
  const cuerpo = JSON.stringify(jsonS01)
  if (cuerpo.includes('sueldo') || cuerpo.includes('huella') || cuerpo.includes('total_nomina')) {
    throw new Error('JSON con campos privados')
  }

  console.log('E2E_M10_CARTOLA_APORTES_OK')
  await s02.close()
  await s01.close()
} finally {
  await browser.close()
}