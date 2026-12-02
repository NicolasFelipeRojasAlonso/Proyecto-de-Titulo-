import { chromium } from 'playwright'
import { spawn, spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m06_bonos_invierno_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

function runPrepare() {
  if (process.env.M06_E2E_SKIP_PREPARE === '1') return
  const p = spawnSync('php', ['scripts/prepare_e2e_m06_bonos_invierno.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
  if (p.status !== 0) throw new Error('prepare E2E M06 falló')
}

runPrepare()
const verify = spawnSync('php', ['scripts/verify_e2e_http_m06_bonos.php', apiBase], { cwd: join(root, 'backend'), encoding: 'utf8' })
if (verify.status !== 0) {
  console.error(verify.stderr || verify.stdout)
  throw new Error('Verificación HTTP/SQLite falló; inicie API con database/.e2e_m06_bonos_invierno_meta.json → database.sqlite')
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
  const h = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  await page.goto(`${webBase}/directorio/bonos`)
  await page.waitForSelector('[data-testid="bonos-masivos-panel"]')

  await page.getByTestId('m06-crear').click()
  await page.waitForSelector('text=Liquidación #', { timeout: 15000 })

  await page.getByTestId('m06-padron').click()
  await page.waitForSelector('text=incluidos', { timeout: 15000 })

  await page.getByTestId('m06-calcular').click()
  await page.waitForSelector('[data-testid="m06-total"]', { timeout: 15000 })
  const totalTxt = await page.getByTestId('m06-total').innerText()
  if (!totalTxt.includes('50.126') && !totalTxt.includes('50126')) {
    throw new Error('Total UI inesperado: ' + totalTxt)
  }

  const rows = await page.getByTestId('m06-partidas').locator('tbody tr').allInnerTexts()
  const tieneIncluido = rows.some((r) => r.includes('INCLUIDO') && (r.includes('50.126') || r.includes('50126')))
  const tieneCarencia = rows.some((r) => r.includes('EXCLUIDO') && r.includes('Carencia'))
  if (!tieneIncluido || !tieneCarencia) throw new Error('Partidas demo incompletas: ' + rows.join(' | '))

  await page.getByTestId('m06-validar').click()
  await page.waitForSelector('text=VALIDADA', { timeout: 10000 })

  await page.getByTestId('m06-confirmar').click()
  await page.waitForSelector('text=confirmada', { timeout: 15000 })

  const liqCreate = await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones`, {
    headers: h,
    data: {
      beneficio_codigo: 'INVIERNO',
      periodo_clave: '2026-08',
      fecha_corte: '2026-08-28',
      fecha_referencia_regla: '2026-08-01',
      respaldo_documento_id: meta.respaldo_documento_id,
    },
  })
  const liq2 = (await liqCreate.json()).data
  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq2.liquidacion_id}/fuentes`, { headers: h, data: {} })
  const calc2 = (await (await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq2.liquidacion_id}/calcular`, { headers: h, data: {} })).json()).data
  const val2 = (await (await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq2.liquidacion_id}/validar`, {
    headers: h,
    data: { revision_id: calc2.revision_id, version_esperada: 1 },
  })).json()).data

  const dupKey = 'e2e-m06-dup-otorg'
  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq2.liquidacion_id}/confirmar`, {
    headers: { ...h, 'Idempotency-Key': dupKey + '-1' },
    data: {
      revision_id: calc2.revision_id,
      version_esperada: 2,
      huella: val2.huella,
      evidencia_acuerdo_id: 100,
    },
  })

  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq2.liquidacion_id}/confirmar`, {
    headers: { ...h, 'Idempotency-Key': dupKey + '-2' },
    data: {
      revision_id: calc2.revision_id,
      version_esperada: 1,
      huella: val2.huella,
      evidencia_acuerdo_id: 100,
    },
  }).then((r) => {
    if (r.status() !== 409) throw new Error('Esperaba 409 versión obsoleta, fue ' + r.status())
  })

  const reidem = await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq2.liquidacion_id}/confirmar`, {
    headers: { ...h, 'Idempotency-Key': dupKey + '-1' },
    data: {
      revision_id: calc2.revision_id,
      version_esperada: 2,
      huella: val2.huella,
      evidencia_acuerdo_id: 100,
    },
  })
  if (!reidem.ok()) throw new Error('Reintento idempotente debería 200')

  console.log('E2E_M06_BONOS_INVIERNO_OK total_ui=' + totalTxt.trim())
} finally {
  await browser.close()
}