import { chromium } from 'playwright'
import { spawn, spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m15_escalacion_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  if (process.env.M15_ESCALACION_E2E_SKIP_PREPARE === '1') return
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m15_escalacion.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare escalacion exit ' + code))))
  })
}

await prepareDb()
const verify = spawnSync(
  'php',
  ['-r', `
$meta = json_decode(file_get_contents(${JSON.stringify(join(root, 'backend/database/.e2e_m15_escalacion_meta.json'))}), true);
$login = file_get_contents('${apiBase}/api/auth/login', false, stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\\r\\n",'content'=>json_encode(['email'=>$meta['directorio_email'],'password'=>$meta['directorio_password']])]]));
$token = json_decode($login,true)['token'];
$ctx = stream_context_create(['http'=>['header'=>"Authorization: Bearer $token\\r\\nAccept: application/json\\r\\n"]]);
$body = json_decode(file_get_contents('${apiBase}/api/directorio/notificaciones', false, $ctx), true);
exit(count($body['data'] ?? []) > 0 ? 0 : 1);
`],
  { cwd: join(root, 'backend') },
)
if (verify.status !== 0) throw new Error('Sin avisos de escalación en API')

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
  await page.goto(`${webBase}/directorio/notificaciones`)
  await page.waitForSelector('[data-testid="m15-dir-lista"]', { timeout: 15000 })
  const aviso = page.locator('[data-testid^="m15-dir-aviso-"]').first()
  await aviso.waitFor()
  const codigo = await aviso.getByTestId('m15-dir-codigo').textContent()
  if (!codigo?.includes('ESCALACION_ANTIGUEDAD')) throw new Error('Aviso de escalación no visible')
  console.log(`E2E_M15_ESCALACION_OK folio=${meta.folio_salud}`)
} finally {
  await browser.close()
}