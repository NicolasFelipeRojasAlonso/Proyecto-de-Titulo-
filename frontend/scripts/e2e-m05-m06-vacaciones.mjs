import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawnSync } from 'node:child_process'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const backendRoot = join(root, 'backend')
const meta = JSON.parse(readFileSync(join(backendRoot, 'database/.e2e_m05_m06_vacaciones_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5176'

function prepare() {
  const p = spawnSync('php', ['scripts/prepare_e2e_m05_m06_vacaciones.php'], { cwd: backendRoot, stdio: 'inherit' })
  if (p.status !== 0) throw new Error('prepare E2E Vacaciones falló')
}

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

async function importarArchivoVacaciones(page) {
  await page.getByTestId('m06-vacaciones-input').setInputFiles(meta.xlsx_elena)
  await page.waitForFunction(() => {
    const btn = document.querySelector('[data-testid="m06-vacaciones-importar"]')
    return btn instanceof HTMLButtonElement && !btn.disabled
  }, { timeout: 15000 })
  await page.getByTestId('m06-vacaciones-importar').click()
  await page.waitForSelector('text=0 bloqueantes', { timeout: 15000 })
}

async function flujoM06HastaValidada(page) {
  await page.getByTestId('m06-crear-vacaciones').click()
  await page.waitForSelector('text=Liquidación Vacaciones #', { timeout: 15000 })
  await importarArchivoVacaciones(page)
  await page.getByTestId('m06-calcular').click()
  await page.waitForSelector('[data-testid="m06-vacaciones-total"]', { timeout: 15000 })
  await page.getByTestId('m06-validar').click()
  await page.waitForSelector('text=VALIDADA', { timeout: 10000 })
}

prepare()
const verify = spawnSync('php', ['scripts/verify_e2e_http_m05_m06_vacaciones.php', apiBase], { cwd: backendRoot, encoding: 'utf8' })
if (verify.status !== 0) {
  console.error(verify.stderr || verify.stdout)
  throw new Error('Verificación HTTP/SQLite Vacaciones falló')
}
console.log((verify.stdout || '').trim())

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const token = await loginDirectorio(page)
  const h = { Authorization: `Bearer ${token}`, Accept: 'application/json' }

  const movsAntes = (await page.request.get(`${apiBase}/api/directorio/finanzas/movimientos?per_page=1`, { headers: h })).ok()
    ? await page.request.get(`${apiBase}/api/directorio/finanzas/movimientos?per_page=1&page=1`, { headers: h }).then((r) => r.json().then((j) => j.meta?.total ?? 0).catch(() => 0))
    : 0

  await page.goto(`${webBase}/directorio/beneficios`)
  await page.waitForSelector('[data-testid="m05-vacaciones-acto-panel"]', { timeout: 15000 })
  await page.getByTestId('m05-vacaciones-respaldo').fill(String(meta.respaldo_decreto_elena))
  await page.getByTestId('m05-vacaciones-decreto').fill(meta.decreto_ref)
  await page.getByTestId('m05-vacaciones-confirmar').click()
  await page.waitForSelector('text=Acto confirmado', { timeout: 15000 })

  await page.goto(`${webBase}/directorio/bonos`)
  await page.waitForSelector('[data-testid="bonos-masivos-panel"]', { timeout: 15000 })
  await flujoM06HastaValidada(page)
  await page.getByTestId('m06-confirmar').click()
  await page.waitForSelector('[data-testid="m06-conflicto-duplicado"]', { timeout: 15000 })

  const cntDup = spawnSync('sqlite3', [meta.sqlite, 'select count(*) from beneficio_otorgamientos;'], { encoding: 'utf8' })
  if (parseInt(cntDup.stdout?.trim() || '0', 10) !== 1) {
    throw new Error('Debe existir un único otorgamiento tras conflicto M06, count=' + cntDup.stdout)
  }

  prepare()
  spawnSync('php', ['scripts/verify_e2e_http_m05_m06_vacaciones.php', apiBase], { cwd: backendRoot, stdio: 'inherit' })
  await loginDirectorio(page)
  await page.goto(`${webBase}/directorio/bonos`)
  await page.waitForSelector('[data-testid="bonos-masivos-panel"]')
  await flujoM06HastaValidada(page)
  const totalTxt = await page.getByTestId('m06-vacaciones-total').innerText()
  if (!totalTxt.includes('60.151') && !totalTxt.includes('60151')) {
    throw new Error('Total Vacaciones inesperado: ' + totalTxt)
  }
  await page.getByTestId('m06-confirmar').click()
  await page.waitForSelector('text=confirmada', { timeout: 15000 })

  if (movsAntes > 0) {
    const movsDespues = await page.request.get(`${apiBase}/api/directorio/finanzas/movimientos?per_page=1`, { headers: h })
      .then((r) => (r.ok() ? r.json().then((j) => j.meta?.total ?? movsAntes) : movsAntes))
    if (movsDespues !== movsAntes) throw new Error('La caja cambió en E2E Vacaciones')
  }

  console.log(
    'E2E_M05_M06_VACACIONES_OK hash_xlsx_elena=' +
      meta.hash_xlsx_elena +
      ' importe=' +
      meta.importe_esperado_clp,
  )
} finally {
  await browser.close()
}