import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m02_soc11.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepare()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m02_soc11_meta.json'), 'utf8'))

async function login(page, email, password, perfil) {
  await page.goto(`${webBase}/login?perfil=${perfil}`)
  await page.evaluate(() => localStorage.removeItem('bienestar_token'))
  await page.reload()
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(new RegExp(`/${perfil}`), { timeout: 20_000 })
}

async function afirmarFoco(page, testId) {
  await page.getByTestId(testId).focus()
  const focused = await page.evaluate(() => document.activeElement?.getAttribute('data-testid'))
  if (focused !== testId) throw new Error(`foco_esperado=${testId} actual=${focused}`)
}

async function flujoPostulante(page, postulanteEmail, run, label) {
  await login(page, postulanteEmail, meta.postulante_password, 'socio')
  await page.goto(`${webBase}/socio/incorporacion`)

  await afirmarFoco(page, 'inc-nombre')
  await page.getByTestId('inc-nombre').fill(`Postulante ${label} UI`)
  await page.getByTestId('inc-run').fill(run)
  await page.getByTestId('inc-grado').fill('Administrativo grado 12')
  await page.locator('label.checkbox input[type="checkbox"]').check()

  await page.locator('div.filters input').first().fill('Carga incompleta')
  await page.getByRole('button', { name: 'Agregar carga' }).click()
  await page.locator('div.filters input').first().fill('Carga completa')
  await page.locator('div.filters input').nth(1).fill('16.012.345-1')
  await page.getByRole('button', { name: 'Agregar carga' }).click()

  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/socio/incorporacion') && r.status() === 422),
    page.getByTestId('inc-enviar').click(),
  ])
  await page.getByTestId('carga-error-0').waitFor()
  const nombreVal = await page.getByTestId('inc-nombre').inputValue()
  if (!nombreVal.includes(label)) throw new Error('nombre_no_conservado')

  await page.getByTestId('carga-row-0').getByRole('button', { name: 'Quitar' }).click()
  await page.locator('div.filters input').first().fill('Ana completa')
  await page.locator('div.filters input').nth(1).fill('18.765.432-7')
  await page.getByRole('button', { name: 'Agregar carga' }).click()

  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/socio/incorporacion') && r.ok()),
    page.getByTestId('inc-enviar').click(),
  ])

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const estado = await (await page.request.get(`${apiBase}/api/socio/incorporacion`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })).json()
  const folio = estado.solicitud?.id ?? estado.data?.solicitud?.id
  if (!folio) throw new Error('sin_folio')

  await login(page, meta.directorio_email, meta.directorio_password, 'directorio')
  await page.goto(`${webBase}/directorio/incorporaciones/${folio}`)
  await page.getByTestId('incorporacion-rechazar').click()
  await page.getByTestId('incorporacion-causal').fill(meta.causal_rechazo)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/rechazar') && r.ok()),
    page.getByTestId('incorporacion-confirmar-rechazo').click(),
  ])

  await login(page, postulanteEmail, meta.postulante_password, 'socio')
  await page.goto(`${webBase}/socio/incorporacion`)
  await page.getByTestId('inc-resolucion-causal').waitFor()
  const causalUi = await page.getByTestId('inc-resolucion-causal').innerText()
  if (!causalUi.includes(meta.causal_rechazo)) throw new Error('causal_no_visible')

  const tokenSoc = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const comp = await (
    await page.request.get(`${apiBase}/api/socio/comprobantes/incorporacion/${folio}`, {
      headers: { Authorization: `Bearer ${tokenSoc}`, Accept: 'application/json' },
    })
  ).json()
  if (comp.data?.estado !== 'rechazada' || !String(comp.data?.causal).includes('Documentación incompleta')) {
    throw new Error('comprobante_rechazo_invalido')
  }

  return folio
}

const browser = await chromium.launch()
try {
  const mobile = await browser.newPage({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
  })
  const folioMovil = await flujoPostulante(mobile, meta.postulante_movil_email, '12.345.678-5', 'Móvil')
  await mobile.close()

  const desktop = await browser.newPage({ viewport: { width: 1280, height: 800 } })
  const folioEsc = await flujoPostulante(desktop, meta.postulante_escritorio_email, '15.678.901-1', 'Escritorio')
  await desktop.close()

  console.log(`E2E_M02_SOC11_INCORPORACION_RECHAZO_OK folio_movil=${folioMovil} folio_escritorio=${folioEsc} INC-09 SOC-11`)
} finally {
  await browser.close()
}