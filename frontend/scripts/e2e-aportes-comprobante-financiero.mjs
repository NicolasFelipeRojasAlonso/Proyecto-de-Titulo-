/**
 * Carga privada M07: adjuntar PDF, abonar, descargar comprobante desde historial.
 * Preparar: php backend/scripts/prepare_e2e_comprobante_financiero.php
 * API :8001, Vite :5173, DB=aportes_e2e_comprobante.sqlite
 */
import { readFileSync } from 'node:fs'
import { createHash } from 'node:crypto'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const meta = JSON.parse(readFileSync(join(here, '../../backend/database/.e2e_comprobante_meta.json'), 'utf8'))
const pdfPath = join(here, '../test-fixtures/comprobante-e2e.pdf')
const pdfSha = createHash('sha256').update(readFileSync(pdfPath)).digest('hex')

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

async function adjuntarAbono(page) {
  const adj = page.getByTestId('aportes-abono-adjuntar')
  await adj.waitFor({ state: 'visible', timeout: 15_000 })
  const [up] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/directorio/documentos') && r.request().method() === 'POST'),
    adj.setInputFiles(pdfPath),
  ])
  if (!up.ok()) throw new Error(`Upload comprobante: ${up.status()} ${await up.text()}`)
  const body = await up.json()
  const docId = body?.data?.documento_id
  if (!docId) throw new Error('Sin documento_id en respuesta de carga')
  await page.getByText(`Comprobante:`).waitFor({ timeout: 10_000 })
  return docId
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  await login(page)
  await abrirPeriodo(page, meta.periodo)
  await page.getByTestId('aportes-abono-panel').waitFor({ timeout: 15_000 })
  const docId = await adjuntarAbono(page)
  await page.getByTestId('aportes-abono-monto').fill('75000')
  const [abonoResp] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/abonos') && r.request().method() === 'POST'),
    page.getByTestId('aportes-abono-registrar').click(),
  ])
  if (!abonoResp.ok()) throw new Error(`Abono: ${abonoResp.status()}`)

  await page.getByTestId('aportes-historial-mes').fill(meta.periodo)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/conciliaciones?') && r.status() === 200),
    page.getByTestId('aportes-historial-cargar').click(),
  ])
  await page.getByTestId('aportes-historial-panel').getByRole('button', { name: 'Abrir' }).first().click()
  await page.getByTestId('aportes-historial-comprobantes').waitFor({ timeout: 15_000 })

  await Promise.all([
    page.waitForResponse(
      (r) =>
        r.url().includes(`/directorio/documentos/${docId}/descarga`) &&
        r.request().method() === 'GET' &&
        r.ok(),
    ),
    page.getByTestId('aportes-historial-descargar-comprobante').first().click(),
  ])

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const dlApi = await page.request.get(
    `http://127.0.0.1:8001/api/directorio/documentos/${docId}/descarga?tipo=COMPROBANTE_ABONO`,
    {
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: 'application/octet-stream',
      },
    },
  )
  if (!dlApi.ok()) throw new Error(`Descarga API: ${dlApi.status()}`)
  const buf = await dlApi.body()
  const sha = createHash('sha256').update(buf).digest('hex')

  console.log('E2E_APORTES_COMPROBANTE_OK')
  console.log(`documento_id=${docId}`)
  console.log(`sha256_descarga=${sha}`)
  console.log(`sha256_fixture=${pdfSha}`)
  if (sha !== pdfSha) throw new Error('Hash descargado no coincide con fixture PDF')
} finally {
  await browser.close()
}