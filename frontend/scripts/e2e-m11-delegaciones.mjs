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

async function capacidades(page) {
  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const res = await page.request.get('http://127.0.0.1:5173/api/auth/me', {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  const body = await res.json()
  return (body.capacidades_m11?.permisos ?? []).map((p) => p.codigo)
}

const browser = await chromium.launch({ headless: true })
const adminCtx = await browser.newContext()
const destCtx = await browser.newContext()
const admin = await adminCtx.newPage()
const dest = await destCtx.newPage()

try {
  if (!process.env.M11_E2E_SKIP_PREPARE) await prepareDb()

  await Promise.all([
    login(admin, 'directorio@peralillo.demo', 'directorio123'),
    login(dest, 'delegado.e2e.sucesor@test', 'delegado-e2e'),
  ])

  const antes = await capacidades(dest)
  if (antes.includes('reembolsos.solicitud.revisar')) throw new Error('destino ya tenía permiso delegado')

  await admin.goto('http://127.0.0.1:5173/directorio/usuarios', { waitUntil: 'networkidle' })
  await admin.getByTestId('seccion-delegaciones').waitFor()
  await admin.getByTestId('accion-otorgar-delegacion').click()
  const modal = admin.getByTestId('modal-delegacion-otorgar')
  await modal.waitFor()
  await Promise.all([
    admin.waitForResponse((r) => r.url().includes('/delegaciones/elegibles') && r.ok()),
    modal.getByTestId('select-ocupacion-destino').selectOption({ label: 'Cupo 6 — Delegado E2E' }),
  ])
  await modal.getByTestId('select-permiso-delegable').selectOption('reembolsos.solicitud.revisar')
  await modal.getByTestId('select-alcance-delegable').selectOption('ASIGNADO')
  await modal.locator('textarea').fill('E2E delegación')
  await Promise.all([
    admin.waitForResponse((r) => r.url().includes('/api/directorio/seguridad/delegaciones') && r.request().method() === 'POST' && r.ok()),
    modal.getByRole('button', { name: 'Confirmar' }).click(),
  ])

  for (let i = 0; i < 20; i++) {
    const p = await capacidades(dest)
    if (p.includes('reembolsos.solicitud.revisar')) break
    await new Promise((r) => setTimeout(r, 250))
  }
  if (!(await capacidades(dest)).includes('reembolsos.solicitud.revisar')) {
    throw new Error('destino no recibió permiso sin re-login')
  }

  await admin.getByTestId('accion-revocar-delegacion').first().click()
  const rev = admin.getByTestId('modal-delegacion-revocar')
  await rev.locator('textarea').fill('E2E revocación')
  await Promise.all([
    admin.waitForResponse((r) => r.url().includes('/revocar') && r.ok()),
    rev.getByRole('button', { name: 'Confirmar' }).click(),
  ])

  for (let i = 0; i < 20; i++) {
    const p = await capacidades(dest)
    if (!p.includes('reembolsos.solicitud.revisar')) break
    await new Promise((r) => setTimeout(r, 250))
  }
  if ((await capacidades(dest)).includes('reembolsos.solicitud.revisar')) {
    throw new Error('destino conservó permiso tras revocación')
  }

  console.log('E2E_M11_DELEGACIONES_OK')
} finally {
  await browser.close()
}