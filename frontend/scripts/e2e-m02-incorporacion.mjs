import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m02_incorporacion_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:8001'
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
  const token = await login(page, meta.directorio_email, meta.directorio_password, 'directorio')

  const antesSocio = await page.request.get(`${apiBase}/api/directorio/socios`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  const sociosAntes = (await antesSocio.json()).data?.length ?? 0

  await page.goto(`${webBase}/directorio/incorporaciones/${meta.folio}`)
  await page.getByTestId('incorporacion-aprobar').click()
  await page.waitForSelector('.callout--ok', { timeout: 15_000 })

  const token2 = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const detRaw = await (
    await page.request.get(`${apiBase}/api/directorio/incorporaciones/${meta.folio}`, {
      headers: { Authorization: `Bearer ${token2}`, Accept: 'application/json' },
    })
  ).json()
  const det = detRaw.data ?? detRaw
  if (det.estado !== 'aprobada' || !det.socio) throw new Error('Incorporación no aprobada')

  const sociosDespuesRes = await page.request.get(`${apiBase}/api/directorio/socios`, {
    headers: { Authorization: `Bearer ${token2}`, Accept: 'application/json' },
  })
  const sociosDespuesJson = await sociosDespuesRes.json()
  const listaSocios = sociosDespuesJson.data ?? []
  const n = listaSocios.length
  if (n !== sociosAntes + 1) throw new Error(`Socio no creado: antes=${sociosAntes} después=${n}`)
  const nuevo = listaSocios.find((s) => s.nombre?.includes('Pedro')) ?? listaSocios[listaSocios.length - 1]
  if (!nuevo?.id) throw new Error('Socio nuevo sin id')

  const ficha = await page.request.get(`${apiBase}/api/directorio/socios/${nuevo.id}`, {
    headers: { Authorization: `Bearer ${token2}`, Accept: 'application/json' },
  })
  const fichaJson = await ficha.json()
  const cargasCount = fichaJson.data?.cargas_count ?? fichaJson.cargas_count ?? 0
  if (cargasCount !== meta.cargas_esperadas) throw new Error(`Cargas=${cargasCount}`)

  console.log(`E2E_M02_INCORPORACION_OK folio=${meta.folio} socio=${nuevo.id} cargas=${cargasCount}`)
  await page.close()
} finally {
  await browser.close()
}