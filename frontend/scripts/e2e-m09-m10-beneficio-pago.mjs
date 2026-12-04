import { chromium } from 'playwright'
import { spawn, spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m09_beneficio_pago_meta.json'), 'utf8'))
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  if (process.env.M09_E2E_SKIP_PREPARE === '1') return
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m09_beneficio_pago.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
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

const verify = spawnSync('php', ['scripts/verify_e2e_http_m09_beneficio.php', apiBase], {
  cwd: join(root, 'backend'),
  encoding: 'utf8',
})
if (verify.status !== 0) {
  console.error(verify.stdout || verify.stderr)
  throw new Error('Verificación HTTP/SQLite falló: confirme serve :8001 con database.sqlite del prepare')
}
console.log((verify.stdout || '').trim())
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
  await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}`, {
    headers: sh,
    data: { version_esperada: borrador.revision, fecha_evento: '2026-06-12', carga_id: cargas[0].id },
  })
  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/documentos`, {
    headers: { Authorization: `Bearer ${socioToken}`, Accept: 'application/json' },
    multipart: {
      proposito: 'certificado_nacimiento',
      archivo: { name: 'cert.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
    },
  })
  const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/previsualizar`, { headers: sh })).json()).data
  const envRes = await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/enviar`, {
    headers: { ...sh, 'Idempotency-Key': 'e2e-m09-envio' },
    data: {
      version_esperada: prev.revision,
      regla_version_esperada_id: prev.regla_version_id,
      base_version_esperada_id: prev.base_version_id,
      documento_ids: prev.documento_ids,
    },
  })
  const enviado = (await envRes.json()).data

  await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/tomar`, {
    headers: dh,
    data: { revision_expediente_esperada: enviado.revision_expediente },
  })
  const apr = await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/resolver`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-m09-apr' },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: enviado.revision_expediente,
      causal: 'Acta sintética PV-03 demostración',
      mensaje_socio: 'Beneficio aprobado.',
      evidencia_id: 100,
    },
  })
  const entregaId = (await apr.json()).data?.entrega_m09?.entrega_id
  if (!entregaId) throw new Error('Sin entrega M09')

  const rec = await page.request.post(`${apiBase}/api/directorio/finanzas/entregas/${entregaId}/recibir`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-m09-rec' },
    data: {},
  })
  const orden = (await rec.json()).data
  if (orden.importe_clp !== 80000) throw new Error('Orden distinta de 80000')
  await page.request.post(`${apiBase}/api/directorio/finanzas/entregas/${entregaId}/recibir`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-m09-rec' },
    data: {},
  })

  await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${orden.orden_id}/visar`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-m09-vis' },
    data: { revision_esperada: orden.revision },
  })

  const sinVis = await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${orden.orden_id}/registrar`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-m09-reg-fail' },
    data: {
      revision_esperada: 99,
      cuenta_id: 1,
      referencia_pago: 'TR-BAD-REV',
      fecha_pago_efectiva: '2026-06-20',
      comprobante_documento_id: meta.comprobante_documento_id,
    },
  })
  if (sinVis.status() !== 409) throw new Error('Esperaba 409 VERSION_OBSOLETA')

  const reg = await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${orden.orden_id}/registrar`, {
    headers: { ...dh, 'Idempotency-Key': 'e2e-m09-reg' },
    data: {
      revision_esperada: orden.revision,
      cuenta_id: 1,
      referencia_pago: 'TR-E2E-80000',
      fecha_pago_efectiva: '2026-06-20',
      comprobante_documento_id: meta.comprobante_documento_id,
    },
  })
  if (!reg.ok()) throw new Error('Registrar: ' + reg.status() + ' ' + (await reg.text()).slice(0, 200))

  await page.goto(`${webBase}/directorio/finanzas`)
  await page.waitForSelector('[data-testid="finanzas-ordenes"]')

  await login(page, meta.socio_email, meta.socio_password, 'socio')
  await page.goto(`${webBase}/socio/cartola`)
  await page.waitForSelector('[data-testid="cartola-ayudas"]')
  const ayudaTxt = await page.getByTestId('cartola-ayuda-fila').first().innerText()
  if (!ayudaTxt.includes('80.000') && !ayudaTxt.includes('80000')) throw new Error('Cartola sin 80000: ' + ayudaTxt)

  const ayudasApi = await page.request.get(`${apiBase}/api/socio/cartola/movimientos?seccion=ayudas&anio=2026`, { headers: sh })
  const ayudasJson = await ayudasApi.json()
  if (ayudasJson.meta?.total !== 1) throw new Error('Titular debe ver 1 ayuda')

  const otroLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.otro_socio_email, password: meta.socio_password },
  })
  const otroToken = (await otroLogin.json()).token
  const otroAyudas = await page.request.get(`${apiBase}/api/socio/cartola/movimientos?seccion=ayudas&anio=2026`, {
    headers: { Authorization: `Bearer ${otroToken}`, Accept: 'application/json' },
  })
  const otroJson = await otroAyudas.json()
  if ((otroJson.meta?.total ?? 0) !== 0) throw new Error('Otro socio no debe ver ayudas del titular')

  console.log('E2E_M09_M10_BENEFICIO_PAGO_OK folio=' + enviado.folio)
} finally {
  await browser.close()
}