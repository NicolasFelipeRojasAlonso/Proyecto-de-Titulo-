import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m03_vigencia.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
      env: { ...process.env, M03_PV01_VIGENCIA_SYNTH: '1' },
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m03_vigencia_meta.json'), 'utf8'))

async function login(page, email, password, redirect) {
  await page.goto(`${webBase}/login?perfil=directorio&redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
}

async function vigenciaEs(page, acreditada) {
  const badge = page.getByTestId('m03-vigencia-resultado')
  await badge.waitFor()
  const texto = acreditada ? 'Acreditada' : 'No acreditada'
  if (!(await badge.locator('.badge').filter({ hasText: texto }).isVisible())) {
    throw new Error(`vigencia_esperada=${texto}`)
  }
}

async function consultarEn(page, fecha) {
  await page.getByTestId('m03-fecha-consulta').fill(fecha)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/vigencia') && r.url().includes(`fecha=${fecha}`) && r.ok()),
    page.getByTestId('m03-consultar-vigencia').click(),
  ])
}

async function flujoRechazoVig07(page) {
  const ficha = `/directorio/socios/${meta.socio_id}`
  await page.getByTestId('m03-propuestas-pendientes').waitFor()
  await consultarEn(page, '2026-09-30')
  await vigenciaEs(page, true)
  const pendiente = page
    .getByTestId('m03-historial-resoluciones')
    .locator('[data-estado="PENDIENTE"]')
    .first()
  await pendiente.waitFor()
  await page.getByTestId('m03-rechazo-causal').fill(meta.causal_rechazo_vig07)
  const [rechazoResp] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/rechazar-cambio') && r.ok()),
    page.getByTestId('m03-rechazo-submit').click(),
  ])
  if (!rechazoResp.ok()) throw new Error(`rechazo_status=${rechazoResp.status()}`)
  await page
    .getByTestId('m03-historial-resoluciones')
    .locator(`[data-resolucion-id="${meta.propuesta_pendiente_id}"][data-estado="RECHAZADA"]`)
    .waitFor()
  const causalLine = await page
    .getByTestId('m03-historial-resoluciones')
    .locator(`[data-resolucion-id="${meta.propuesta_pendiente_id}"]`)
    .innerText()
  if (!causalLine.includes(meta.causal_rechazo_vig07)) throw new Error('causal_rechazo_no_visible')
  await consultarEn(page, '2026-09-30')
  await vigenciaEs(page, true)
}

async function flujoEscritorio(page) {
  const ficha = `/directorio/socios/${meta.socio_id}`
  await login(page, meta.directorio_email, meta.directorio_password, ficha)
  await page.goto(`${webBase}${ficha}`)
  await page.getByTestId('m03-cargas-panel').waitFor()

  await flujoRechazoVig07(page)

  await consultarEn(page, '2026-09-30')
  await vigenciaEs(page, true)

  await page.getByTestId('m03-baja-causal').fill('Baja efectiva UI 01-10-2026')
  await page.getByTestId('m03-baja-evidencia').fill('RES-UI-BAJA')
  await page.getByTestId('m03-form-baja').locator('input[type="date"]').first().fill('2026-10-01')
  const [bajaResp] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/baja')),
    page.getByTestId('m03-baja-submit').click(),
  ])
  if (!bajaResp.ok()) throw new Error(`baja_status=${bajaResp.status()} body=${await bajaResp.text()}`)
  await consultarEn(page, '2026-10-01')
  await vigenciaEs(page, false)
  await consultarEn(page, '2026-11-09')
  await vigenciaEs(page, false)

  await page.getByTestId('m03-reac-causal').fill('Reactivación UI 10-11-2026')
  await page.getByTestId('m03-reac-evidencia').fill('RES-UI-REAC')
  await page.getByTestId('m03-form-reac').locator('input[type="date"]').first().fill('2026-11-10')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/reactivacion') && r.ok()),
    page.getByTestId('m03-reac-submit').click(),
  ])
  await consultarEn(page, '2026-11-10')
  await vigenciaEs(page, true)
}

async function flujoMovil(page) {
  const ficha = `/directorio/socios/${meta.socio_id}`
  await login(page, meta.directorio_email, meta.directorio_password, ficha)
  await page.goto(`${webBase}${ficha}`)
  await page.getByTestId('m03-cargas-panel').waitFor()
  await page.getByTestId('m03-baja-causal').fill('corto')
  await page.getByTestId('m03-baja-evidencia').fill('x')
  const valido = await page.getByTestId('m03-form-baja').evaluate((f) => (f instanceof HTMLFormElement ? f.checkValidity() : true))
  if (valido) throw new Error('html5_no_bloqueo_causal_corta')
  const causalVal = page.getByTestId('m03-baja-causal')
  await causalVal.focus()
  const focused = await page.evaluate(() => document.activeElement?.getAttribute('data-testid'))
  if (focused !== 'm03-baja-causal') throw new Error('foco_validacion_movil')
  await consultarEn(page, '2026-11-10')
  await vigenciaEs(page, true)
}

async function perfilSoloConsulta(page) {
  const ficha = `/directorio/socios/${meta.socio_id}`
  await login(page, meta.consultor_email, meta.consultor_password, ficha)
  await page.goto(`${webBase}${ficha}`)
  await page.getByTestId('m03-cargas-panel').waitFor()
  await page.getByTestId('m03-solo-consulta').waitFor()
  if (await page.getByTestId('m03-baja-submit').isVisible().catch(() => false)) {
    throw new Error('consultor_ve_baja')
  }
  if (await page.getByTestId('m03-rechazo-submit').isVisible().catch(() => false)) {
    throw new Error('consultor_ve_rechazo')
  }
  await consultarEn(page, '2026-11-10')
  await vigenciaEs(page, true)
}

const browser = await chromium.launch()
try {
  const desktop = await browser.newPage({ viewport: { width: 1280, height: 800 } })
  await flujoEscritorio(desktop)
  await desktop.close()

  const mobile = await browser.newPage({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
  })
  await flujoMovil(mobile)
  await mobile.close()

  const consulta = await browser.newPage({ viewport: { width: 1280, height: 800 } })
  await perfilSoloConsulta(consulta)
  await consulta.close()
} finally {
  await browser.close()
}

console.log(
  `E2E_M03_VIGENCIA_UI_OK socio=${meta.socio_id} carga=${meta.carga_id} vig07=rechazo vig11=movil+escritorio`,
)