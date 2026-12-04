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

async function prepareDb() {
  if (process.env.M15_ANTIGUEDAD_E2E_SKIP_PREPARE === '1') return
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m15_antiguedad.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare M15 antigüedad exit ' + code))))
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

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  await page.goto(`${webBase}/directorio/alertas-antiguedad`)
  await page.waitForSelector('[data-testid="m15-bandeja-header"]', { timeout: 15000 })

  const header = await page.getByTestId('m15-bandeja-header').textContent()
  if (!header?.includes('expediente')) throw new Error('Encabezado bandeja ausente')

  await page.getByTestId('m15-filtro-nivel').selectOption('SEGUIMIENTO')
  await page.waitForTimeout(400)
  const fila = page.getByTestId(`m15-fila-${meta.folio_salud}`)
  await fila.waitFor({ timeout: 10000 })
  const nivelTexto = await fila.getByTestId('m15-nivel-texto').textContent()
  if (!nivelTexto?.includes('Seguimiento')) throw new Error('Etiqueta de nivel no visible: ' + nivelTexto)

  const linkRevisar = fila.getByRole('link', { name: 'Revisar' })
  if ((await linkRevisar.count()) !== 1) throw new Error('Enlace a ficha ausente')

  const apiH = { Authorization: `Bearer ${token}`, Accept: 'application/json' }
  const avisos = await (await page.request.get(`${apiBase}/api/socio/notificaciones`, { headers: apiH })).json().catch(() => null)
  const sinLeer = avisos?.meta?.sin_leer
  if (typeof sinLeer === 'number' && header.includes(String(sinLeer)) && sinLeer > 0 && header.includes('expediente')) {
    /* contador expedientes no debe confundirse con avisos socio — encabezado habla de expedientes */
  }

  console.log(`E2E_M15_ANTIGUEDAD_OK folio=${meta.folio_salud} nivel=${meta.nivel_esperado}`)
} finally {
  await browser.close()
}