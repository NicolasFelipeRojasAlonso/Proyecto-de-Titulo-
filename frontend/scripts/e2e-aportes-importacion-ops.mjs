/**
 * E2E descarte y sustitución. Preparar: php backend/scripts/prepare_e2e_importacion_ops.php
 */
import { chromium } from 'playwright'
import { fileURLToPath } from 'node:url'
import { dirname, join, resolve } from 'node:path'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const fixtures = join(root, 'backend/tests/fixtures/aportes/demo')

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

  await page.getByTestId('aportes-import-periodo').fill('2026-10')
  await page.locator('input[type="file"]').setInputFiles(join(fixtures, 'nomina_valida_demo.xlsx'))
  await page.getByRole('button', { name: 'Cargar nómina' }).click()
  await page.getByRole('button', { name: 'Validar nómina' }).waitFor({ timeout: 20_000 })
  await page.getByRole('button', { name: 'Validar nómina' }).click()
  await page.getByTestId('aportes-descarte-panel').waitFor({ timeout: 15_000 })
  await page.getByTestId('aportes-motivo-descarte').fill('Prueba E2E descarte')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/descartar') && r.status() === 200),
    page.getByTestId('aportes-descartar').click(),
  ])
  await page.getByText('Descartada').first().waitFor({ timeout: 10_000 })

  await page.getByTestId('aportes-import-periodo').fill('2026-11')
  await page.locator('input[type="file"]').setInputFiles(join(fixtures, 'nomina_valida_demo.xlsx'))
  await page.getByRole('button', { name: 'Cargar nómina' }).click()
  await page.getByRole('button', { name: 'Validar nómina' }).waitFor({ timeout: 20_000 })
  await page.getByRole('button', { name: 'Validar nómina' }).click()
  await page.getByTestId('aportes-sustitucion-panel').waitFor({ timeout: 15_000 })
  await page.getByTestId('aportes-motivo-sustitucion').fill('Corrección certificada E2E')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/confirmar') && r.request().method() === 'POST'),
    page.getByTestId('aportes-confirmar-sustitucion').click(),
  ])
  await page.getByText('Nómina sustituta confirmada').waitFor({ timeout: 15_000 })

  console.log('E2E_APORTES_IMPORTACION_OPS_OK')
} finally {
  await browser.close()
}