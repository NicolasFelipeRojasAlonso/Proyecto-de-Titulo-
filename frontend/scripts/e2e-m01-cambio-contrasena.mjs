import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m01_sesion_web.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
      env: { ...process.env, M01_SESION_WEB: '1' },
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

if (!process.env.M01_E2E_SKIP_PREPARE) await prepareDb()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m01_sesion_web_meta.json'), 'utf8'))

async function loginApiBearer(email, password) {
  const res = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password, sesion_web: false, emitir_bearer: true }),
  })
  if (!res.ok) throw new Error(`login_bearer=${res.status}`)
  return res.json()
}

async function loginUi(page, email, password) {
  await page.goto(`${webBase}/login?perfil=socio&redirect=${encodeURIComponent('/socio/perfil')}`)
  await page.evaluate(() => localStorage.removeItem('bienestar_token'))
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/socio/, { timeout: 20_000 })
}

const browser = await chromium.launch()
try {
  const bearerLogin = await loginApiBearer(meta.socio_email, meta.socio_password)
  const tokenPrevio = bearerLogin.token
  if (!tokenPrevio) throw new Error('sin_token_previo')

  const ctxA = await browser.newContext()
  const ctxB = await browser.newContext()
  const tabA = await ctxA.newPage()
  const tabB = await ctxB.newPage()

  await loginUi(tabA, meta.socio_email, meta.socio_password)
  await loginUi(tabB, meta.socio_email, meta.socio_password)

  await tabA.goto(`${webBase}/socio/perfil`)
  await tabA.getByTestId('m01-pass-actual').fill('mal')
  await tabA.getByTestId('m01-pass-nueva').fill('nuevaE2EClave9')
  await tabA.getByTestId('m01-pass-confirm').fill('nuevaE2EClave9')
  await tabA.getByTestId('m01-pass-submit').click()
  await tabA.getByText(/incorrecta|No fue posible/i).waitFor({ timeout: 10_000 })
  const meA1 = await tabA.evaluate(async () => {
    const r = await fetch('/api/auth/me', { credentials: 'include', headers: { Accept: 'application/json', 'X-Bienestar-Sesion': 'web' } })
    return r.status
  })
  if (meA1 !== 200) throw new Error('sesion_perdida_tras_fallo')

  await tabA.getByTestId('m01-pass-actual').fill(meta.socio_password)
  await tabA.getByTestId('m01-pass-nueva').fill('nuevaE2EClave9')
  await tabA.getByTestId('m01-pass-confirm').fill('nuevaE2EClave9')
  await Promise.all([
    tabA.waitForResponse((r) => r.url().includes('/api/auth/password') && r.status() === 204),
    tabA.getByTestId('m01-pass-submit').click(),
  ])
  await tabA.waitForURL(/\/login/, { timeout: 30_000 })

  const meB = await tabB.evaluate(async () => {
    const r = await fetch('/api/auth/me', { credentials: 'include', headers: { Accept: 'application/json', 'X-Bienestar-Sesion': 'web' } })
    return r.status
  })
  if (meB === 200) throw new Error('segunda_sesion_viva_tras_cambio')

  const meToken = await fetch(`${apiBase}/api/auth/me`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${tokenPrevio}` },
  })
  if (meToken.status !== 401) throw new Error(`token_previo_status=${meToken.status}`)

  const loginVieja = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: meta.socio_email, password: meta.socio_password }),
  })
  if (loginVieja.status !== 422) throw new Error(`login_vieja_status=${loginVieja.status}`)

  await loginUi(tabA, meta.socio_email, 'nuevaE2EClave9')
  console.log('E2E_M01_CAMBIO_CONTRASENA_OK cp08=web+bearer+relogin')

  await tabA.close()
  await tabB.close()
  await ctxA.close()
  await ctxB.close()
} finally {
  await browser.close()
}