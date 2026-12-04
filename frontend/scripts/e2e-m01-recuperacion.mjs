import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn, spawnSync } from 'node:child_process'
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8022'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5175'

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m01_sesion_web.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
      env: { ...process.env, M01_SESION_WEB: '1' },
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

function fetchToken(sqlite, email) {
  const r = spawnSync('php', ['scripts/m01_fetch_sim_token.php', sqlite, email, 'RECUPERACION'], {
    cwd: join(root, 'backend'),
    encoding: 'utf8',
  })
  if (r.status !== 0) throw new Error('token_fetch_fail')
  return r.stdout.trim()
}

if (!process.env.M01_E2E_SKIP_PREPARE) await prepare()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m01_sesion_web_meta.json'), 'utf8'))
const sqlite = join(root, 'backend/database/m01_sesion_web_e2e.sqlite')
const nuevaClave = 'RecuperaE2E9'

await fetch(`${apiBase}/api/auth/recuperaciones`, {
  method: 'POST',
  headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  body: JSON.stringify({ email: meta.socio_email }),
})

const worker = spawnSync('php', ['artisan', 'm01:procesar-recuperaciones'], {
  cwd: join(root, 'backend'),
  env: { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: sqlite },
  encoding: 'utf8',
})
if (worker.status !== 0) throw new Error('procesar_recuperaciones_fail')

const token = fetchToken(sqlite, meta.socio_email)

const browser = await chromium.launch()
const context = await browser.newContext()
const tabA = await context.newPage()
const tabB = await context.newPage()
try {
  await tabA.goto(`${webBase}/login?perfil=socio`)
  await tabA.getByLabel('Correo').fill(meta.socio_email)
  await tabA.getByLabel('Contraseña').fill(meta.socio_password)
  await Promise.all([
    tabA.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    tabA.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await tabB.goto(`${webBase}/socio`)
  await tabB.waitForURL(/\/socio/, { timeout: 15_000 })

  await tabA.goto(`${webBase}/recuperar/confirmar#t=${encodeURIComponent(token)}`)
  await tabA.getByTestId('m01-rec-pass').fill(nuevaClave)
  await tabA.getByTestId('m01-rec-pass2').fill(nuevaClave)
  await Promise.all([
    tabA.waitForResponse((r) => r.url().includes('/api/auth/recuperaciones/confirmar') && r.status() === 204),
    tabA.getByTestId('m01-rec-submit').click(),
  ])
  await tabA.waitForURL(/\/login/, { timeout: 20_000 })

  const meB = await tabB.evaluate(async () => {
    const r = await fetch('/api/auth/me', { credentials: 'include', headers: { Accept: 'application/json', 'X-Bienestar-Sesion': 'web' } })
    return r.status
  })
  if (meB === 200) throw new Error('sesion_previa_viva')

  await tabA.goto(`${webBase}/login?perfil=socio`)
  await tabA.getByLabel('Correo').fill(meta.socio_email)
  await tabA.getByLabel('Contraseña').fill(nuevaClave)
  await Promise.all([
    tabA.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    tabA.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await tabA.waitForURL(/\/socio/, { timeout: 20_000 })

  const vieja = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: meta.socio_email, password: meta.socio_password }),
  })
  if (vieja.status !== 422) throw new Error(`login_vieja=${vieja.status}`)

  console.log('E2E_M01_RECUPERACION_OK cp11-13=web+relogin')
} finally {
  await context.close()
  await browser.close()
}