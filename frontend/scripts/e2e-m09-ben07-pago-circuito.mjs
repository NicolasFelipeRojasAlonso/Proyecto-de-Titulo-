import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m09_ben07_pago.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

async function login(email, password) {
  const r = await fetch(`${apiBase}/api/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password }),
  })
  return (await r.json()).token
}

function assertSinSecreto(obj, meta) {
  const t = JSON.stringify(obj)
  if (t.includes(meta.tercero_run_secreto) || t.includes(meta.tercero_nombre_secreto)) {
    throw new Error('fuga_datos_privados_tercero')
  }
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m09_ben07_pago_meta.json'), 'utf8'))

const dirToken = await login(meta.directorio_email, meta.directorio_password)
const dh = { Authorization: `Bearer ${dirToken}`, Accept: 'application/json', 'Content-Type': 'application/json' }

const pdfBuffer = Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n')

async function aprobarConEntrega() {
  const reg = (
    await (
      await fetch(`${apiBase}/api/directorio/beneficios/registros-administrativos`, {
        method: 'POST',
        headers: dh,
        body: JSON.stringify({ socio_causante_id: meta.causante_con_verificado_socio_id }),
      })
    ).json()
  ).data

  await fetch(`${apiBase}/api/directorio/beneficios/registros-administrativos/${reg.id}`, {
    method: 'PATCH',
    headers: dh,
    body: JSON.stringify({ version_esperada: reg.revision, fecha_evento: '2026-06-15' }),
  })

  const fd = new FormData()
  fd.append('proposito', 'certificado_defuncion_afiliado')
  fd.append('archivo', new Blob([pdfBuffer], { type: 'application/pdf' }), 'defuncion.pdf')
  const docRes = await fetch(
    `${apiBase}/api/directorio/beneficios/registros-administrativos/${reg.id}/documentos`,
    { method: 'POST', headers: { Authorization: dh.Authorization, Accept: 'application/json' }, body: fd },
  )
  const doc = (await docRes.json()).data

  await fetch(`${apiBase}/api/directorio/beneficios/solicitudes/${reg.id}/destinatario-pago`, {
    method: 'PATCH',
    headers: dh,
    body: JSON.stringify({
      verificado: true,
      destinatario_pago_privado: {
        nombre: meta.tercero_nombre_secreto,
        run: meta.tercero_run_secreto,
        relacion: 'sucesion',
      },
    }),
  })

  const prevRes = await fetch(`${apiBase}/api/socio/beneficios/solicitudes/${reg.id}/previsualizar`, {
    method: 'POST',
    headers: dh,
  })
  if (!prevRes.ok) throw new Error(`previsualizar_status=${prevRes.status}`)
  const prev = (await prevRes.json()).data

  await fetch(`${apiBase}/api/directorio/beneficios/registros-administrativos/${reg.id}/enviar`, {
    method: 'POST',
    headers: { ...dh, 'Idempotency-Key': 'e2e09-env' },
    body: JSON.stringify({
      version_esperada: prev.revision,
      regla_version_esperada_id: prev.regla_version_id,
      base_version_esperada_id: prev.base_version_id,
      documento_ids: [doc.documento_id],
    }),
  })

  await fetch(`${apiBase}/api/directorio/beneficios/solicitudes/${reg.id}/tomar`, {
    method: 'POST',
    headers: dh,
    body: JSON.stringify({ revision_expediente_esperada: 1 }),
  })

  const apr = await fetch(`${apiBase}/api/directorio/beneficios/solicitudes/${reg.id}/resolver`, {
    method: 'POST',
    headers: { ...dh, 'Idempotency-Key': 'e2e09-apr' },
    body: JSON.stringify({
      decision: 'aprobar',
      revision_expediente_esperada: 1,
      causal: 'Aprobación E2E circuito M09',
      mensaje_socio: 'Beneficio aprobado para pago a tercero.',
      evidencia_id: 100,
    }),
  })
  const body = (await apr.json()).data
  const entregaId = body.entrega_m09?.entrega_id
  if (!entregaId) throw new Error('sin_entrega')
  return { solicitudId: reg.id, entregaId }
}

const { entregaId } = await aprobarConEntrega()

const rec = await fetch(`${apiBase}/api/directorio/finanzas/entregas/${entregaId}/recibir`, {
  method: 'POST',
  headers: { ...dh, 'Idempotency-Key': 'e2e09-rec' },
})
const orden = (await rec.json()).data
const ordenId = orden.orden_id
if (!orden.pago_a_tercero) throw new Error('orden_sin_pago_tercero')

const listOrd = await (await fetch(`${apiBase}/api/directorio/finanzas/ordenes`, { headers: dh })).json()
assertSinSecreto(listOrd, meta)

await fetch(`${apiBase}/api/directorio/finanzas/ordenes/${ordenId}/visar`, {
  method: 'POST',
  headers: { ...dh, 'Idempotency-Key': 'e2e09-vis' },
  body: JSON.stringify({ revision_esperada: 1 }),
})

const synth = await (
  await fetch(`${apiBase}/api/directorio/finanzas/ordenes/${ordenId}/pago-tercero-sintetico`, { headers: dh })
).json()
if (synth.data.huella_run !== meta.huella_run_esperada) throw new Error(`huella=${synth.data.huella_run}`)
assertSinSecreto(synth, meta)

const compId = meta.comprobante_documento_id
if (!compId) throw new Error('sin_comprobante')

const reg1 = await fetch(`${apiBase}/api/directorio/finanzas/ordenes/${ordenId}/registrar`, {
  method: 'POST',
  headers: { ...dh, 'Idempotency-Key': 'e2e09-reg' },
  body: JSON.stringify({
    revision_esperada: 1,
    cuenta_id: 1,
    referencia_pago: 'TR-E2E-BEN07',
    fecha_pago_efectiva: '2026-06-22',
    comprobante_documento_id: compId,
  }),
})
const regJson = await reg1.json()
if (!reg1.ok) throw new Error(`registrar_status=${reg1.status} body=${JSON.stringify(regJson)}`)
const regBody = regJson.data
if (regBody.estado !== 'PAGADO_ACREDITADO') throw new Error(`estado=${regBody.estado}`)

await fetch(`${apiBase}/api/directorio/finanzas/ordenes/${ordenId}/registrar`, {
  method: 'POST',
  headers: { ...dh, 'Idempotency-Key': 'e2e09-reg' },
  body: JSON.stringify({
    revision_esperada: 1,
    cuenta_id: 1,
    referencia_pago: 'TR-E2E-BEN07',
    fecha_pago_efectiva: '2026-06-22',
    comprobante_documento_id: compId,
  }),
})

const ajenoToken = await login(meta.otro_socio_email, meta.socio_password)
const sh = { Authorization: `Bearer ${ajenoToken}`, Accept: 'application/json' }
const cartola = await (await fetch(`${apiBase}/api/socio/cartola/movimientos?seccion=ayudas&anio=2026`, { headers: sh })).json()
assertSinSecreto(cartola, meta)

console.log(
  `E2E_M09_BEN07_PAGO_OK entrega=${entregaId} orden=${ordenId} huella=${synth.data.huella_run} importe=${meta.importe_aprobado_clp ?? 200000}`,
)