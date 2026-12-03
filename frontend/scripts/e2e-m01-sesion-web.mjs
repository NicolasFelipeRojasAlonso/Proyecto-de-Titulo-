import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function meEnPagina(page) {
  return page.evaluate(async () => {
    const res = await fetch('/api/auth/me', {
      credentials: 'include',
      headers: { Accept: 'application/json', 'X-Bienestar-Sesion': 'web' },
    })
    return res.status
  })
}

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

async function loginUi(page, email, password, perfil = 'socio') {
  await page.goto(`${webBase}/login?perfil=${perfil}&redirect=${encodeURIComponent(`/${perfil}`)}`)
  await page.evaluate(() => localStorage.removeItem('bienestar_token'))
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  const [loginRes] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  const loginBody = await loginRes.json()
  if (loginBody.token) throw new Error('api_emitio_bearer_con_sesion_web')
  if (!loginBody.sesion_web) throw new Error('login_sin_marca_sesion_web')
  await page.evaluate(() => localStorage.removeItem('bienestar_token'))
  await page.waitForURL(new RegExp(`/${perfil}`), { timeout: 20_000 })
}

const browser = await chromium.launch()
try {
  const context = await browser.newContext()
  const page = await context.newPage({ viewport: { width: 1200, height: 800 } })

  await loginUi(page, meta.socio_email, meta.socio_password, 'socio')
  await page.reload()
  await page.waitForURL(/\/socio/, { timeout: 15_000 })
  if ((await meEnPagina(page)) !== 200) throw new Error('me_socio_tras_recarga=401')

  await page.goto(`${webBase}/directorio`)
  await page.waitForURL(/\/socio/, { timeout: 10_000 })

  await page.getByRole('button', { name: 'Salir' }).click()
  await page.waitForURL(/\/login/, { timeout: 15_000 })

  await loginUi(page, meta.directorio_email, meta.directorio_password, 'directorio')
  await page.reload()
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
  if ((await meEnPagina(page)) !== 200) throw new Error('me_directorio_tras_recarga=401')

  await page.getByRole('button', { name: 'Salir' }).click()
  await page.waitForURL(/\/login/, { timeout: 15_000 })

  const tabA = await context.newPage()
  const tabB = await context.newPage()
  await loginUi(tabA, meta.socio_email, meta.socio_password, 'socio')
  await tabB.goto(`${webBase}/socio`)
  await tabB.waitForURL(/\/socio/, { timeout: 15_000 })
  if ((await meEnPagina(tabB)) !== 200) throw new Error('segunda_pestana_sin_sesion_inicial')

  await tabA.getByRole('button', { name: 'Salir' }).click()
  await tabA.waitForURL(/\/login/, { timeout: 15_000 })

  if ((await meEnPagina(tabB)) === 200) throw new Error('segunda_pestana_sigue_autenticada_tras_logout')
  await tabB.reload()
  await tabB.waitForURL(/\/login/, { timeout: 15_000 })

  console.log('E2E_M01_SESION_WEB_OK socio+directorio cookie reload logout_2_pestanas')
  await context.close()
} finally {
  await browser.close()
}