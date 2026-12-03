import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m14_configuracion_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  if (process.env.M14_E2E_SKIP_PREPARE) return
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m14_configuracion.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

async function loginApi(page, email, password) {
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email, password },
  })
  if (!login.ok()) throw new Error(`Login falló (${login.status()})`)
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  return token
}

await prepareDb()
const launchOpts = { headless: true }
if (process.env.PLAYWRIGHT_EXECUTABLE_PATH) {
  launchOpts.executablePath = process.env.PLAYWRIGHT_EXECUTABLE_PATH
}
const browser = await chromium.launch(launchOpts)
try {
  const page = await browser.newPage()
  const token = await loginApi(page, meta.directorio_email, meta.directorio_password)

  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas`, {
    headers,
    data: { codigo: 'GRADO_15', clase: 'BASE', esquema_codigo: 'BASE_GRADO' },
  })
  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas`, {
    headers,
    data: { codigo: 'NAVIDAD', clase: 'BENEFICIO', esquema_codigo: 'BENEFICIO_LOTE' },
  })

  const listado = await page.request.get(`${apiBase}/api/directorio/configuracion/reglas`, { headers })
  const reglas = (await listado.json()).data
  const baseRegla = reglas.find((r) => r.codigo === 'GRADO_15')
  const navRegla = reglas.find((r) => r.codigo === 'NAVIDAD')

  const vb = (await (await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${baseRegla.regla_id}/versiones`, { headers })).json()).data
  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${baseRegla.regla_id}/versiones/${vb.version_id}/publicar`, {
    headers: { ...headers, 'Idempotency-Key': 'e2e-base-pub' },
    data: {
      revision_esperada: 1,
      revision_agenda_esperada: 0,
      fecha_desde: '2026-01-01',
      fuente_ref: 'DEMO-CFG-12',
      motivo: 'E2E base',
      evidencia_id: 100,
    },
  })

  const vn = (await (await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/versiones`, { headers })).json()).data
  const sim = await page.request.post(
    `${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/versiones/${vn.version_id}/simular`,
    { headers, data: { fecha_evaluacion: '2026-06-15' } },
  )
  const total = (await sim.json()).data?.calculo?.importe_redondeado_clp
  if (total !== 50126) throw new Error(`Simulación: ${total}`)

  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/versiones/${vn.version_id}/publicar`, {
    headers: { ...headers, 'Idempotency-Key': 'e2e-nav-pub' },
    data: {
      revision_esperada: 1,
      revision_agenda_esperada: 0,
      fecha_desde: '2026-06-01',
      fuente_ref: 'DEMO-CFG-12',
      motivo: 'E2E nav',
      evidencia_id: 100,
    },
  })

  const det = await page.request.get(`${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}`, { headers })
  const revisionAgenda = (await det.json()).data.revision_agenda

  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/cierres`, {
    headers: { ...headers, 'Idempotency-Key': 'e2e-nav-cierre' },
    data: {
      revision_agenda_esperada: revisionAgenda,
      fecha_desde: '2028-01-01',
      causal: 'E2E cierre',
      evidencia_id: 100,
    },
  })

  const agenda = await page.request.get(`${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/programaciones`, { headers })
  const hitos = (await agenda.json()).data
  if (!hitos.some((h) => h.tipo === 'CERRAR' && h.fecha_desde === '2028-01-01')) {
    throw new Error('Agenda sin cierre programado')
  }

  const inactiva = await page.request.get(
    `${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}?fecha_referencia=2028-01-01`,
    { headers },
  )
  if ((await inactiva.json()).data.estado_efectivo !== 'INACTIVA') {
    throw new Error('Estado tras cierre inesperado')
  }

  await page.goto(`${webBase}/directorio/configuracion`, { waitUntil: 'domcontentloaded' })
  await page.getByTestId('config-programar-cierre').waitFor()

  console.log('E2E_M14_CONFIGURACION_OK')
  await page.close()
} finally {
  await browser.close()
}