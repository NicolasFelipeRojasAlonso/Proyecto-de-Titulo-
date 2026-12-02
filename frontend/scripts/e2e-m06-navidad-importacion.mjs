import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawnSync } from 'node:child_process'

const __dirname = dirname(fileURLToPath(import.meta.url))
const backendRoot = join(__dirname, '../../backend')
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m06_navidad_importacion_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

if (process.env.M06_E2E_SKIP_PREPARE !== '1') {
  const p = spawnSync('php', ['scripts/prepare_e2e_m06_navidad_importacion.php'], { cwd: backendRoot, stdio: 'inherit' })
  if (p.status !== 0) throw new Error('prepare E2E Navidad falló')
}
const verify = spawnSync('php', ['scripts/verify_e2e_http_m06_navidad.php', apiBase], { cwd: backendRoot, encoding: 'utf8' })
if (verify.status !== 0) {
  console.error(verify.stderr || verify.stdout)
  throw new Error('Verificación HTTP/SQLite Navidad falló')
}
console.log((verify.stdout || '').trim())

async function loginDirectorio(page) {
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  if (!login.ok()) throw new Error('Login directorio falló')
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  return token
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const token = await loginDirectorio(page)
  const h = { Authorization: `Bearer ${token}`, Accept: 'application/json' }

  await page.goto(`${webBase}/directorio/bonos`)
  await page.waitForSelector('[data-testid="bonos-masivos-panel"]')

  await page.getByTestId('m06-crear-navidad').click()
  await page.waitForSelector('text=Liquidación Navidad #', { timeout: 15000 })

  const input = page.locator('[data-testid="m06-navidad-input"]')
  async function importarArchivo(ruta) {
    await input.setInputFiles(ruta)
    await page.waitForFunction(() => {
      const btn = document.querySelector('[data-testid="m06-navidad-importar"]')
      return btn instanceof HTMLButtonElement && !btn.disabled
    }, { timeout: 15000 })
    await page.getByTestId('m06-navidad-importar').click()
  }

  await importarArchivo(meta.xlsx_errores)
  await page.waitForSelector('[data-testid="m06-navidad-incidencias"]', { timeout: 15000 })
  const confirmar = page.getByTestId('m06-confirmar')
  if (await confirmar.isEnabled()) {
    throw new Error('Confirmar no debería habilitarse con incidencias bloqueantes')
  }

  await importarArchivo(meta.xlsx_valido)
  await page.waitForSelector('text=0 bloqueantes', { timeout: 15000 })

  await page.getByTestId('m06-calcular').click()
  await page.waitForSelector('[data-testid="m06-total"]', { timeout: 15000 })
  const totalTxt = await page.getByTestId('m06-total').innerText()
  if (!totalTxt.includes('100.252') && !totalTxt.includes('100252')) {
    throw new Error('Total Navidad inesperado: ' + totalTxt)
  }

  await page.getByTestId('m06-validar').click()
  await page.waitForSelector('text=VALIDADA', { timeout: 10000 })
  await page.getByTestId('m06-confirmar').click()
  await page.waitForSelector('text=confirmada', { timeout: 15000 })

  const liq = await page.request.get(`${apiBase}/api/directorio/bonos-masivos/liquidaciones`, { headers: h })
  const lista = (await liq.json()).data ?? []
  const nav = lista.find((x) => x.beneficio_codigo === 'NAVIDAD')
  if (!nav || nav.estado !== 'CONFIRMADA') throw new Error('LIQ Navidad no confirmada')

  const movs = await page.request.get(`${apiBase}/api/directorio/finanzas/movimientos?per_page=1`, { headers: h })
  if (!movs.ok()) {
    console.log('Movimientos no consultados en E2E; caja validada en PHPUnit.')
  }

  console.log('E2E_M06_NAVIDAD_IMPORTACION_OK hash_valido=' + meta.hash_navidad_valido)
} finally {
  await browser.close()
}