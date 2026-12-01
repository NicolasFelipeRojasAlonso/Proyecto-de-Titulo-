/**
 * Requiere: API :8001, Vite :5173, BD E2E con período 2026-09 (escenario CON-09).
 * Ejecutar antes: php backend/scripts/prepare_e2e_cu01_periodos.php (o prepare_e2e_historial_con09.php)
 */
import { chromium } from 'playwright'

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
  await page.getByTestId('aportes-historial-mes').fill('2026-09')
  await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes('/conciliaciones') && r.request().method() === 'GET' && r.status() === 200,
    ),
    page.getByTestId('aportes-historial-cargar').click(),
  ])
  const texto = await page.getByTestId('aportes-historial-panel').innerText()
  if (!texto.includes('REGULARIZADA')) {
    throw new Error('El historial no muestra REGULARIZADA; ejecute seed_e2e_historial_con09.php')
  }
  if (!texto.includes('$33.000') || !texto.includes('$32.000')) {
    throw new Error('Historial sin montos CON-09 (33.000 / 32.000 en directos)')
  }
  await page.getByTestId('aportes-historial-panel').getByRole('button', { name: 'Abrir' }).first().click()
  await page.getByTestId('aportes-historial-detalle').waitFor({ timeout: 10_000 })
  console.log('E2E_APORTES_HISTORIAL_OK')
} finally {
  await browser.close()
}