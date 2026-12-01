/**
 * Requiere: API :8001, Vite :5173, BD E2E con período 2026-09 (escenario CON-09).
 * Ejecutar antes: php backend/scripts/seed_e2e_historial_con09.php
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
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  await login(page)
  await page.getByTestId('aportes-historial-mes').fill('2026-09')
  await page.getByTestId('aportes-historial-cargar').click()
  await page.getByRole('columnheader', { name: 'Versión' }).waitFor({ timeout: 15_000 })
  const texto = await page.getByTestId('aportes-historial-panel').innerText()
  if (!texto.includes('REGULARIZADA') && !texto.includes('regularizada')) {
    throw new Error('El historial no muestra estados de conciliación; ejecute seed_e2e_historial_con09.php')
  }
  await page.getByRole('button', { name: 'Abrir' }).first().click()
  await page.getByTestId('aportes-historial-detalle').waitFor({ timeout: 10_000 })
  console.log('E2E_APORTES_HISTORIAL_OK')
} finally {
  await browser.close()
}