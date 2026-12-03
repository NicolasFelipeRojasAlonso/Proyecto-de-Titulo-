import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { assertChromiumLaunchable, chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m03_rectificacion_run.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
      env: { ...process.env, M03_PV01_VIGENCIA_SYNTH: '1', M03_PV06_RECTIFICACION_RUN_SYNTH: '1' },
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m03_rectificacion_run_meta.json'), 'utf8'))

async function login(page, email, password, redirect) {
  await page.goto(`${webBase}/login?perfil=directorio&redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
}

function logRectificarResponse(resp) {
  const url = resp.url()
  const status = resp.status()
  const ok = resp.ok()
  console.log(`E2E_RECTIFICAR_HTTP url=${url} status=${status} ok=${ok}`)
  return { url, status, ok }
}

async function visibleFormError(page) {
  const el = page.getByTestId('m03-form-error')
  if (await el.isVisible().catch(() => false)) {
    return (await el.textContent())?.trim() ?? ''
  }
  return ''
}

assertChromiumLaunchable()
const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

page.on('request', (req) => {
  if (req.method() === 'POST' && req.url().includes('rectificar-run')) {
    console.log(`E2E_RECTIFICAR_REQUEST url=${req.url()}`)
  }
})

page.on('requestfailed', (req) => {
  if (req.url().includes('rectificar-run')) {
    console.log(`E2E_RECTIFICAR_NET_FAIL url=${req.url()} err=${req.failure()?.errorText ?? 'unknown'}`)
  }
})

const ficha = `/directorio/socios/${meta.socio_id}`
const fichaUrl = `${webBase}${ficha}`

await login(page, meta.directorio_email, meta.directorio_password, ficha)
await page.goto(fichaUrl, { waitUntil: 'networkidle' })
await page.waitForURL((url) => url.pathname === ficha, { timeout: 25_000 })
console.log(`E2E_LOGIN_FICHA_OK url=${page.url()} socio_esperado=${meta.socio_id}`)

await page.getByTestId('m03-cargas-panel').waitFor()
await page.getByTestId('m03-form-rectificar-run').waitFor()

const submitBtn = page.getByTestId('m03-rect-submit')
const disabledBefore = await submitBtn.isDisabled()
console.log(`E2E_RECTIFICAR_FORM submit_disabled=${disabledBefore}`)

await page.getByTestId('m03-rect-run').fill(meta.run_despues)
await page.getByTestId('m03-rect-causal').fill('Rectificación RUN E2E con respaldo')
await page.getByTestId('m03-rect-evidencia').fill('EV-E2E-VIG06')
await page.getByTestId('m03-rect-confirmar').check()

const responsePromise = page.waitForResponse(
  (r) => r.request().method() === 'POST' && r.url().includes('/rectificar-run'),
  { timeout: 60_000 },
)
await submitBtn.click()
let resp
try {
  resp = await responsePromise
} catch (e) {
  const formErr = await visibleFormError(page)
  const postEmitted = await page.evaluate(() => {
    return performance.getEntriesByType('resource').some((e) => String(e.name).includes('rectificar-run'))
  })
  console.log(`E2E_RECTIFICAR_NO_RESPONSE form_error=${formErr || '∅'} resource_logged=${postEmitted}`)
  await browser.close()
  throw e
}

const { status, ok, url } = logRectificarResponse(resp)
let body
try {
  body = await resp.json()
} catch {
  body = null
}
if (!ok) {
  const formErr = await visibleFormError(page)
  console.log(`E2E_RECTIFICAR_FAIL body=${JSON.stringify(body)} ui=${formErr || '∅'}`)
  await browser.close()
  throw new Error(`rectificar-run status=${status} url=${url}`)
}

if (body?.data?.run_normalizado !== '160123451') {
  await browser.close()
  throw new Error(`run_normalizado_inesperado=${JSON.stringify(body)}`)
}

await page.getByTestId('m03-historial-identidades').waitFor({ timeout: 15_000 })
await page.getByText('187654327').first().waitFor()
const selectText = await page.getByTestId('m03-carga-select').locator('option:checked').textContent()
if (!selectText?.includes(meta.run_despues)) {
  await browser.close()
  throw new Error(`select_sin_run=${selectText}`)
}

await browser.close()
console.log(`E2E_M03_RECTIFICACION_RUN_OK socio=${meta.socio_id} carga=${meta.carga_id} http=${status}`)