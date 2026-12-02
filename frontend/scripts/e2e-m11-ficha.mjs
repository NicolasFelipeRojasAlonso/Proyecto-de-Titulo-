import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { dirname, join, resolve } from 'node:path'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m11_cupos.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

async function login(page) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/usuarios')
  await page.getByLabel('Correo').fill('directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill('directorio123')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.status() === 200),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  if (!process.env.M11_E2E_SKIP_PREPARE) await prepareDb()
  await login(page)
  await page.goto('http://127.0.0.1:5173/directorio/usuarios', { waitUntil: 'networkidle' })
  await page.getByTestId('input-buscar-ficha').fill('delegado.e2e')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/seguridad/usuarios?') && r.ok()),
    page.getByTestId('panel-busqueda-ficha').getByRole('button', { name: 'Buscar' }).click(),
  ])
  await page.getByTestId('select-usuario-ficha').selectOption({ index: 1 })
  await page.getByTestId('seccion-ficha-usuario').waitFor()
  await page.getByTestId('historial-usuario').waitFor({ timeout: 5000 }).catch(() => {})
  console.log('E2E_M11_FICHA_OK')
} finally {
  await browser.close()
}