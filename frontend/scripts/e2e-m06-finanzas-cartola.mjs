import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m06_bonos_invierno_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const pdfPath = join(__dirname, '../test-fixtures/comprobante-e2e.pdf')

if (process.env.M06_E2E_SKIP_PREPARE !== '1') {
  spawnSync('php', ['scripts/prepare_e2e_m06_bonos_invierno.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
}
const verify = spawnSync('php', ['scripts/verify_e2e_http_m06_bonos.php', apiBase], { cwd: join(root, 'backend'), encoding: 'utf8' })
if (verify.status !== 0) throw new Error('Verificación HTTP falló')
console.log((verify.stdout || '').trim())

async function loginDirectorio(page) {
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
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

  const liq = (
    await (
      await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones`, {
        headers: h,
        data: {
          beneficio_codigo: 'INVIERNO',
          periodo_clave: '2026-08',
          fecha_corte: '2026-08-28',
          fecha_referencia_regla: '2026-08-01',
          respaldo_documento_id: meta.respaldo_documento_id,
        },
      })
    ).json()
  ).data

  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/fuentes`, { headers: h, data: {} })
  const calc = (await (await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/calcular`, { headers: h, data: {} })).json()).data
  const val = (
    await (
      await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/validar`, {
        headers: h,
        data: { revision_id: calc.revision_id, version_esperada: 1 },
      })
    ).json()
  ).data
  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/confirmar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-m06-fc-conf' },
    data: {
      revision_id: calc.revision_id,
      version_esperada: 2,
      huella: val.huella,
      evidencia_acuerdo_id: 100,
    },
  })
  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/procesar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-m06-fc-desp' },
    data: {},
  })

  await page.goto(`${webBase}/directorio/finanzas`)
  await page.waitForSelector('[data-testid="finanzas-entregas"]')
  while ((await page.getByTestId('recibir-entrega').count()) > 0) {
    await page.getByTestId('recibir-entrega').first().click()
    await page.waitForTimeout(500)
  }
  while ((await page.getByTestId('visar-orden').count()) > 0) {
    await page.getByTestId('visar-orden').first().click()
    await page.waitForTimeout(500)
  }

  const ordenesRes = await page.request.get(`${apiBase}/api/directorio/finanzas/ordenes?per_page=20`, { headers: h })
  const ordenesApi = (await ordenesRes.json()).data
    .filter((o) => o.liquidacion_id === liq.liquidacion_id)
    .sort((a, b) => a.orden_id - b.orden_id)
  if (ordenesApi.length !== 2) throw new Error('Se esperaban 2 órdenes en liquidación')
  const [ordenA, ordenB] = ordenesApi

  await page.reload()
  await page.waitForSelector('[data-testid="registrar-orden-pago"]')

  await page.locator('[data-testid="finanzas-ordenes"] tbody tr').filter({ hasText: ordenA.socio?.nombre ?? 'Elena' }).getByTestId('registrar-orden-pago').click()
  await page.getByTestId('finanzas-modal-registrar-pago').waitFor()
  await page.getByTestId('finanzas-registrar-referencia').fill('TR-E2E-M06-A')
  await page.getByTestId('finanzas-registrar-comprobante').setInputFiles(pdfPath)
  await page.waitForSelector('text=Respaldo:', { timeout: 15_000 })
  await page.getByTestId('finanzas-registrar-confirmar').click()
  await page.waitForSelector('[data-testid="finanzas-modal-registrar-pago"]', { state: 'detached', timeout: 15_000 })

  const elenaLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: 'elena.vargas@ejemplo.cl', password: 'socio123' },
  })
  await page.goto(`${webBase}/socio/cartola`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), (await elenaLogin.json()).token)
  await page.reload()
  await page.waitForSelector('[data-testid="cartola-ayudas"]', { timeout: 15_000 })
  const ayudaTxt = await page.getByTestId('cartola-ayuda-fila').first().innerText()
  if (!ayudaTxt.includes('50.126') && !ayudaTxt.includes('50126')) throw new Error('Cartola sin ayuda: ' + ayudaTxt)

  await loginDirectorio(page)
  await page.goto(`${webBase}/directorio/finanzas`)
  await page.getByTestId('finanzas-registrar-lote').click()
  await page.getByTestId('finanzas-modal-registrar-lote').waitFor()

  await page.getByTestId(`finanzas-lote-ref-${ordenB.orden_id}`).fill('AB')
  await page.getByTestId('finanzas-lote-confirmar').click()
  await page.getByTestId('finanzas-lote-resumen').waitFor({ timeout: 15_000 })
  let resumen = await page.getByTestId('finanzas-lote-resumen').innerText()
  if (!resumen.includes('Pendiente')) throw new Error('Fila fallida esperada: ' + resumen)

  await page.getByTestId('finanzas-lote-corregir').click()
  await page.getByTestId(`finanzas-lote-ref-${ordenB.orden_id}`).fill('TR-E2E-M06-B')
  await page.getByTestId(`finanzas-lote-comp-${ordenB.orden_id}`).setInputFiles(pdfPath)
  await page.waitForTimeout(800)
  await page.getByTestId('finanzas-lote-confirmar').click()
  await page.getByTestId('finanzas-lote-resumen').waitFor({ timeout: 30_000 })
  resumen = await page.getByTestId('finanzas-lote-resumen').innerText()
  if (!resumen.toLowerCase().includes('registrad')) throw new Error('Debería haber acreditación en lote: ' + resumen)
  if (!resumen.toLowerCase().includes('ya registrada')) throw new Error('Primera orden debía figurar repetida: ' + resumen)

  const movs = await page.request.get(`${apiBase}/api/directorio/finanzas/ordenes?per_page=20`, { headers: h })
  const pagadas = (await movs.json()).data.filter((o) => o.liquidacion_id === liq.liquidacion_id && o.estado === 'PAGADO_ACREDITADO')
  if (pagadas.length !== 2) throw new Error('Deben haber 2 órdenes pagadas')
  const uniq = new Set(pagadas.map((o) => o.movimiento_financiero_id))
  if (uniq.size !== 2) throw new Error('Egresos duplicados')

  const av2 = (await (await page.request.get(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/avance`, { headers: h })).json()).data
  if (av2.estado !== 'PROCESADA') throw new Error('Lote no PROCESADA')

  console.log('E2E_M06_FINANZAS_CARTOLA_OK liquidacion=' + liq.liquidacion_id)
} finally {
  await browser.close()
}