#!/usr/bin/env node
/**
 * Capturas EA3 adicionales (Finanzas consulta + Reportes Directorio).
 * Requiere API demo :8010 y Vite :5173.
 */
import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const capturas = join(here, 'capturas')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8010'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const clave = 'Peralillo2026'
const meta = JSON.parse(
  readFileSync(
    join(here, '../../../backend/database/.demo_municipal_peralillo_meta.json'),
    'utf8',
  ),
)

async function loginToken(request, email) {
  const res = await request.post(`${apiBase}/api/auth/login`, {
    data: { email, password: clave, perfil: 'directorio' },
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  })
  if (!res.ok()) throw new Error(`login ${email} ${res.status()}`)
  return (await res.json()).token
}

/** Token antes del bootstrap de main.ts (restaurarSesion). */
async function abrirAutenticado(page, ctx, email, path) {
  const token = await loginToken(ctx.request, email)
  await page.context().addInitScript((t) => {
    localStorage.setItem('bienestar_token', t)
  }, token)
  await page.goto(`${webBase}${path}`, { waitUntil: 'networkidle' })
  await page.waitForTimeout(800)
}

const browser = await chromium.launch({ headless: true })
try {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page = await ctx.newPage()
  await abrirAutenticado(page, ctx, 'administracion@peralillo.demo', '/directorio/reportes')
  await page.waitForSelector('[data-testid="reportes-centro"]', { timeout: 25000 })
  await page.getByTestId('reportes-socio').selectOption(String(meta.socio_id))
  await page.getByTestId('reportes-seccion').getByLabel('Salud (reembolsos)').check()
  await page.getByTestId('reportes-consultar').click()
  await page.waitForSelector('[data-testid="reportes-vista-previa"]', { timeout: 20000 })
  await page.screenshot({ path: join(capturas, '11_reportes_directorio.png'), fullPage: false })
  await ctx.close()

  const ctx2 = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page2 = await ctx2.newPage()
  await abrirAutenticado(page2, ctx2, 'tesoreria@peralillo.demo', '/directorio/finanzas')
  await page2.waitForURL((u) => u.pathname.includes('finanzas'), { timeout: 25000 })
  await page2.waitForTimeout(1000)
  await page2.screenshot({ path: join(capturas, '12_finanzas_consulta_tesoreria.png'), fullPage: false })
  console.log('CAPTURAS_EA3_FINANZAS_REPORTES_OK')
} finally {
  await browser.close()
}