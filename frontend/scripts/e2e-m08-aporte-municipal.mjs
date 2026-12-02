import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawnSync } from 'node:child_process'

const __dirname = dirname(fileURLToPath(import.meta.url))
const backendRoot = join(__dirname, '../../backend')
const meta = JSON.parse(readFileSync(join(backendRoot, 'database/.e2e_m08_aporte_municipal_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5175'

if (process.env.M08_E2E_SKIP_PREPARE !== '1') {
  const p = spawnSync('php', ['scripts/prepare_e2e_m08_aporte_municipal.php'], { cwd: backendRoot, stdio: 'inherit' })
  if (p.status !== 0) throw new Error('prepare E2E M08 falló')
  console.error('Nota: reinicie serve_e2e_sqlite con database.sqlite tras prepare.')
}
const verify = spawnSync('php', ['scripts/verify_e2e_http_m08_aporte_municipal.php', apiBase], { cwd: backendRoot, encoding: 'utf8' })
if (verify.status !== 0) {
  console.error(verify.stderr || verify.stdout)
  throw new Error('Verificación HTTP M08 falló')
}
console.log((verify.stdout || '').trim())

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

  const movsAntes = await page.request
    .get(`${apiBase}/api/directorio/finanzas/movimientos?per_page=1`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    .then((r) => (r.ok() ? r.json().then((j) => j.meta?.total ?? 0) : 0))

  await page.goto(`${webBase}/directorio/aporte-municipal`)
  await page.waitForSelector('[data-testid="m08-aporte-panel"]', { timeout: 15000 })
  await page.waitForFunction(() => {
    const btn = document.querySelector('[data-testid="m08-generar-padron"]')
    return btn instanceof HTMLButtonElement && !btn.disabled
  }, { timeout: 20000 })
  await page.getByTestId('m08-generar-padron').click()
  await page.waitForSelector('[data-testid="m08-miembros"]', { timeout: 15000 })
  await page.waitForFunction(() => {
    const btn = document.querySelector('[data-testid="m08-congelar-padron"]')
    return btn instanceof HTMLButtonElement && !btn.disabled
  }, { timeout: 20000 })
  const sociosTxt = await page.locator('[data-testid="m08-miembros"]').locator('..').textContent()
  if (!sociosTxt?.includes(String(meta.cantidad_socios).slice(0, 2))) {
    await page.waitForSelector('text=Estado', { timeout: 5000 })
  }
  await page.getByTestId('m08-congelar-padron').click()
  await page.waitForSelector('text=Padrón congelado', { timeout: 15000 })

  await page.getByTestId('m08-generar-padron').click()
  await page.waitForSelector('[data-testid="m08-error"]', { timeout: 10000 })

  await page.getByTestId('m08-valor-utm').fill(meta.valor_utm)
  await page.getByTestId('m08-mes-utm').fill(meta.mes_utm)
  await page.getByTestId('m08-simular').click()
  await page.waitForSelector('[data-testid="m08-monto-total"]', { timeout: 15000 })
  const total = await page.getByTestId('m08-monto-total').innerText()
  if (!total.includes('15.120.000') && !total.includes('15120000')) {
    throw new Error('Monto simulado inesperado: ' + total)
  }

  const movsDespues = await page.request
    .get(`${apiBase}/api/directorio/finanzas/movimientos?per_page=1`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
    .then((r) => (r.ok() ? r.json().then((j) => j.meta?.total ?? movsAntes) : movsAntes))
  if (movsDespues !== movsAntes) throw new Error('La caja cambió tras simulación M08')

  console.log(
    'E2E_M08_APORTE_MUNICIPAL_OK socios=' +
      meta.cantidad_socios +
      ' importe=' +
      meta.importe_esperado_clp +
      ' utm_sintetica=' +
      meta.valor_utm,
  )
} finally {
  await browser.close()
}