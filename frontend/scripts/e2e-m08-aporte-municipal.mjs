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

function contarMovimientosSqlite() {
  const r = spawnSync('php', ['scripts/count_e2e_sqlite_movimientos.php'], { cwd: backendRoot, encoding: 'utf8' })
  if (r.status !== 0) throw new Error('No se pudo contar movimientos E2E')
  return parseInt(String(r.stdout).trim(), 10)
}

async function fetchAporteDetalle(request, token) {
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' }
  const listRes = await request.get(`${apiBase}/api/directorio/aportes-municipales`, { headers })
  if (!listRes.ok()) return null
  const list = await listRes.json()
  const id = list.data?.[0]?.id
  if (!id) return null
  const detRes = await request.get(`${apiBase}/api/directorio/aportes-municipales/${id}`, { headers })
  if (!detRes.ok()) return null
  return (await detRes.json()).data
}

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

  const movsAntes = contarMovimientosSqlite()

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

  if (contarMovimientosSqlite() !== movsAntes) throw new Error('La caja cambió tras simulación M08')

  await page.getByTestId('m08-guardar-calculo').click()
  await page.waitForSelector('[data-testid="m08-calculo-resumen"]', { timeout: 15000 })
  if (contarMovimientosSqlite() !== movsAntes) throw new Error('La caja cambió tras guardar cálculo M08')

  await page.getByTestId('m08-confirmar-calculo').click()
  await page.waitForSelector('text=Cálculo anual confirmado', { timeout: 15000 })
  const resumen = await page.getByTestId('m08-calculo-resumen').innerText()
  if (!resumen.includes('15.120.000') && !resumen.includes('15120000')) {
    throw new Error('Cálculo confirmado inesperado: ' + resumen)
  }
  if (contarMovimientosSqlite() !== movsAntes) throw new Error('La caja cambió tras confirmar cálculo M08')
  const trasConfirmar = await fetchAporteDetalle(page.request, token)
  if (!trasConfirmar || trasConfirmar.estado !== 'CONFIRMADO' || trasConfirmar.monto_calculado_clp !== meta.importe_esperado_clp) {
    throw new Error('Aporte confirmado inconsistente')
  }

  await page.getByTestId('m08-recepcion-1').click()
  await page.waitForFunction(
    () => {
      const el = document.querySelector('[data-testid="m08-totales-recepcion"]')
      return el?.textContent?.includes('8.000.000') || el?.textContent?.includes('8000000')
    },
    { timeout: 20000 },
  )
  await page.getByTestId('m08-recepcion-2').click()
  await page.waitForFunction(
    () => {
      const el = document.querySelector('[data-testid="m08-totales-recepcion"]')
      const t = el?.textContent ?? ''
      return (
        (t.includes('15.000.000') || t.includes('15000000')) &&
        (t.includes('15.120.000') || t.includes('15120000'))
      )
    },
    { timeout: 20000 },
  )

  const trasRecepciones = await fetchAporteDetalle(page.request, token)
  if (
    !trasRecepciones ||
    (trasRecepciones.transferencias?.length ?? 0) !== 2 ||
    trasRecepciones.total_recibido_clp !== meta.total_recibido_esperado_clp ||
    trasRecepciones.monto_calculado_clp !== meta.importe_esperado_clp
  ) {
    throw new Error('Recepciones o totales inconsistentes')
  }
  if (contarMovimientosSqlite() !== movsAntes + 2) {
    throw new Error(`Se esperaban 2 ingresos nuevos en caja (antes=${movsAntes})`)
  }

  await page.getByTestId('m08-recepcion-dup').click()
  await page.waitForTimeout(800)
  const trasDup = await fetchAporteDetalle(page.request, token)
  if ((trasDup?.transferencias?.length ?? 0) !== 2) throw new Error('Idempotencia falló: duplicó ingreso')
  if (contarMovimientosSqlite() !== movsAntes + 2) throw new Error('Idempotencia falló: duplicó movimiento en caja')

  console.log(
    'E2E_M08_APORTE_MUNICIPAL_OK socios=' +
      meta.cantidad_socios +
      ' importe=' +
      meta.importe_esperado_clp +
      ' recibido=' +
      meta.total_recibido_esperado_clp +
      ' utm_sintetica=' +
      meta.valor_utm,
  )
} finally {
  await browser.close()
}