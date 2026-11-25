import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'
import { dirname, join } from 'path'
import { fileURLToPath } from 'url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const OUT = __dirname
const BASE = 'http://localhost:5173'
const FIX = join(OUT, 'fixtures')

function minimalPdf(path) {
  const body = `%PDF-1.4
1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj
2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj
3 0 obj<</Type/Page/MediaBox[0 0 3 3]/Parent 2 0 R>>endobj
xref
0 4
0000000000 65535 f 
0000000009 00000 n 
0000000058 00000 n 
0000000115 00000 n 
trailer<</Size 4/Root 1 0 R>>
startxref
190
%%EOF`
  writeFileSync(path, body)
}

mkdirSync(FIX, { recursive: true })
minimalPdf(join(FIX, 'receta.pdf'))
minimalPdf(join(FIX, 'boleta.pdf'))
minimalPdf(join(FIX, 'boleta_atencion.pdf'))
minimalPdf(join(FIX, 'comprobante.pdf'))

const meta = {
  observada: { folio: '', monto: 0 },
  pagada: { folio: '', monto: 0, referencia: 'TRF-EA2-001', saldo: 0 },
}

async function shot(page, name) {
  await page.screenshot({ path: join(OUT, name), type: 'png', fullPage: false })
}

async function login(page, email, password) {
  await page.goto(`${BASE}/login`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await page.getByRole('button', { name: 'Ingresar' }).click()
  await page.waitForURL(/\/(socio|directorio)/)
}

async function logout(page) {
  await page.getByRole('button', { name: 'Salir' }).click()
  await page.waitForURL('**/login**')
}

async function uploadDocsMedicamentos(page) {
  const inputs = page.locator('input[type="file"]')
  await inputs.setInputFiles([join(FIX, 'receta.pdf'), join(FIX, 'boleta.pdf')])
}

async function uploadDocsConsulta(page) {
  await page.locator('input[type="file"]').setInputFiles([join(FIX, 'boleta_atencion.pdf'), join(FIX, 'comprobante.pdf')])
}

const browser = await chromium.launch({ headless: true })
const context = await browser.newContext({ viewport: { width: 1440, height: 900 } })
const page = await context.newPage()

try {
  // 01 login
  await page.goto(`${BASE}/login`)
  await shot(page, '01_login.png')

  // 02 carencia
  await login(page, 'nuevo.socio@ejemplo.cl', 'socio123')
  await page.goto(`${BASE}/socio/reembolsos`)
  await page.waitForLoadState('networkidle')
  await shot(page, '02_carencia_6_meses.png')
  await logout(page)

  // 03 plazo
  await login(page, 'elena.vargas@ejemplo.cl', 'socio123')
  await page.goto(`${BASE}/socio/reembolsos`)
  await page.locator('input[type="date"]').fill('2026-10-01')
  await page.locator('input[type="number"]').fill('25000')
  await uploadDocsMedicamentos(page)
  await page.getByRole('checkbox').check()
  const send = page.getByRole('button', { name: 'Enviar solicitud' })
  if (await send.isEnabled()) await send.click()
  await page.getByText('30 días', { exact: false }).first().waitFor({ timeout: 5000 }).catch(() => {})
  await shot(page, '03_plazo_30_dias.png')

  // 04 primera solicitud válida
  await page.locator('input[type="date"]').fill('2026-11-16')
  await uploadDocsMedicamentos(page)
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Enviar solicitud' }).click()
  await page.getByText('Solicitud registrada').waitFor({ timeout: 15000 })
  const folio1Text = await page.locator('h2').filter({ hasText: /Solicitud #/ }).innerText()
  meta.observada.folio = folio1Text.replace(/.*#/, '').trim()
  meta.observada.monto = 25000
  await shot(page, '04_solicitud_folio_real.png')

  // 05 mis solicitudes
  await page.goto(`${BASE}/socio/solicitudes`)
  await page.waitForLoadState('networkidle')
  await shot(page, '05_mis_solicitudes.png')

  await logout(page)

  // 06 bandeja
  await login(page, 'directorio@peralillo.demo', 'directorio123')
  await page.goto(`${BASE}/directorio/solicitudes`)
  await page.waitForLoadState('networkidle')
  await shot(page, '06_bandeja_directorio.png')

  // 07 observar primera
  await page.getByRole('link', { name: 'Revisar' }).first().click()
  await page.waitForURL('**/directorio/solicitudes/**')
  await page.getByRole('button', { name: 'Devolver' }).click()
  await page.locator('textarea').fill('Falta complementar antecedente requerido para la revisión.')
  await page.getByRole('dialog').getByRole('button', { name: 'Devolver' }).click()
  await page.getByText('observada', { exact: false }).first().waitFor({ timeout: 10000 }).catch(() => {})
  await shot(page, '07_solicitud_observada.png')

  await logout(page)

  // segunda solicitud elena
  await login(page, 'elena.vargas@ejemplo.cl', 'socio123')
  await page.goto(`${BASE}/socio/reembolsos`)
  await page.selectOption('select', { label: 'Consulta médica' })
  await page.locator('input[type="date"]').fill('2026-11-14')
  await page.locator('input[type="number"]').fill('25000')
  await uploadDocsConsulta(page)
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Enviar solicitud' }).click()
  await page.getByText('Solicitud registrada').waitFor({ timeout: 15000 })
  const folio2Text = await page.locator('h2').filter({ hasText: /Solicitud #/ }).innerText()
  meta.pagada.folio = folio2Text.replace(/.*#/, '').trim()
  meta.pagada.monto = 25000

  await logout(page)

  // 08 aprobar segunda
  await login(page, 'directorio@peralillo.demo', 'directorio123')
  await page.goto(`${BASE}/directorio/solicitudes`)
  const row = page.locator('tr', { hasText: 'Consulta' }).first()
  await row.getByRole('link', { name: 'Revisar' }).click()
  await page.getByRole('button', { name: 'Aprobar solicitud' }).click()
  await page.getByText('pago', { exact: false }).first().waitFor({ timeout: 10000 })
  await shot(page, '08_pago_pendiente.png')

  // 09 pago
  await page.getByRole('button', { name: 'Registrar pago' }).click()
  await page.getByLabel('Número / referencia').fill(meta.pagada.referencia)
  await page.getByLabel('Fecha').fill('2026-11-21')
  await page.locator('form').filter({ hasText: 'Registrar pago' }).getByRole('button', { name: 'Registrar pago' }).click()
  await page.getByText('Pagada', { exact: false }).first().waitFor({ timeout: 10000 }).catch(() => {})
  await shot(page, '09_pago_registrado.png')

  await logout(page)

  // 10 cartola
  await login(page, 'elena.vargas@ejemplo.cl', 'socio123')
  await page.goto(`${BASE}/socio/cartola`)
  await page.waitForLoadState('networkidle')
  const disponible = await page.locator('text=Disponible').first().textContent().catch(() => '')
  const stat = await page.locator('.stat-strip, [class*="StatStrip"]').textContent().catch(() => '')
  if (stat.includes('125')) meta.pagada.saldo = 125000
  await shot(page, '10_cartola_actualizada.png')

  writeFileSync(join(OUT, 'meta.json'), JSON.stringify(meta, null, 2))
  console.log(JSON.stringify(meta, null, 2))
} finally {
  await browser.close()
}