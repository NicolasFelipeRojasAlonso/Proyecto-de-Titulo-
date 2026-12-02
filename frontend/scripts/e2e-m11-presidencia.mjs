import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { dirname, join, resolve } from 'node:path'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m11_cupos.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare_e2e_m11_cupos exit ' + code))))
  })
}

async function loginDirectorio(page, email, password) {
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
const titularCtx = await browser.newContext()
const sucesorCtx = await browser.newContext()
const titular = await titularCtx.newPage()
const sucesor = await sucesorCtx.newPage()

try {
  if (!process.env.M11_E2E_SKIP_PREPARE) {
    await prepareDb()
  }

  await Promise.all([
    loginDirectorio(titular, 'directorio@peralillo.demo', 'directorio123'),
    loginDirectorio(sucesor, 'presidencia.e2e.sucesor@test', 'sucesor-e2e'),
  ])

  const permsAntesTitular = await capacidades(titular)
  if (!permsAntesTitular.includes('seguridad.presidencia.transferir')) {
    throw new Error('titular sin facultad transferir antes de E2E')
  }

  const permsAntesSucesor = await capacidades(sucesor)
  if (permsAntesSucesor.includes('seguridad.presidencia.transferir')) {
    throw new Error('sucesor no debe ser presidente antes de E2E')
  }

  await titular.goto('http://127.0.0.1:5173/directorio/usuarios', { waitUntil: 'networkidle' })
  await titular.getByTestId('tabla-cupos').waitFor({ timeout: 20_000 })

  await titular.getByTestId('cupo-fila-1').getByTestId('accion-transferir-presidencia').click()
  const modal = titular.getByTestId('modal-transferir')
  await modal.waitFor()
  await modal.getByRole('searchbox').fill('presidencia.e2e.sucesor')
  await Promise.all([
    titular.waitForResponse((r) => r.url().includes('/api/directorio/seguridad/usuarios') && r.ok()),
    modal.getByRole('button', { name: 'Buscar' }).click(),
  ])
  await modal
    .locator('select')
    .selectOption({ label: 'Sucesor E2E Presidencia (presidencia.e2e.sucesor@test)' })
  await modal.locator('textarea').fill('Transferencia E2E Presidencia')
  await Promise.all([
    titular.waitForResponse((r) => r.url().includes('/api/directorio/seguridad/presidencia/transferir') && r.ok()),
    modal.getByRole('button', { name: 'Confirmar' }).click(),
  ])

  for (let i = 0; i < 20; i++) {
    const pSucesor = await capacidades(sucesor)
    if (pSucesor.includes('seguridad.presidencia.transferir')) break
    await new Promise((r) => setTimeout(r, 250))
  }
  const permsSucesor = await capacidades(sucesor)
  if (!permsSucesor.includes('seguridad.presidencia.transferir')) {
    throw new Error('sucesor no adquirió facultad sin re-login')
  }

  const permsTitular = await capacidades(titular)
  if (permsTitular.includes('seguridad.presidencia.transferir')) {
    throw new Error('titular saliente conserva facultad sin re-login')
  }

  const cartola = await sucesor.request.get('http://127.0.0.1:5173/api/socio/cartola', {
    headers: {
      Authorization: `Bearer ${await sucesor.evaluate(() => localStorage.getItem('bienestar_token'))}`,
      Accept: 'application/json',
    },
  })
  if (!cartola.ok()) {
    throw new Error('cartola propia no disponible tras transferencia')
  }

  console.log('E2E_M11_PRESIDENCIA_OK')
} finally {
  await browser.close()
}