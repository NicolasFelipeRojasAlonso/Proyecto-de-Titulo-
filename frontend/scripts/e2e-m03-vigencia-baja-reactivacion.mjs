import { readFileSync } from 'node:fs'
import { spawn } from 'node:child_process'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m03_vigencia.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m03_vigencia_meta.json'), 'utf8'))

const login = await fetch(`${apiBase}/api/auth/login`, {
  method: 'POST',
  headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  body: JSON.stringify({ email: meta.directorio_email, password: meta.directorio_password }),
})
const token = (await login.json()).token
const dh = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

const vig = async (fecha) => {
  const r = await fetch(
    `${apiBase}/api/directorio/socios/${meta.socio_id}/cargas/${meta.carga_id}/vigencia?fecha=${fecha}`,
    { headers: dh },
  )
  return (await r.json()).data
}

const before = await vig('2026-09-30')
if (!before.acreditada) throw new Error('sin_vigencia_30sep')

const baja = await fetch(`${apiBase}/api/directorio/socios/${meta.socio_id}/cargas/${meta.carga_id}/baja`, {
  method: 'POST',
  headers: { ...dh, 'Idempotency-Key': 'e2e03-baja' },
  body: JSON.stringify({
    revision_carga_esperada: 1,
    fecha_efectiva: '2026-10-01',
    causal: 'Baja efectiva E2E 01-10-2026',
    evidencia_privada: { referencia: 'RES-PRIV-BAJA' },
  }),
})
if (!baja.ok) throw new Error(`baja_status=${baja.status}`)
const bajaBody = (await baja.json()).data
const rev = bajaBody.revision_identidad

if ((await vig('2026-10-01')).acreditada) throw new Error('vigente_en_baja')
if ((await vig('2026-11-09')).acreditada) throw new Error('vigente_en_brecha')

const reac = await fetch(`${apiBase}/api/directorio/socios/${meta.socio_id}/cargas/${meta.carga_id}/reactivacion`, {
  method: 'POST',
  headers: { ...dh, 'Idempotency-Key': 'e2e03-reac' },
  body: JSON.stringify({
    revision_carga_esperada: rev,
    fecha_efectiva: '2026-11-10',
    causal: 'Reactivación E2E 10-11-2026',
    evidencia_privada: { referencia: 'RES-PRIV-REAC' },
  }),
})
if (!reac.ok) throw new Error(`reac_status=${reac.status}`)

if (!(await vig('2026-11-10')).acreditada) throw new Error('sin_vigencia_reac')

console.log(`E2E_M03_VIGENCIA_OK socio=${meta.socio_id} carga=${meta.carga_id} run=${meta.carga_run}`)