import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m07_piloto_m11_meta.json'), 'utf8'))

if (!meta.piloto_m11) throw new Error('Meta indica piloto_m11 desactivado')

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m07_piloto_m11.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (c) => (c === 0 ? resolveP() : reject(new Error('prepare'))))
  })
}

async function login(page, email, password) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/aportes')
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
}

async function abrirHistorialDescarga(page) {
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
  await page.getByTestId('aportes-historial-mes').fill(meta.periodo)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/conciliaciones') && r.ok()),
    page.getByTestId('aportes-historial-cargar').click(),
  ])
  const panel = page.getByTestId('aportes-historial-panel')
  await panel.getByText('REGULARIZADA').first().waitFor({ timeout: 15_000 })
  const fila = panel
    .locator('tbody tr')
    .filter({ hasText: `v${meta.version_regularizada}` })
    .first()
  await fila.getByRole('button', { name: 'Abrir' }).click()
  await page.getByTestId('aportes-historial-detalle').waitFor()
}

async function verifyPilotoEnApi(page) {
  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const me = await page.request.get('http://127.0.0.1:5173/api/auth/me', {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!me.ok()) throw new Error('sesión M11 no válida')
  const permisos = (await me.json()).capacidades_m11?.permisos?.map((p) => p.codigo) ?? []
  if (!permisos.includes('aportes.periodo.consultar')) {
    throw new Error('piloto M11: lector sin aportes.periodo.consultar')
  }
  const cfg = await page.request.get(`http://127.0.0.1:5173/api/directorio/aportes/periodos/${meta.periodo}`, {
    headers: { Authorization: `Bearer ${token}` },
  })
  if (!cfg.ok()) throw new Error('periodo no consultable')
  if (!meta.piloto_m11) throw new Error('meta piloto_m11=false')
}

const browser = await chromium.launch({ headless: true })

try {
  if (!process.env.M11_E2E_SKIP_PREPARE) await prepare()

  // Lector: período e historial sí, descarga no
  const lectorPage = await browser.newPage()
  await login(lectorPage, meta.lector_email, meta.lector_password || 'lector-piloto-m07')
  await verifyPilotoEnApi(lectorPage)
  await abrirHistorialDescarga(lectorPage)
  if (await lectorPage.getByTestId('aportes-historial-descargar').count()) {
    throw new Error('Lector no debe ver botón de descarga')
  }
  const tokenLector = await lectorPage.evaluate(() => localStorage.getItem('bienestar_token'))
  const api404 = await lectorPage.request.get(
    `http://127.0.0.1:5173/api/directorio/documentos/${meta.importacion_original_id}/descarga?tipo=NOMINA_XLSX`,
    { headers: { Authorization: `Bearer ${tokenLector}` } },
  )
  if (api404.status() !== 404) throw new Error(`API descarga lector esperaba 404, obtuvo ${api404.status()}`)
  await lectorPage.close()

  // Descargador: descarga con SHA-256
  const descPage = await browser.newPage()
  await login(descPage, meta.descargador_email, meta.descargador_password)
  await abrirHistorialDescarga(descPage)
  const btn = descPage.getByTestId('aportes-historial-descargar')
  await btn.waitFor()
  const [download] = await Promise.all([descPage.waitForEvent('download'), btn.click()])
  const ruta = await download.path()
  const hash = createHash('sha256').update(readFileSync(ruta)).digest('hex')
  if (hash !== meta.sha256_original) throw new Error('Hash descarga piloto inválido')

  // Revocar permiso manteniendo sesión
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/e2e_revoke_descarga_piloto.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (c) => (c === 0 ? resolveP() : reject(new Error('revoke'))))
  })
  const tokenDesc = await descPage.evaluate(() => localStorage.getItem('bienestar_token'))
  const trasRevoca = await descPage.request.get(
    `http://127.0.0.1:5173/api/directorio/documentos/${meta.importacion_original_id}/descarga?tipo=NOMINA_XLSX`,
    { headers: { Authorization: `Bearer ${tokenDesc}` } },
  )
  if (trasRevoca.status() !== 404) throw new Error('Tras revocar, descarga debe ser 404')
  await descPage.request.get(`http://127.0.0.1:5173/api/directorio/aportes/periodos/${meta.periodo}`, {
    headers: { Authorization: `Bearer ${tokenDesc}` },
  }).then((r) => {
    if (!r.ok()) throw new Error('Tras revocar, consulta período debe seguir OK')
  })
  await descPage.close()

  console.log('E2E_M07_PILOTO_PERMISOS_OK')
} finally {
  await browser.close()
}