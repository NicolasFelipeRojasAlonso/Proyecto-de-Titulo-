import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

if (!process.env.M05_E2E_SKIP_PREPARE) {
  spawnSync('php', ['scripts/prepare_e2e_m05_ben01_catalogo.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
}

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
    const texto = await row.innerText()
    const solicitar = row.getByRole('button', { name: 'Solicitar' })
    const cerrado = row.getByText('Postulación cerrada')
    if (/navidad/i.test(texto)) {
      if ((await cerrado.count()) < 1) throw new Error('Navidad debe mostrarse cerrada sin Solicitar')
      if ((await solicitar.count()) > 0) throw new Error('Navidad cerrada no debe tener Solicitar')
      vioCerrado = true
    }
    if (/nacimiento/i.test(texto)) {
      if ((await solicitar.count()) < 1) throw new Error('Nacimiento vigente debe permitir Solicitar')
      vioVigentePostulable = true
    }
  }

  if (!vioCerrado) throw new Error('Fila Navidad cerrada no encontrada')
  if (!vioVigentePostulable) throw new Error('Nacimiento vigente postulable no encontrado')
  console.log('E2E_M05_BEN01_CATALOGO_PORTAL_OK navidad=cerrada_sin_postular nacimiento=postulable')
} finally {
  await browser.close()
}