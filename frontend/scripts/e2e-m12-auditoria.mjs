import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn } from 'node:child_process'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m12_auditoria_meta.json'), 'utf8'))

async function prepare() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m12_auditoria.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (c) => (c === 0 ? resolveP() : reject(new Error('prepare'))))
  })
}

async function login(page, email, password, redirect = '/directorio/auditoria') {
  await page.goto(`http://127.0.0.1:5173/login?perfil=directorio&redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
}

async function token(page) {
  return page.evaluate(() => localStorage.getItem('bienestar_token'))
}

const browser = await chromium.launch({ headless: true })

try {
  if (!process.env.M11_E2E_SKIP_PREPARE) await prepare()

  const admin = await browser.newPage()
  await login(admin, meta.admin_email, meta.admin_password, '/directorio/usuarios')
  await admin.goto('http://127.0.0.1:5173/directorio/usuarios', { waitUntil: 'networkidle' })
  const fila = admin.getByTestId(`cupo-fila-${meta.cupo_mutacion}`)
  await fila.getByTestId('accion-reservar').click()
  const modal = admin.getByTestId('modal-asignar')
  await modal.waitFor()
  await modal.getByRole('searchbox').fill(meta.candidato_email)
  await Promise.all([
    admin.waitForResponse((r) => r.url().includes('/api/directorio/seguridad/usuarios') && r.ok()),
    modal.getByRole('button', { name: 'Buscar' }).click(),
  ])
  await modal.locator('select').selectOption({ label: `Candidato M12 Cupo (${meta.candidato_email})` })
  await modal.locator('textarea').fill('Asignación M12 E2E')
  await Promise.all([
    admin.waitForResponse(
      (r) => r.url().includes(`/cupos/${meta.cupo_mutacion}`) && r.request().method() === 'POST' && r.ok(),
    ),
    modal.getByRole('button', { name: 'Confirmar' }).click(),
  ])
  await admin.close()

  const sinPage = await browser.newPage()
  await login(sinPage, meta.sin_permiso_email, meta.sin_permiso_password)
  const tSin = await token(sinPage)
  const forbidden = await sinPage.request.get('http://127.0.0.1:5173/api/directorio/auditoria/eventos', {
    headers: { Authorization: `Bearer ${tSin}` },
  })
  if (forbidden.status() !== 403) throw new Error(`Sin permiso esperaba 403, obtuvo ${forbidden.status()}`)
  await sinPage.close()

  const auditor = await browser.newPage()
  await login(auditor, meta.auditor_email, meta.auditor_password)
  const tAud = await token(auditor)
  const fueraList = await auditor.request.get(
    `http://127.0.0.1:5173/api/directorio/auditoria/eventos?accion=MOVIMIENTO_FUERA_ALCANCE`,
    { headers: { Authorization: `Bearer ${tAud}` } },
  )
  const ids = (await fueraList.json()).data?.map((e) => e.event_id) ?? []
  if (ids.includes(meta.evento_fuera_alcance_id)) throw new Error('Evento fuera de alcance no debe listarse')
  const fueraDet = await auditor.request.get(
    `http://127.0.0.1:5173/api/directorio/auditoria/eventos/${meta.evento_fuera_alcance_id}`,
    { headers: { Authorization: `Bearer ${tAud}` } },
  )
  if (fueraDet.status() !== 404) throw new Error('Detalle fuera de alcance debe ser 404')

  await auditor.goto('http://127.0.0.1:5173/directorio/auditoria', { waitUntil: 'networkidle' })
  await auditor.getByTestId('filtro-auditoria-accion').fill(meta.accion_mutacion)
  await Promise.all([
    auditor.waitForResponse((r) => r.url().includes('/auditoria/eventos') && r.ok()),
    auditor.getByTestId('auditoria-buscar').click(),
  ])
  const filaEv = auditor.getByTestId('auditoria-listado').locator('tr').filter({ hasText: meta.accion_mutacion }).first()
  await filaEv.waitFor({ timeout: 15_000 })
  await filaEv.getByTestId('auditoria-abrir').click()
  await auditor.getByTestId('auditoria-detalle').waitFor()
  await auditor.close()

  console.log('E2E_M12_AUDITORIA_OK')
} finally {
  await browser.close()
}