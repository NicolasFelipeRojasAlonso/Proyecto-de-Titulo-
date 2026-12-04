import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m09_rectificacion_reembolso_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function login(page, email, password) {
  await page.goto(`http://127.0.0.1:5173/login?perfil=socio&redirect=${encodeURIComponent('/socio/cartola')}`)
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
  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const cartola = await (
    await page.request.get(`${apiBase}/api/socio/cartola?anio=${meta.anio}`, {
      headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    })
  ).json()

  if (cartola.utilizado !== meta.consumo_esperado) throw new Error(`utilizado=${cartola.utilizado}`)
  if (cartola.disponible !== meta.disponible_esperado) throw new Error(`disponible=${cartola.disponible}`)
  if (cartola.movimientos?.[0]?.estado_pago !== 'REVERTIDO') throw new Error('pago no marcado revertido')

  console.log(
    `E2E_M09_RECTIFICACION_REEMBOLSO_OK consumo=${cartola.utilizado} disponible=${cartola.disponible} estado=${cartola.movimientos[0].estado_pago}`,
  )
  await page.close()
} finally {
  await browser.close()
}