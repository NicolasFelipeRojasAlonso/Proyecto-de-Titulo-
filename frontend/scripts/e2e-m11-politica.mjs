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

async function login(page, email, password) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/usuarios')
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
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
  await login(page, 'directorio@peralillo.demo', 'directorio123')

  await page.goto('http://127.0.0.1:5173/directorio/usuarios', { waitUntil: 'networkidle' })
  await page.getByTestId('seccion-politicas-matriz').waitFor()

  const crear = page.getByTestId('accion-crear-borrador-politica')
  if (await crear.isVisible()) {
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/api/directorio/seguridad/politicas') && r.request().method() === 'POST' && r.ok()),
      crear.click(),
    ])
  }

  const pub = page.getByTestId('accion-publicar-politica')
  if (await pub.isVisible()) {
    await pub.click()
    await page.getByTestId('modal-politica-publicar').waitFor()
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/publicar') && r.ok()),
      page.getByTestId('confirmar-publicar-politica').click(),
    ])
  }

  console.log('E2E_M11_POLITICA_OK')
} finally {
  await browser.close()
}