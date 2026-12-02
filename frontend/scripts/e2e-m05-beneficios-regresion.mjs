import { spawn } from 'node:child_process'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')

function run(script) {
  return new Promise((resolveP, reject) => {
    const p = spawn('node', [script], {
      cwd: resolve(__dirname, '.'),
      env: { ...process.env, M05_E2E_SKIP_PREPARE: '1' },
      stdio: 'inherit',
    })
    p.on('exit', (c) => (c === 0 ? resolveP() : reject(new Error(script + ' exit ' + c))))
  })
}

if (!process.env.M05_E2E_SKIP_PREPARE) {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m05_beneficios.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (c) => (c === 0 ? resolveP() : reject(new Error('prepare'))))
  })
}

await run('e2e-m05-beneficios-nacimiento.mjs')
await run('e2e-m05-escolaridad.mjs')
await run('e2e-m05-fallecimiento.mjs')
console.log('E2E_M05_REGRESION_OK')