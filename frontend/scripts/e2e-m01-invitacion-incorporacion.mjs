import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn, spawnSync } from 'node:child_process'
import { chromium } from './e2e-playwright-evidencias.mjs'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8022'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5175'

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m01_invitacion.php'], {
      cwd: join(root, 'backend'),
      stdio: 'inherit',
    })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

function fetchToken(sqlite, email) {
  const r = spawnSync('php', ['scripts/m01_fetch_sim_token.php', sqlite, email, 'ACTIVACION'], {
    cwd: join(root, 'backend'),
    encoding: 'utf8',
  })
  if (r.status !== 0) throw new Error('token_fetch_fail')
  return r.stdout.trim()
}

const skipPrepare = process.env.M01_E2E_SKIP_PREPARE === '1'
const skipAltaUi = process.env.M01_E2E_SKIP_ALTA === '1'

if (!skipPrepare) await prepare()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m01_invitacion_meta.json'), 'utf8'))

let userId = null
if (!skipAltaUi) {
  const loginRes = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({
      email: meta.directorio_email,
      password: meta.directorio_password,
      sesion_web: false,
      emitir_bearer: true,
    }),
  })
  const dirToken = (await loginRes.json()).token
  const alta = await fetch(`${apiBase}/api/directorio/seguridad/cuentas`, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: `Bearer ${dirToken}`,
    },
    body: JSON.stringify({
      email: meta.invitado_email,
      nombre: meta.invitado_nombre,
      referencia_verificacion: 'PV-08-SYNTH',
    }),
  })
  userId = (await alta.json()).id
  if (!userId) throw new Error('alta_fallida')
}

const browser = await chromium.launch()
const page = await browser.newPage()
try {
  if (!skipAltaUi) {
    const token = fetchToken(meta.sqlite, meta.invitado_email)
    await page.goto(`${webBase}/activar#t=${encodeURIComponent(token)}`)
    await page.getByTestId('m01-act-pass').fill(meta.clave_activacion)
    await page.getByTestId('m01-act-confirm').fill(meta.clave_activacion)
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/api/auth/activaciones/confirmar') && r.status() === 204),
      page.getByTestId('m01-act-submit').click(),
    ])
    await page.waitForURL(/\/login/, { timeout: 20_000 })
  }

  const socioLogin = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({
      email: meta.invitado_email,
      password: meta.clave_activacion,
      sesion_web: false,
      emitir_bearer: true,
    }),
  })
  const socioBody = await socioLogin.json()
  if (!socioLogin.ok) throw new Error(`login_socio=${socioLogin.status}`)
  const meBefore = { id: socioBody.user.id }
  const cartolaRes = await fetch(`${apiBase}/api/socio/cartola/resumen`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${socioBody.token}` },
  })
  if (cartolaRes.status !== 403) throw new Error('postulante_sin_cartola')

  const inc = await fetch(`${apiBase}/api/socio/incorporacion`, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: `Bearer ${socioBody.token}`,
      'Idempotency-Key': 'm01-e2e-inc',
    },
    body: JSON.stringify({
      nombre: 'Invitado E2E Completo',
      run: '12.345.678-5',
      grado: 'Administrativo',
      calidad_contractual: 'planta',
      acepta_descuento_4: true,
      cargas: [],
    }),
  })
  const incBody = await inc.json()
  if (!inc.ok) throw new Error(`incorporacion=${inc.status}`)
  let folioFinal = incBody.data?.id ?? incBody.id
  if (!folioFinal) {
    const est = await fetch(`${apiBase}/api/socio/incorporacion`, {
      headers: { Accept: 'application/json', Authorization: `Bearer ${socioBody.token}` },
    }).then((r) => r.json())
    folioFinal = est.solicitud?.id ?? est.data?.solicitud?.id
  }
  if (!folioFinal) throw new Error('sin_folio')

  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.getByLabel('Correo').fill(meta.directorio_email)
  await page.getByLabel('Contraseña').fill(meta.directorio_password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.goto(`${webBase}/directorio/incorporaciones/${folioFinal}`)
  await page.getByTestId('inc-fecha-efectiva-afiliacion').fill(meta.fecha_efectiva)
  await page.getByTestId('incorporacion-aprobar').click()
  await page.waitForSelector('.callout--ok', { timeout: 20_000 })

  const mismoId = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: meta.invitado_email, password: meta.clave_activacion, emitir_bearer: true }),
  }).then((r) => r.json())
  if (mismoId.user.id !== meBefore.id) throw new Error('users_id_distinto')

  console.log(`E2E_M01_INVITACION_OK user_id=${meBefore.id} folio=${folioFinal}`)
} finally {
  await browser.close()
}