#!/usr/bin/env node
/** Capturas adicionales para manual EA3 final. API :8010, Vite :5174. */
import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const capturas = join(here, 'capturas')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8010'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5174'
const clave = 'Peralillo2026'
const meta = JSON.parse(
  readFileSync(join(here, '../../../backend/database/.demo_municipal_peralillo_meta.json'), 'utf8'),
)

async function loginToken(request, email, perfil = 'directorio') {
  const res = await request.post(`${apiBase}/api/auth/login`, {
    data: { email, password: clave, perfil },
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  })
  if (!res.ok()) throw new Error(`login ${email} ${res.status()}`)
  return (await res.json()).token
}

async function shot(browser, email, path, file, perfil = 'directorio') {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const token = await loginToken(ctx.request, email, perfil)
  await ctx.addInitScript((t) => localStorage.setItem('bienestar_token', t), token)
  const page = await ctx.newPage()
  await page.goto(`${webBase}${path}`, { waitUntil: 'networkidle' })
  await page.waitForTimeout(600)
  await page.screenshot({ path: join(capturas, file), fullPage: false })
  await ctx.close()
}

const browser = await chromium.launch({ headless: true })
try {
  await shot(browser, meta.socio_email, '/socio/incorporacion', '13_socio_incorporacion.png', 'socio')
  await shot(browser, meta.socio_email, '/socio/cargas', '14_socio_cargas.png', 'socio')
  await shot(browser, meta.socio_email, '/socio/beneficios', '15_socio_beneficios.png', 'socio')
  await shot(browser, meta.socio_email, '/socio/notificaciones', '16_socio_notificaciones.png', 'socio')
  await shot(browser, meta.admin, '/directorio/incorporaciones', '17_directorio_incorporaciones.png')
  await shot(browser, meta.admin, '/directorio/beneficios', '18_directorio_beneficios.png')
  await shot(browser, meta.admin, '/directorio/bonos', '19_directorio_bonos.png')
  await shot(browser, meta.admin, '/directorio/aportes', '20_directorio_aportes.png')
  await shot(browser, meta.admin, '/directorio/auditoria', '21_directorio_auditoria.png')
  await shot(browser, meta.admin, '/directorio/notificaciones', '22_directorio_avisos.png')
  await shot(browser, meta.tesoreria, '/directorio/finanzas', '12_finanzas_consulta_tesoreria.png')
  await shot(browser, meta.admin, '/directorio/finanzas', '23_finanzas_consulta_admin.png')

  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const token = await loginToken(ctx.request, meta.admin)
  await ctx.addInitScript((t) => localStorage.setItem('bienestar_token', t), token)
  const page = await ctx.newPage()
  await page.goto(`${webBase}/directorio/reportes`, { waitUntil: 'networkidle' })
  await page.waitForSelector('[data-testid="reportes-centro"]')
  await page.getByTestId('reportes-socio').selectOption(String(meta.socio_id))
  await page.getByTestId('reportes-seccion').getByLabel('Salud (reembolsos)').check()
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 20000 })
  await page.screenshot({ path: join(capturas, '11_reportes_directorio.png'), fullPage: false })
  await ctx.close()
  console.log('CAPTURAS_MANUAL_EA3_OK')
} finally {
  await browser.close()
}