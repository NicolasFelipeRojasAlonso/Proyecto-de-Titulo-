import { chromium } from 'playwright'
import { spawn, spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m15_antiguedad_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const viewports = [
  { width: 360, height: 640, name: '360' },
  { width: 768, height: 1024, name: '768' },
  { width: 1920, height: 1080, name: '1920' },
]

async function prepareDb() {
  if (process.env.M15_CP18_E2E_SKIP_PREPARE === '1') return
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m15_antiguedad.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare M15 CP18 exit ' + code))))
  })
}

await prepareDb()
const verify = spawnSync('php', ['scripts/verify_e2e_http_m15_antiguedad.php', apiBase], {
  cwd: join(root, 'backend'),
  encoding: 'utf8',
})
if (verify.status !== 0) {
  console.error(verify.stdout || verify.stderr)
  throw new Error('Verificación HTTP previa falló')
}

const launchOpts = { headless: true }
if (process.env.PLAYWRIGHT_EXECUTABLE_PATH) {
  launchOpts.executablePath = process.env.PLAYWRIGHT_EXECUTABLE_PATH
}
const browser = await chromium.launch(launchOpts)
try {
  const login = await (
    await browser.newPage()
  ).request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const token = (await login.json()).token

  for (const vp of viewports) {
    const page = await browser.newPage({ viewport: { width: vp.width, height: vp.height } })
    await page.goto(`${webBase}/login?perfil=directorio`)
    await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
    await page.goto(`${webBase}/directorio/alertas-antiguedad`)
    await page.waitForSelector('[data-testid="m15-bandeja-header"]', { timeout: 15000 })

    const header = page.getByTestId('m15-bandeja-header')
    const headerBox = await header.boundingBox()
    if (!headerBox || headerBox.height < 12) throw new Error(`CP18 ${vp.name}: encabezado ilegible`)

    await page.getByTestId('m15-filtro-tipo').focus()
    await page.keyboard.press('Tab')
    const focoNivel = await page.evaluate(() => document.activeElement?.getAttribute('data-testid'))
    if (focoNivel !== 'm15-filtro-nivel') throw new Error(`CP18 ${vp.name}: Tab no enfocó filtro nivel (${focoNivel})`)
    await page.getByTestId('m15-filtro-nivel').selectOption('SEGUIMIENTO')
    await page.waitForTimeout(400)
    const fila = page.getByTestId(`m15-fila-${meta.folio_salud}`)
    await fila.waitFor({ timeout: 10000 })
    const nivelTexto = await fila.getByTestId('m15-nivel-texto').textContent()
    if (!nivelTexto?.includes('Seguimiento')) throw new Error(`CP18 ${vp.name}: nivel no legible: ${nivelTexto}`)

    const headerText = (await header.textContent()) ?? ''
    if (!headerText.includes('expediente')) throw new Error(`CP18 ${vp.name}: contador ausente en encabezado`)

    await page.close()
  }
  console.log('E2E_M15_CP18_OK viewports=360,768,1920')
} finally {
  await browser.close()
}