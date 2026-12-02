import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync, writeFileSync, mkdtempSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m05_subsanacion_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m05_subsanacion.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

async function login(page, email, password, redirect) {
  await page.goto(`${webBase}/login?redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const ruta = `/socio/beneficios/${meta.solicitud_id}/subsanar`
  await login(page, meta.socio_email, meta.socio_password, ruta)
  await page.waitForURL(new RegExp(`/socio/beneficios/${meta.solicitud_id}/subsanar`), { timeout: 25_000 })
  await page.getByText(meta.observacion, { exact: false }).waitFor({ timeout: 10_000 })

  const tmp = mkdtempSync(join(tmpdir(), 'm05-sub-'))
  const pdfPath = join(tmp, 'cert-v2.pdf')
  writeFileSync(pdfPath, '%PDF-1.4\n%%EOF\n')

  const fileInput = page.locator('input[type="file"]')
  await fileInput.setInputFiles(pdfPath)
  await page.getByRole('checkbox').check()

  const token = await page.evaluate(() => localStorage.getItem('bienestar_token'))
  const reenvioPromise = page.waitForResponse(
    (r) => r.url().includes(`/api/socio/beneficios/solicitudes/${meta.solicitud_id}/reenviar`) && r.ok(),
  )
  await page.getByRole('button', { name: 'Reenviar solicitud' }).click()
  const reenvioRes = await reenvioPromise
  const reenvio = (await reenvioRes.json()).data
  if (reenvio.estado !== 'PENDIENTE') throw new Error(`estado=${reenvio.estado}`)
  if (reenvio.revision_expediente !== meta.revision_expediente + 1) {
    throw new Error(`revision_expediente=${reenvio.revision_expediente}`)
  }
  if (Number(reenvio.regla_version_id) !== meta.regla_version_id) {
    throw new Error(`regla_version_id=${reenvio.regla_version_id}`)
  }
  if (reenvio.importe_calculado_clp !== meta.importe_esperado_clp) {
    throw new Error(`importe=${reenvio.importe_calculado_clp}`)
  }
  if (reenvio.folio !== meta.folio) throw new Error(`folio_cambio=${reenvio.folio}`)

  const lista = await (
    await page.request.get(`${apiBase}/api/socio/beneficios/solicitudes`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    })
  ).json()
  const fila = lista.data.find((s) => s.id === meta.solicitud_id)
  if (!fila || fila.estado !== 'PENDIENTE') throw new Error('listado_estado')

  console.log(
    `E2E_M05_SUBSANACION_OK folio=${meta.folio} revision_expediente=${reenvio.revision_expediente} importe=${reenvio.importe_calculado_clp}`,
  )
} finally {
  await browser.close()
}