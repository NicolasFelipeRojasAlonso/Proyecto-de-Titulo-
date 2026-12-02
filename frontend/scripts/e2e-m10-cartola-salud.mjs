import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m10_cartola_salud_meta.json'), 'utf8'))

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
  const elena = await browser.newPage()
  await login(elena, meta.elena_email, meta.elena_password)
  const cartolaResp = await Promise.all([
    elena.waitForResponse((r) => r.url().includes('/api/socio/cartola') && r.ok()),
    elena.goto('http://127.0.0.1:5173/socio/cartola', { waitUntil: 'networkidle' }),
  ]).then(([r]) => r)
  const cartola = await cartolaResp.json()
  if ((cartola.movimientos ?? []).length !== 1) throw new Error('Cartola sin un único pago')
  if (cartola.disponible !== 132_000) throw new Error(`Disponible inesperado: ${cartola.disponible}`)

  const tokenElena = await elena.evaluate(() => localStorage.getItem('bienestar_token'))
  const detalleResp = await elena.request.get(
    `http://127.0.0.1:5173/api/socio/cartola/movimientos/${meta.movimiento_id}`,
    { headers: { Accept: 'application/json', Authorization: `Bearer ${tokenElena}` } },
  )
  if (!detalleResp.ok()) throw new Error(`Detalle no disponible para titular (${detalleResp.status()})`)

  const otro = await browser.newPage()
  await login(otro, meta.nuevo_email, meta.nuevo_password)
  const tokenNuevo = await otro.evaluate(() => localStorage.getItem('bienestar_token'))
  const ajeno = await otro.request.get(
    `http://127.0.0.1:5173/api/socio/cartola/movimientos/${meta.movimiento_id}`,
    { headers: { Accept: 'application/json', Authorization: `Bearer ${tokenNuevo}` } },
  )
  if (ajeno.status() !== 404) throw new Error('Otro socio pudo ver detalle ajeno')

  console.log('E2E_M10_CARTOLA_SALUD_OK')
  await elena.close()
  await otro.close()
} finally {
  await browser.close()
}