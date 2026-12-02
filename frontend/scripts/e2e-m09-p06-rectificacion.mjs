import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m09_p06_rectificacion_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function login(page, email, password, perfil) {
  await page.goto(`${webBase}/login?perfil=${perfil}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(new RegExp(`/${perfil}`), { timeout: 20_000 })
  return page.evaluate(() => localStorage.getItem('bienestar_token'))
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const dirToken = await login(page, meta.directorio_email, meta.directorio_password, 'directorio')

  const socioLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.elena_email, password: meta.elena_password },
  })
  const socioToken = (await socioLogin.json()).token

  const sinPerm = await page.request.post(
    `${apiBase}/api/directorio/finanzas/movimientos/${meta.movimiento_id}/rectificaciones`,
    {
      headers: {
        Authorization: `Bearer ${socioToken}`,
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'Idempotency-Key': 'e2e-p06-forbidden',
      },
      data: {
        solicitud_folio: meta.solicitud_folio,
        version_expediente_esperada: 1,
        version_financiera_esperada: 1,
        causal: 'ERROR_ACREDITACION',
        motivo: 'Intento sin permiso desde socio.',
        documento_id: meta.documento_id,
        fecha_efectiva: new Date().toISOString().slice(0, 10),
      },
    },
  )
  if (sinPerm.status() !== 403) throw new Error(`Socio debía recibir 403, obtuvo ${sinPerm.status()}`)

  await page.goto(`${webBase}/directorio/finanzas`)
  await page.waitForSelector('[data-testid="finanzas-movimientos-salud"]')
  const fila = page.getByTestId('finanzas-movimientos-salud').getByRole('row').filter({ hasText: '23.000' })
  await fila.getByTestId('finanzas-movimiento-link').click()
  await page.waitForSelector('[data-testid="finanzas-movimiento-detalle"]')

  await page.goto(`${webBase}/directorio/finanzas/movimientos/${meta.movimiento_id}`)
  await page.getByTestId('finanzas-rectificar-abrir').click()
  await page.getByTestId('finanzas-rectificar-motivo').fill('Rectificación E2E desde pantalla P06 Finanzas.')
  await page.getByTestId('finanzas-rectificar-causal').selectOption('ERROR_ACREDITACION')
  await Promise.all([
    page.waitForResponse(
      (r) =>
        r.url().includes(`/movimientos/${meta.movimiento_id}/rectificaciones`) &&
        r.request().method() === 'POST' &&
        r.ok(),
    ),
    page.getByTestId('finanzas-rectificar-confirmar').click(),
  ])

  await page.waitForSelector('[data-testid="finanzas-contramovimiento"]')
  if (await page.getByTestId('finanzas-rectificar-abrir').count()) {
    throw new Error('Botón Rectificar visible tras reverso')
  }

  const detDir = await (
    await page.request.get(`${apiBase}/api/directorio/finanzas/movimientos/${meta.movimiento_id}`, {
      headers: { Authorization: `Bearer ${dirToken}`, Accept: 'application/json' },
    })
  ).json()
  if (!detDir.data?.contramovimiento) throw new Error('Sin contramovimiento en API')
  const totalContramov = await page.request.get(`${apiBase}/api/directorio/finanzas/movimientos`, {
    headers: { Authorization: `Bearer ${dirToken}`, Accept: 'application/json' },
  })
  const listJson = await totalContramov.json()
  const revertidos = listJson.data?.filter((m) => m.estado_rectificacion === 'REVERTIDO') ?? []
  if (revertidos.length !== 1) throw new Error('Debe existir un único egreso revertido en listado')

  const socioPage = await browser.newPage()
  await login(socioPage, meta.elena_email, meta.elena_password, 'socio')
  const tokenSocio = await socioPage.evaluate(() => localStorage.getItem('bienestar_token'))
  const cartola = await (
    await socioPage.request.get(`${apiBase}/api/socio/cartola?anio=${meta.anio}`, {
      headers: { Authorization: `Bearer ${tokenSocio}`, Accept: 'application/json' },
    })
  ).json()

  if (cartola.utilizado !== meta.consumo_esperado) throw new Error(`utilizado=${cartola.utilizado}`)
  if (cartola.disponible !== meta.disponible_esperado) throw new Error(`disponible=${cartola.disponible}`)
  if (cartola.movimientos?.[0]?.estado_pago !== 'REVERTIDO') throw new Error('cartola sin REVERTIDO')

  await socioPage.goto(`${webBase}/socio/cartola`)
  await socioPage.waitForSelector('[data-testid="cartola-salud-section"]', { timeout: 15_000 })

  console.log(
    `E2E_M09_P06_RECTIFICACION_OK consumo=${cartola.utilizado} disponible=${cartola.disponible} contramovimiento=${detDir.data.contramovimiento.movimiento_id}`,
  )
  await socioPage.close()
  await page.close()
} finally {
  await browser.close()
}