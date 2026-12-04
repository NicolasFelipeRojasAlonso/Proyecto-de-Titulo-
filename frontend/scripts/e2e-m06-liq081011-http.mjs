import { spawnSync } from 'node:child_process'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const backendRoot = join(__dirname, '../../backend')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8015'

if (process.env.M06_E2E_SKIP_PREPARE !== '1') {
  const p = spawnSync('php', ['scripts/prepare_e2e_m06_liq081011.php'], { cwd: backendRoot, stdio: 'inherit' })
  if (p.status !== 0) throw new Error('prepare E2E LIQ-08/10/11 falló')
}

const verify = spawnSync('php', ['scripts/verify_e2e_http_m06_liq081011.php', apiBase], {
  cwd: backendRoot,
  encoding: 'utf8',
})
if (verify.status !== 0) {
  console.error(verify.stderr || verify.stdout)
  throw new Error('Verificación HTTP LIQ-08/10/11 falló')
}
for (const line of (verify.stdout || '').trim().split('\n')) {
  if (line) console.log(line)
}
console.log('E2E_M06_LIQ081011_HTTP_OK')