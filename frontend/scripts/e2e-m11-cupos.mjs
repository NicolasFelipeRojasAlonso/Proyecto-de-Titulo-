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

async function login(page) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/usuarios')
  await page.getByLabel('Correo').fill('directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill('directorio123')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.status() === 200),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
  await page.goto('http://127.0.0.1:5173/directorio/usuarios', { waitUntil: 'networkidle' })
  await page.getByTestId('tabla-cupos').waitFor({ timeout: 20_000 })
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  if (!process.env.M11_E2E_SKIP_PREPARE) {
    await prepareDb()
  }
  const sqlite = join(root, 'backend/database/m11_e2e_cupos.sqlite')
  process.env.DB_DATABASE = sqlite
  console.log('E2E_M11 motor=sqlite archivo', sqlite)

  await login(page)

  const filaCupo = page.getByTestId('cupo-fila-3')
  const modal = (id) => page.getByTestId(`modal-${id}`)

  await filaCupo.getByTestId('accion-reservar').click()
  await modal('asignar').waitFor()
  await modal('asignar').getByRole('searchbox').fill('cupo.e2e.candidato')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/directorio/seguridad/usuarios') && r.ok()),
    modal('asignar').getByRole('button', { name: 'Buscar' }).click(),
  ])
  await modal('asignar')
    .locator('select')
    .selectOption({ label: 'Candidato E2E Cupo (cupo.e2e.candidato@test)' })
  await modal('asignar').locator('textarea').fill('Reserva E2E demo')
  await modal('asignar').getByRole('button', { name: 'Confirmar' }).click()
  await filaCupo.getByText('RESERVADO').waitFor({ timeout: 15_000 })

  await filaCupo.getByTestId('accion-habilitar').click()
  await modal('habilitar').locator('textarea').fill('Habilitación E2E')
  await modal('habilitar').getByRole('button', { name: 'Confirmar' }).click()
  await filaCupo.getByText('HABILITADO').waitFor({ timeout: 15_000 })

  await filaCupo.getByTestId('accion-suspender').click()
  await modal('suspender').locator('textarea').fill('Suspensión E2E')
  await modal('suspender').getByRole('button', { name: 'Confirmar' }).click()
  await filaCupo.getByText('SUSPENDIDO').waitFor({ timeout: 15_000 })

  await filaCupo.getByTestId('accion-habilitar').click()
  await modal('habilitar').locator('textarea').fill('Reactivación E2E')
  await modal('habilitar').getByRole('button', { name: 'Confirmar' }).click()
  await filaCupo.getByText('HABILITADO').waitFor({ timeout: 15_000 })

  await filaCupo.getByTestId('accion-revocar').click()
  await modal('revocar').locator('textarea').fill('Revocación E2E')
  await modal('revocar').getByRole('button', { name: 'Confirmar' }).click()
  await filaCupo.getByText('VACANTE').waitFor({ timeout: 15_000 })

  console.log('E2E_M11_CUPOS_OK')
} finally {
  await browser.close()
}