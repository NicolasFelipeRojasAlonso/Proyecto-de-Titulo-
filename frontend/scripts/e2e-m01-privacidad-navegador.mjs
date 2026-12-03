import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn, spawnSync } from 'node:child_process' // spawnSync: curl https probe
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8022'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5175'
const viewports = [
  { width: 360, height: 740, label: '360' },
  { width: 768, height: 900, label: '768' },
  { width: 1920, height: 1080, label: '1920' },
]

function assertNoStore(headers) {
  const cc = headers['cache-control'] ?? headers['Cache-Control'] ?? ''
  if (!String(cc).includes('no-store')) throw new Error(`cache_control_missing_no_store:${cc}`)
}

async function prepareSesion() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m01_sesion_web.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
      env: { ...process.env, M01_SESION_WEB: '1' },
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare_sesion'))))
  })
}

if (process.env.M01_E2E_SKIP_PREPARE !== '1') await prepareSesion()

const metaSesion = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m01_sesion_web_meta.json'), 'utf8'))
const tokenActivacion = metaSesion.activacion_cp17_token
if (!tokenActivacion) throw new Error('meta_activacion_cp17_token_missing')

const browser = await chromium.launch()

for (const vp of viewports) {
  const context = await browser.newContext({ viewport: { width: vp.width, height: vp.height } })
  const page = await context.newPage()
  try {
    const recResP = page.waitForResponse((r) => r.url().includes('/api/auth/recuperaciones') && r.status() === 202)
    await page.goto(`${webBase}/recuperar`)
    await page.getByTestId('m01-rec-email').fill(metaSesion.socio_email)
    await page.keyboard.press('Tab')
    const submitRec = page.getByRole('button', { name: 'Enviar' })
    await submitRec.focus()
    const focusedTag = await page.evaluate(() => document.activeElement?.tagName)
    if (focusedTag !== 'BUTTON') throw new Error(`foco_recuperar_vp${vp.label}`)
    await submitRec.click()
    const recRes = await recResP
    assertNoStore(recRes.headers())

    const prevActP = page.waitForResponse(
      (r) => r.url().includes('/api/auth/activaciones/previsualizar') && r.ok(),
    )
    await page.goto(`${webBase}/activar#t=${encodeURIComponent(tokenActivacion)}`)
    assertNoStore((await prevActP).headers())
    await page.getByTestId('m01-activacion').waitFor({ state: 'visible' })
    await page.getByTestId('m01-act-pass').fill('ClavePriv9')
    await page.getByTestId('m01-act-confirm').fill('ClaveDistinta9')
    await page.getByTestId('m01-act-submit').click()
    await page.getByText(/confirmación no coincide/i).waitFor({ timeout: 5000 })

    await page.goto(`${webBase}/login?perfil=socio`)
    const loginResP = page.waitForResponse((r) => r.url().includes('/api/auth/login'))
    await page.getByLabel('Correo').fill(metaSesion.socio_email)
    await page.getByLabel('Contraseña').fill(metaSesion.socio_password)
    await page.getByRole('button', { name: 'Ingresar' }).click()
    const loginRes = await loginResP
    if (!loginRes.ok()) throw new Error(`login_vp${vp.label}=${loginRes.status()}`)
    assertNoStore(loginRes.headers())
    await page.waitForURL(/\/socio/, { timeout: 20_000 })

    await page.goto(`${webBase}/socio/perfil`)
    await page.getByTestId('m01-cambio-contrasena').waitFor({ state: 'visible' })
    await page.getByTestId('m01-pass-actual').fill(metaSesion.socio_password)
    await page.getByTestId('m01-pass-nueva').fill(metaSesion.socio_password)
    await page.getByTestId('m01-pass-confirm').fill('distinta8')
    await page.getByTestId('m01-pass-submit').click()
    await page.getByText(/confirmación no coincide/i).waitFor({ timeout: 5000 })
  } finally {
    await context.close()
  }
}

const httpsLocal = spawnSync('curl', ['-sI', `${apiBase.replace('http', 'https')}/up`], { encoding: 'utf8' })
const httpsNote =
  httpsLocal.status === 0 && httpsLocal.stdout.includes('HTTP/')
    ? 'https_local=curl_disponible'
  : `https_local=no_tls_en_${apiBase}`

console.log(`E2E_M01_PRIVACIDAD_NAVEGADOR_OK viewports=360,768,1920 ${httpsNote} hosting_municipal=pendiente_validacion_pv08`)
await browser.close()