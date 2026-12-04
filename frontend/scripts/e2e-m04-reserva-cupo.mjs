import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m04_reserva_cupo_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function login(page, email, password, redirect = '/socio/cartola') {
  await page.goto(`http://127.0.0.1:5173/login?perfil=socio&redirect=${encodeURIComponent(redirect)}`)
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

  await page.goto(`http://127.0.0.1:5173/socio/cartola`, { waitUntil: 'networkidle' })
  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const resumenHttp = await page.request.get(`${apiBase}/api/socio/cartola/resumen?anio=${meta.anio}`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
  })
  if (!resumenHttp.ok()) throw new Error(`resumen HTTP ${resumenHttp.status()}`)
  const resumen = await resumenHttp.json()
  const salud = resumen.data?.salud ?? {}
  if (salud.reservado_clp !== meta.reservado_esperado) {
    throw new Error(`reservado_clp=${salud.reservado_clp}`)
  }
  if (salud.consumo_neto_clp !== meta.consumo_esperado) {
    throw new Error(`consumo=${salud.consumo_neto_clp}`)
  }
  if (salud.disponible_clp !== meta.disponible_esperado) {
    throw new Error(`disponible=${salud.disponible_clp}`)
  }

  console.log(
    `E2E_M04_RESERVA_CUPO_OK disponible=${salud.disponible_clp} consumo=${salud.consumo_neto_clp} reservado=${salud.reservado_clp}`,
  )
  await page.close()
} finally {
  await browser.close()
}