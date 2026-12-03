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

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()
const ficha = `/directorio/socios/${meta.socio_id}`
await login(page, meta.directorio_email, meta.directorio_password, ficha)
await page.goto(`${webBase}${ficha}`)
await page.getByTestId('m03-cargas-panel').waitFor()
await page.getByTestId('m03-form-rectificar-run').waitFor()

await page.getByTestId('m03-rect-run').fill(meta.run_despues)
await page.getByTestId('m03-rect-causal').fill('Rectificación RUN E2E con respaldo')
await page.getByTestId('m03-rect-evidencia').fill('EV-E2E-VIG06')
await page.getByTestId('m03-rect-confirmar').check()
const [resp] = await Promise.all([
  page.waitForResponse((r) => r.url().includes('/rectificar-run') && r.ok()),
  page.getByTestId('m03-rect-submit').click(),
])
const body = await resp.json()
if (body?.data?.run_normalizado !== '160123451') {
  throw new Error(`run_normalizado_inesperado=${JSON.stringify(body)}`)
}
await page.getByTestId('m03-historial-identidades').waitFor()
await page.getByText('187654327').first().waitFor()
await page.getByTestId('m03-carga-select').locator('option:checked').textContent().then((t) => {
  if (!t?.includes(meta.run_despues)) throw new Error(`select_sin_run=${t}`)
})

await browser.close()
console.log('E2E_M03_RECTIFICACION_RUN_OK')