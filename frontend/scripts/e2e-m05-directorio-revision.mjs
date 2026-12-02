import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m05_beneficios_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m05_beneficios.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

function pdfBuffer() {
  return Buffer.from('%PDF-1.4\n%%EOF\n')
}

async function login(page, email, password, perfil) {
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email, password },
  })
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=${perfil}`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  return token
}

await prepareDb()
const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const socioToken = await login(page, meta.socio_email, meta.socio_password, 'socio')
  const dirToken = await login(page, meta.directorio_email, meta.directorio_password, 'directorio')
  const sh = { Authorization: `Bearer ${socioToken}`, Accept: 'application/json', 'Content-Type': 'application/json' }
  const dh = { Authorization: `Bearer ${dirToken}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  const cargas = (await (await page.request.get(`${apiBase}/api/socio/cargas-familiares`, { headers: sh })).json()).cargas
  if (!cargas?.length) throw new Error('Sin cargas vigentes')
  const borrador = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, { headers: sh, data: { beneficio_codigo: 'NACIMIENTO' } })).json()).data
  const patchRes = await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}`, {
    headers: sh,
    data: { version_esperada: borrador.revision, fecha_evento: '2026-06-12', carga_id: cargas[0].id },
  })
  if (!patchRes.ok()) throw new Error('Patch borrador: ' + patchRes.status() + ' ' + (await patchRes.text()).slice(0, 120))

  const docRes = await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/documentos`, {
    headers: { Authorization: `Bearer ${socioToken}`, Accept: 'application/json' },
    multipart: {
      proposito: 'certificado_nacimiento',
      archivo: { name: 'cert.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
    },
  })
  if (!docRes.ok()) throw new Error('Documento: ' + docRes.status())

  const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/previsualizar`, { headers: sh })).json()).data
  const envRes = await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/enviar`, {
    headers: { ...sh, 'Idempotency-Key': 'e2e-dir-envio' },
    data: {
      version_esperada: prev.revision,
      regla_version_esperada_id: prev.regla_version_id,
      base_version_esperada_id: prev.base_version_id,
      documento_ids: prev.documento_ids,
    },
  })
  if (!envRes.ok()) throw new Error('Enviar: ' + envRes.status() + ' ' + (await envRes.text()).slice(0, 200))
  const enviado = (await envRes.json()).data

  await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/tomar`, {
    headers: dh,
    data: { revision_expediente_esperada: enviado.revision_expediente },
  })

  const apr1 = await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/resolver`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-dir-apr' },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: enviado.revision_expediente,
      causal: 'Acta sintética PV-03 demostración',
      mensaje_socio: 'Beneficio aprobado por el Comité de Bienestar.',
      evidencia_id: 100,
    },
  })
  const aprBody = await apr1.json()
  if (aprBody.data?.importe_calculado_clp !== 80000) throw new Error('Importe no congelado')
  await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/resolver`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-dir-apr' },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: enviado.revision_expediente,
      causal: 'Acta sintética PV-03 demostración',
      mensaje_socio: 'Beneficio aprobado por el Comité de Bienestar.',
      evidencia_id: 100,
    },
  })

  await page.goto(`${webBase}/directorio/beneficios`)
  await page.waitForSelector('[data-testid="bandeja-beneficios"]')
  await page.goto(`${webBase}/directorio/beneficios/${enviado.id}`)
  await page.waitForSelector('[data-testid="importe-congelado"]')
  const txt = await page.getByTestId('importe-congelado').innerText()
  if (!txt.includes('80.000')) throw new Error('UI sin 80.000: ' + txt)

  console.log('E2E_M05_DIRECTORIO_REVISION_OK folio=' + enviado.folio)
} finally {
  await browser.close()
}