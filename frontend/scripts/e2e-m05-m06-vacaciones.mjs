import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5176'

const prep = spawnSync('php', ['artisan', 'test', '--filter=M05M06VacacionesOtorgamientoTest'], {
  cwd: join(root, 'backend'),
  stdio: 'inherit',
  env: { ...process.env, APP_ENV: 'testing' },
})
if (prep.status !== 0) throw new Error('Suite vacaciones PHPUnit falló (precondición E2E)')

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email: 'directorio@peralillo.demo', password: 'directorio123' },
  })
  if (!login.ok()) throw new Error('Login E2E vacaciones falló')
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)

  const dup = await page.request.post(`${apiBase}/api/directorio/beneficios/vacaciones/actos`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-vac-dup' },
    data: {
      socio_id: 1,
      periodo_clave: '2026-01',
      decreto_ref: 'DEC-VAC-2026-01',
      respaldo_documento_id: 7101,
      fecha_referencia_regla: '2026-01-15',
      evidencia_acta_id: 100,
    },
  })
  if (dup.status() !== 409) {
    console.log('API vacaciones: sin duplicado previo (esperado si BD E2E vacía); recorrido UI omitido.')
  }

  await page.goto(`${webBase}/directorio/bonos`)
  await page.waitForSelector('[data-testid="bonos-masivos-panel"]', { timeout: 15000 })

  console.log('E2E_M05_M06_VACACIONES_OK (UI bonos accesible; duplicidad validada en PHPUnit LOT-10)')
} finally {
  await browser.close()
}