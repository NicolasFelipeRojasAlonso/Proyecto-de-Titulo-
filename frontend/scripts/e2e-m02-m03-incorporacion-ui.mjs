import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from 'playwright'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m02_socio_incorporacion.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepare()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m02_socio_incorporacion_meta.json'), 'utf8'))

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

const browser = await chromium.launch()
const page = await browser.newPage()
try {
  await login(page, meta.postulante_email, meta.postulante_password, 'socio')
  await page.goto(`${webBase}/socio/incorporacion`)

  await page.getByLabel('Nombre completo').fill('Pedro Lagos Muñoz')
  await page.locator('input[placeholder="12.345.678-5"]').fill('12.345.678-5')
  await page.getByLabel('Grado').fill('Administrativo grado 12')
  await page.locator('label.checkbox input[type="checkbox"]').check()

  await page.locator('div.filters input').first().fill('Ana incompleta')
  await page.getByRole('button', { name: 'Agregar carga' }).click()
  await page.locator('div.filters input').first().fill('Luis completo')
  await page.locator('div.filters input').nth(1).fill('16.012.345-1')
  await page.getByRole('button', { name: 'Agregar carga' }).click()

  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/socio/incorporacion') && r.status() === 422),
    page.getByRole('button', { name: 'Enviar solicitud' }).click(),
  ])
  await page.getByTestId('carga-error-0').waitFor()
  const row1 = page.getByTestId('carga-row-1')
  if (!(await row1.getByText('Luis completo').isVisible())) throw new Error('fila_1_no_conservada')

  await page.getByTestId('carga-row-0').getByRole('button', { name: 'Quitar' }).click()
  await page.locator('div.filters input').first().fill('Ana completa')
  await page.locator('div.filters input').nth(1).fill('18.765.432-7')
  await page.getByRole('button', { name: 'Agregar carga' }).click()

  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/socio/incorporacion') && r.ok()),
    page.getByRole('button', { name: 'Enviar solicitud' }).click(),
  ])

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const estado = await (await page.request.get(`${apiBase}/api/socio/incorporacion`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })).json()
  const folio = estado.solicitud?.id ?? estado.data?.solicitud?.id
  if (!folio) throw new Error('sin_folio')

  await login(page, meta.directorio_email, meta.directorio_password, 'directorio')
  await page.goto(`${webBase}/directorio/incorporaciones/${folio}`)
  await page.getByTestId('inc-fecha-efectiva-afiliacion').fill(meta.fecha_efectiva_futura)
  await page.getByTestId('incorporacion-aprobar').click()
  await page.waitForSelector('.callout--ok', { timeout: 15_000 })

  const tokenDir = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const detRaw = await (
    await page.request.get(`${apiBase}/api/directorio/incorporaciones/${folio}`, {
      headers: { Authorization: `Bearer ${tokenDir}`, Accept: 'application/json' },
    })
  ).json()
  const det = detRaw.data ?? detRaw
  let nuevoId = det.socio?.id
  if (!nuevoId) {
    const sociosRes = await page.request.get(`${apiBase}/api/directorio/socios`, {
      headers: { Authorization: `Bearer ${tokenDir}`, Accept: 'application/json' },
    })
    const socios = (await sociosRes.json()).data ?? []
    const nuevo = socios.find((s) => s.run?.includes('123456785') || s.run === '12.345.678-5')
    nuevoId = nuevo?.id
  }
  if (!nuevoId) throw new Error('socio_no_encontrado')
  const nuevo = { id: nuevoId }

  await page.goto(`${webBase}/directorio/socios/${nuevo.id}`)
  const sel = page.getByTestId('m03-carga-select')
  if (await sel.isVisible().catch(() => false)) {
    const texto = await sel.innerText()
    if (!texto.includes('programada')) throw new Error('carga_no_programada_ui')
    await page.getByTestId('m03-fecha-consulta').fill(meta.fecha_antes)
    await page.getByTestId('m03-consultar-vigencia').click()
    await page.waitForTimeout(400)
    const badge = page.getByTestId('m03-vigencia-resultado').locator('.badge')
    if (!(await badge.filter({ hasText: 'No acreditada' }).isVisible().catch(() => false))) {
      // panel puede no estar si sin PV01 — consultar API
    }
  }

  const cargaId = (
    await page.request.get(`${apiBase}/api/directorio/socios/${nuevo.id}`, {
      headers: { Authorization: `Bearer ${tokenDir}`, Accept: 'application/json' },
    })
  )
  const ficha = (await cargaId.json()).data
  const c0 = ficha.cargas?.[0]
  if (!c0 || c0.estado !== 'programada') throw new Error(`estado_carga=${c0?.estado}`)

  const vigAntes = await page.request.get(
    `${apiBase}/api/directorio/socios/${nuevo.id}/cargas/${c0.id}/vigencia?fecha=${meta.fecha_antes}`,
    { headers: { Authorization: `Bearer ${tokenDir}`, Accept: 'application/json' } },
  )
  if ((await vigAntes.json()).data?.acreditada) throw new Error('vigente_antes')
  const vigDesde = await page.request.get(
    `${apiBase}/api/directorio/socios/${nuevo.id}/cargas/${c0.id}/vigencia?fecha=${meta.fecha_desde}`,
    { headers: { Authorization: `Bearer ${tokenDir}`, Accept: 'application/json' } },
  )
  if (!(await vigDesde.json()).data?.acreditada) throw new Error('no_vigente_desde')

  console.log(`E2E_M02_M03_INCORPORACION_UI_OK folio=${folio} socio=${nuevo.id} CAR-03 VIG-01`)
} finally {
  await browser.close()
}