import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

spawnSync('php', ['scripts/prepare_e2e_m05_beneficios.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: 'elena.vargas@ejemplo.cl', password: 'socio123' },
  })
  if (!login.ok()) throw new Error('Login socio falló')
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=socio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)

  await page.goto(`${webBase}/socio/beneficios`)
  await page.waitForSelector('table.data tbody tr', { timeout: 15_000 })

  const filas = page.locator('table.data tbody tr')
  const n = await filas.count()
  if (n < 1) throw new Error('Catálogo vacío')

  let vioCerrado = false
  let vioVigentePostulable = false
  for (let i = 0; i < n; i++) {
    const row = filas.nth(i)
    const texto = (await row.innerText()).toLowerCase()
    const solicitar = row.getByRole('button', { name: 'Solicitar' })
    const cerrado = row.getByText('Postulación cerrada')
    if ((await cerrado.count()) > 0) {
      vioCerrado = true
      if ((await solicitar.count()) > 0) throw new Error('Fila cerrada no debe tener Solicitar')
    }
    if ((await solicitar.count()) > 0 && !texto.includes('cerrad')) {
      vioVigentePostulable = true
    }
  }

  if (!vioVigentePostulable) throw new Error('No hay beneficio vigente postulable')
  console.log(`E2E_M05_BEN01_CATALOGO_PORTAL_OK cerrado=${vioCerrado}`)
} finally {
  await browser.close()
}