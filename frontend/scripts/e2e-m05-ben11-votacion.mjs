import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync, writeFileSync, mkdtempSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m05_ben11_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m05_ben11.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

function pdfBuffer() {
  return Buffer.from('%PDF-1.4\n%%EOF\n')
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

  const loginDir0 = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const dirToken0 = (await loginDir0.json()).token
  const exp0 = await (
    await page.request.get(`${apiBase}/api/directorio/beneficios/solicitudes/${meta.solicitud_id}`, {
      headers: { Authorization: `Bearer ${dirToken0}`, Accept: 'application/json' },
    })
  ).json()
  const hist = exp0.data?.votacion?.historial_por_revision ?? []
  const rev1 = hist.find((h) => h.revision_expediente === 1)
  if (!rev1 || rev1.votos.length !== meta.votos_revision_1) throw new Error('votos_revision_1_perdidos')

  const loginSocio = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.socio_email, password: meta.socio_password },
  })
  const socioToken = (await loginSocio.json()).token
  const sh = { Authorization: `Bearer ${socioToken}`, Accept: 'application/json' }

  const docSub = (
    await (
      await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${meta.solicitud_id}/subsanacion/documentos`, {
        headers: sh,
        multipart: {
          proposito: 'certificado_alumno_regular',
          archivo: { name: 'cert-v2.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
        },
      })
    ).json()
  ).data

  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${meta.solicitud_id}/reenviar`, {
    headers: { ...sh, 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-ben11-re' },
    data: {
      revision_expediente_esperada: 1,
      evidencia_declaracion_id: meta.evidencia_subsanacion_id,
      declaracion_subsanacion: true,
      documento_ids: [docSub.documento_id],
    },
  })

  const loginDir = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const dirToken = (await loginDir.json()).token
  const dh = { Authorization: `Bearer ${dirToken}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  const ruta = `/directorio/beneficios/${meta.solicitud_id}`
  await login(page, meta.directorio_email, meta.directorio_password, ruta)
  await page.waitForURL(new RegExp(`/directorio/beneficios/${meta.solicitud_id}`), { timeout: 25_000 })
  await page.getByTestId('btn-tomar').click()
  await page.getByTestId('votacion-colegiada').waitFor()

  const aprFail = await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${meta.solicitud_id}/resolver`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-apr-sin-quorum' },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: 2,
      causal: 'Acta sin quorum',
      mensaje_socio: 'No debe aprobar',
      evidencia_id: meta.evidencia_acta_id,
    },
  })
  if (aprFail.status() !== 409) throw new Error(`apr_sin_quorum_status=${aprFail.status()}`)

  await page.getByTestId('btn-votar-favor').click()
  await page.waitForTimeout(300)

  const login2 = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.comite2_email, password: meta.comite2_password },
  })
  const comite2Token = (await login2.json()).token
  await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${meta.solicitud_id}/votar`, {
    headers: {
      Authorization: `Bearer ${comite2Token}`,
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'Idempotency-Key': 'e2e-r2-b',
    },
    data: {
      revision_expediente_esperada: 2,
      posicion: 'favor',
      evidencia_acta_id: meta.evidencia_acta_id,
    },
  })

  await page.reload()
  await page.getByTestId('btn-aprobar').click()
  await page.waitForSelector('.success', { timeout: 15_000 })

  const entregas = await page.request.get(`${apiBase}/api/directorio/beneficios/solicitudes/${meta.solicitud_id}`, { headers: dh })
  const ent = (await entregas.json()).data?.entrega_m09
  if (!ent?.entrega_id) throw new Error('sin_entrega_m09')

  console.log(
    `E2E_M05_BEN11_OK folio=${meta.folio} revision=2 votos_r1=${meta.votos_revision_1} entrega=${ent.entrega_id}`,
  )
} finally {
  await browser.close()
}