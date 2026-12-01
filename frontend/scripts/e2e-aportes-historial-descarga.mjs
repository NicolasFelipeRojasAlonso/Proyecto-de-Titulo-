/**
 * E2E descarga contextual desde historial (sustitución IMP-09).
 * Preparar: php backend/scripts/prepare_e2e_historial_descarga.php
 * API :8001, Vite :5173, DB=aportes_e2e_historial_descarga.sqlite
 */
import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const metaPath = join(here, '../../backend/database/.e2e_historial_descarga_meta.json')
const meta = JSON.parse(readFileSync(metaPath, 'utf8'))

async function login(page) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/aportes')
  await page.getByLabel('Correo').fill('directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill('directorio123')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.status() === 200),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  await login(page)
  await page.getByTestId('aportes-historial-mes').fill(meta.periodo)
  await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes('/conciliaciones') && r.request().method() === 'GET' && r.status() === 200,
    ),
    page.getByTestId('aportes-historial-cargar').click(),
  ])
  const panel = page.getByTestId('aportes-historial-panel')
  await panel.getByText('REGULARIZADA').first().waitFor({ timeout: 15_000 })
  const filaRegularizada = panel
    .locator('tbody tr')
    .filter({ hasText: `v${meta.version_regularizada}` })
    .first()
  if ((await filaRegularizada.count()) === 0) {
    await panel
      .locator('tbody tr')
      .filter({ hasText: 'REGULARIZADA' })
      .filter({ hasNotText: 'vigente' })
      .first()
      .getByRole('button', { name: 'Abrir' })
      .click()
  } else {
    await filaRegularizada.getByRole('button', { name: 'Abrir' }).click()
  }
  await page.getByTestId('aportes-historial-detalle').waitFor({ timeout: 10_000 })
  const btn = page.getByTestId('aportes-historial-descargar')
  await btn.waitFor({ timeout: 10_000 })
  const [download] = await Promise.all([page.waitForEvent('download'), btn.click()])
  const ruta = await download.path()
  if (!ruta) throw new Error('Descarga sin archivo temporal')
  const buf = readFileSync(ruta)
  const hash = createHash('sha256').update(buf).digest('hex')
  if (hash !== meta.sha256_original) {
    throw new Error(`Hash descarga ${hash} ≠ esperado ${meta.sha256_original}`)
  }
  console.log('E2E_APORTES_HISTORIAL_DESCARGA_OK')
  console.log(`hash_descarga=${hash}`)
} finally {
  await browser.close()
}