/**
 * CU-01 E2E: listado de períodos (requiere API :8001, Vite :5173).
 * Preparar: php backend/scripts/prepare_e2e_cu01_periodos.php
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
  await page.getByTestId('aportes-periodos-panel').waitFor({ timeout: 15_000 })
  await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes('/api/directorio/aportes/periodos?') && r.request().method() === 'GET',
    ),
    page.getByTestId('aportes-filtrar').click(),
  ])
  await page.getByTestId('aportes-periodo-fila').first().waitFor({ timeout: 15_000 })
  const filas = await page.getByTestId('aportes-periodo-fila').count()
  if (filas < 2) {
    throw new Error(`Se esperaban ≥2 períodos; hay ${filas}. Ejecute prepare_e2e_cu01_periodos.php`)
  }
  const texto = await page.getByTestId('aportes-periodos-panel').innerText()
  if (!texto.includes('2026-09') || !texto.includes('2026-08')) {
    throw new Error('Listado sin 2026-08 / 2026-09')
  }

  await page.getByTestId('aportes-filtro-desde').fill('2026-09')
  await page.getByTestId('aportes-filtro-hasta').fill('2026-09')
  await Promise.all([
    page.waitForResponse(
      (r) =>
        r.url().includes('/api/directorio/aportes/periodos?') &&
        r.url().includes('2026-09') &&
        r.status() === 200,
    ),
    page.getByTestId('aportes-filtrar').click(),
  ])
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/conciliaciones') && r.status() === 200),
    page.getByTestId('aportes-periodo-abrir').click(),
  ])
  await page.getByTestId('aportes-periodo-consulta').waitFor({ timeout: 10_000 })
  const historial = await page.getByTestId('aportes-historial-panel').innerText()
  if (!historial.includes('REGULARIZADA') || !historial.includes('$33.000')) {
    throw new Error('Historial de 2026-09 no cargó datos esperados')
  }
  const consulta = await page.getByTestId('aportes-periodo-consulta').innerText()
  if (!consulta.includes('2026-09')) {
    throw new Error('Resumen de consulta no coincide con 2026-09')
  }
  console.log('E2E_APORTES_PERIODOS_OK')
} finally {
  await browser.close()
}