import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m14_configuracion_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? webBase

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
}

await prepareDb()
const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  await loginApi(page, meta.directorio_email, meta.directorio_password)

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  if (!token) throw new Error('Sin token')

  await page.goto(`${webBase}/directorio/configuracion`, { waitUntil: 'domcontentloaded' })

  const base = await page.request.post(`${apiBase}/api/directorio/configuracion/reglas`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { codigo: 'GRADO_15', clase: 'BASE', esquema_codigo: 'BASE_GRADO' },
  })
  if (!base.ok() && base.status() !== 409) throw new Error(`Crear base falló ${base.status()}`)

  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { codigo: 'NAVIDAD', clase: 'BENEFICIO', esquema_codigo: 'BENEFICIO_LOTE' },
  })

  const listado = await page.request.get(`${apiBase}/api/directorio/configuracion/reglas`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  const reglas = (await listado.json()).data
  const baseRegla = reglas.find((r) => r.codigo === 'GRADO_15')
  const navRegla = reglas.find((r) => r.codigo === 'NAVIDAD')
  if (!baseRegla || !navRegla) throw new Error('Faltan reglas demo')

  const vBase = await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${baseRegla.regla_id}/versiones`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  const vb = (await vBase.json()).data
  await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${baseRegla.regla_id}/versiones/${vb.version_id}/publicar`, {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: 'application/json',
      'Idempotency-Key': 'e2e-base-pub',
      'Content-Type': 'application/json',
    },
    data: {
      revision_esperada: 1,
      revision_agenda_esperada: 0,
      fecha_desde: '2026-01-01',
      fuente_ref: 'DEMO-CFG-12',
      motivo: 'E2E base',
      evidencia_id: 100,
    },
  })

  const vNav = await page.request.post(`${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/versiones`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  })
  const navVer = (await vNav.json()).data

  const sim = await page.request.post(
    `${apiBase}/api/directorio/configuracion/reglas/${navRegla.regla_id}/versiones/${navVer.version_id}/simular`,
    {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
      data: { fecha_evaluacion: '2026-06-15' },
    },
  )
  const total = (await sim.json()).data?.calculo?.importe_redondeado_clp
  if (total !== 50126) throw new Error(`Total simulación inesperado: ${total}`)

  console.log('E2E_M14_CONFIGURACION_OK')
  await page.close()
} finally {
  await browser.close()
}