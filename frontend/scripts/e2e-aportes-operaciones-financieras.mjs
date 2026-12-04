/**
 * CU-05/07/08 E2E desde UI. Preparar: php backend/scripts/prepare_e2e_operaciones_financieras.php
 */
import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const meta = JSON.parse(readFileSync(join(here, '../../backend/database/.e2e_operaciones_meta.json'), 'utf8'))
const pdfComprobante = join(here, '../test-fixtures/comprobante-e2e.pdf')
const pdfSha = createHash('sha256').update(readFileSync(pdfComprobante)).digest('hex')

const TIPO_POR_TEST_ID = {
  'aportes-abono-adjuntar': 'COMPROBANTE_ABONO',
  'aportes-reg-adjuntar': 'COMPROBANTE_REGULARIZACION',
  'aportes-reverso-adjuntar': 'COMPROBANTE_REVERSO',
}

async function adjuntarSiVisible(page, testId) {
  const input = page.getByTestId(testId)
  if ((await input.count()) === 0) return null
  const [up] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/directorio/documentos') && r.request().method() === 'POST'),
    input.setInputFiles(pdfComprobante),
  ])
  if (!up.ok()) throw new Error(`Carga comprobante ${testId}: ${up.status()} ${await up.text()}`)
  const body = await up.json()
  await page.getByText('Comprobante:').last().waitFor({ timeout: 15_000 })
  const docId = body?.data?.documento_id
  if (!docId) throw new Error(`Sin documento_id tras carga (${testId})`)
  return { documento_id: docId, tipo: TIPO_POR_TEST_ID[testId] }
}

async function verificarDescargaComprobante(page, docId, tipo) {
  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const res = await page.request.get(
    `http://127.0.0.1:8001/api/directorio/documentos/${docId}/descarga?tipo=${tipo}`,
    { headers: { Authorization: `Bearer ${token}`, Accept: 'application/octet-stream' } },
  )
  if (!res.ok()) throw new Error(`Descarga ${tipo} #${docId}: ${res.status()}`)
  const sha = createHash('sha256').update(await res.body()).digest('hex')
  if (sha !== pdfSha) throw new Error(`Hash comprobante ${docId} no coincide`)
}

async function login(page) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/aportes')
  await page.getByLabel('Correo').fill('directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill('directorio123')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.status() === 200),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
}

async function abrirPeriodo(page, mes) {
  await page.getByTestId('aportes-filtro-desde').fill(mes)
  await page.getByTestId('aportes-filtro-hasta').fill(mes)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/aportes/periodos?') && r.status() === 200),
    page.getByTestId('aportes-filtrar').click(),
  ])
  await Promise.all([
    page.waitForResponse((r) => r.url().includes(`/periodos/${mes}`) && r.status() === 200),
    page.getByTestId('aportes-periodo-abrir').first().click(),
  ])
  await page.getByTestId('aportes-periodo-consulta').waitFor()
}

async function previsualizarYConfirmar(page) {
  await page.getByTestId('aportes-periodo-previsualizar').waitFor({ state: 'visible', timeout: 15_000 })
  const [prev] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/conciliaciones/previsualizar'), { timeout: 60_000 }),
    page.getByTestId('aportes-periodo-previsualizar').click(),
  ])
  if (!prev.ok()) throw new Error(`Previsualizar: ${prev.status()} ${await prev.text()}`)
  const body = await prev.json()
  await page.getByTestId('aportes-periodo-preview-socios').waitFor({ state: 'visible', timeout: 15_000 })
  const [confResp] = await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes('/conciliaciones/confirmar') && r.request().method() === 'POST',
      { timeout: 60_000 },
    ),
    page.getByTestId('aportes-periodo-confirmar-conciliacion').click(),
  ])
  if (!confResp.ok()) throw new Error(`Confirmar: ${confResp.status()} ${await confResp.text()}`)
  await page.waitForResponse(
    (r) => r.url().includes(`/periodos/${meta.periodo}`) && r.request().method() === 'GET' && r.status() === 200,
    { timeout: 30_000 },
  )
  return body.data.huella
}

async function esperarRecargaPeriodo(page) {
  await page.waitForResponse(
    (r) => r.url().includes(`/periodos/${meta.periodo}`) && r.request().method() === 'GET',
    { timeout: 30_000 },
  )
}

async function abrirBrechasParaRegularizar(page, run) {
  const tabla = page.getByTestId('aportes-socios-evaluacion')
  const preview = page.getByTestId('aportes-periodo-preview-socios')
  const evalCount = page.getByTestId('aportes-eval-count')
  if ((await evalCount.count()) === 0) {
    await page.getByTestId('aportes-periodo-previsualizar').click()
    await page.waitForResponse((r) => r.url().includes('/conciliaciones/previsualizar'), { timeout: 60_000 })
    await preview.waitFor({ state: 'visible', timeout: 15_000 })
  }
  if (await tabla.isVisible().catch(() => false)) {
    await tabla.scrollIntoViewIfNeeded()
    await tabla.locator('tr', { hasText: run }).getByTestId('aportes-regularizar-socio').click()
  } else {
    await preview.scrollIntoViewIfNeeded()
    await preview.locator('tr', { hasText: run }).getByTestId('aportes-regularizar-preview').click()
  }
}

async function regularizarDesdeEvaluacion(page, run, monto, referencia) {
  await abrirBrechasParaRegularizar(page, run)
  await page.getByTestId('aportes-regularizacion-formulario').waitFor({ state: 'visible', timeout: 15_000 })
  const carga = await adjuntarSiVisible(page, 'aportes-reg-adjuntar')
  await page.getByTestId('aportes-reg-monto').fill(String(monto))
  await page.getByTestId('aportes-reg-referencia').fill(referencia)
  const [regResp] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/regularizaciones') && r.request().method() === 'POST'),
    page.getByTestId('aportes-reg-confirmar').click(),
  ])
  if (!regResp.ok()) throw new Error(`Regularización ${run}: ${regResp.status()} ${await regResp.text()}`)
  return carga
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

const comprobantesVinculados = []

try {
  await login(page)
  await abrirPeriodo(page, meta.periodo)

  await page.getByTestId('aportes-abono-panel').waitFor({ timeout: 15_000 })
  const cAbono = await adjuntarSiVisible(page, 'aportes-abono-adjuntar')
  if (cAbono) comprobantesVinculados.push(cAbono)
  await page.getByTestId('aportes-abono-monto').fill('75000')
  const [abonoResp] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/abonos') && r.request().method() === 'POST'),
    page.getByTestId('aportes-abono-registrar').click(),
  ])
  if (!abonoResp.ok()) throw new Error(`Abono: ${abonoResp.status()}`)

  const hashConc = await previsualizarYConfirmar(page)
  await esperarRecargaPeriodo(page)
  await page.getByTestId('aportes-eval-count').waitFor({ state: 'attached', timeout: 30_000 })

  const cRegA = await regularizarDesdeEvaluacion(page, '15.678.901-1', 1000, 'REG-E2E-S02-A')
  if (cRegA) comprobantesVinculados.push(cRegA)
  await esperarRecargaPeriodo(page)
  await previsualizarYConfirmar(page)
  await esperarRecargaPeriodo(page)

  const cRegB = await regularizarDesdeEvaluacion(page, '18.765.432-7', 32000, 'REG-E2E-S03-B')
  if (cRegB) comprobantesVinculados.push(cRegB)
  await esperarRecargaPeriodo(page)
  await previsualizarYConfirmar(page)

  const regS02 = page.getByTestId('aportes-movimientos-panel').locator('li', { hasText: '15.678.901-1' })
  await regS02.getByTestId('aportes-revertir-regularizacion').click()
  await page.getByTestId('aportes-reverso-motivo').fill('Reverso S-02 E2E')
  const cRev = await adjuntarSiVisible(page, 'aportes-reverso-adjuntar')
  if (cRev) comprobantesVinculados.push(cRev)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/revertir') && r.request().method() === 'POST'),
    page.getByTestId('aportes-reverso-confirmar').click(),
  ])
  await previsualizarYConfirmar(page)
  await esperarRecargaPeriodo(page)

  const evalWrap = page.getByTestId('aportes-socios-evaluacion')
  await evalWrap.waitFor({ state: 'visible', timeout: 30_000 })
  const textoS02 = await evalWrap.locator('tr', { hasText: '15.678.901-1' }).innerText()
  const textoS03 = await evalWrap.locator('tr', { hasText: '18.765.432-7' }).innerText()
  if (!textoS02.includes('-1.000') && !textoS02.includes('$-1.000')) {
    throw new Error(`S-02 sin brecha -1.000: ${textoS02}`)
  }
  if (!/al.?d[ií]a|AL_DIA/i.test(textoS03)) throw new Error(`S-03 no al día: ${textoS03}`)

  await page.getByTestId('aportes-historial-mes').fill(meta.periodo)
  await page.getByTestId('aportes-historial-cargar').click()
  await page
    .getByTestId('aportes-historial-panel')
    .locator('tr', { hasText: 'REGULARIZADA' })
    .first()
    .getByRole('button', { name: 'Abrir' })
    .click()
  const hist = await page.getByTestId('aportes-historial-detalle').innerText()
  if (!hist.includes('$33.000')) throw new Error('Snapshot REGULARIZADA histórico alterado')

  for (const c of comprobantesVinculados) {
    await verificarDescargaComprobante(page, c.documento_id, c.tipo)
  }

  console.log('E2E_APORTES_OPERACIONES_OK')
  console.log(`huella_conciliacion_tras_abono=${hashConc}`)
  console.log(`comprobantes_vinculados=${comprobantesVinculados.length}`)
  console.log(`sha256_comprobante_fixture=${pdfSha}`)
} finally {
  await browser.close()
}