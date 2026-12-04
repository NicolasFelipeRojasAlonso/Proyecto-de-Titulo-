import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m05_ben07_cierre_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const secreto = meta.tercero_run_secreto

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m05_ben07_cierre.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

function pdfBuffer() {
  return Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n')
}

function assertSinSecreto(obj) {
  const t = JSON.stringify(obj)
  if (t.includes(secreto) || t.includes(meta.tercero_nombre_secreto)) throw new Error('fuga_datos_privados_tercero')
}

async function expedienteAfiliado(page, dh, causanteId, verificado, idem) {
  const reg = (
    await (
      await page.request.post(`${apiBase}/api/directorio/beneficios/registros-administrativos`, {
        headers: dh,
        data: { socio_causante_id: causanteId },
      })
    ).json()
  ).data

  await page.request.patch(`${apiBase}/api/directorio/beneficios/registros-administrativos/${reg.id}`, {
    headers: dh,
    data: { version_esperada: reg.revision, fecha_evento: '2026-06-15' },
  })

  const doc = (
    await (
      await page.request.post(`${apiBase}/api/directorio/beneficios/registros-administrativos/${reg.id}/documentos`, {
        headers: { Authorization: dh.Authorization, Accept: 'application/json' },
        multipart: {
          proposito: 'certificado_defuncion_afiliado',
          archivo: { name: 'defuncion.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
        },
      })
    ).json()
  ).data

  if (verificado) {
    await page.request.patch(`${apiBase}/api/directorio/beneficios/solicitudes/${reg.id}/destinatario-pago`, {
      headers: { ...dh, 'Content-Type': 'application/json' },
      data: {
        verificado: true,
        destinatario_pago_privado: {
          nombre: meta.tercero_nombre_secreto,
          run: meta.tercero_run_secreto,
          relacion: 'sucesion',
        },
      },
    })
  }

  const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${reg.id}/previsualizar`, { headers: dh })).json())
    .data

  await page.request.post(`${apiBase}/api/directorio/beneficios/registros-administrativos/${reg.id}/enviar`, {
    headers: { ...dh, 'Idempotency-Key': `${idem}-env` },
    data: {
      version_esperada: prev.revision,
      regla_version_esperada_id: prev.regla_version_id,
      base_version_esperada_id: prev.base_version_id,
      documento_ids: [doc.documento_id],
    },
  })

  await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${reg.id}/tomar`, {
    headers: dh,
    data: { revision_expediente_esperada: 1 },
  })

  const apr = await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${reg.id}/resolver`, {
    headers: { ...dh, 'Idempotency-Key': `${idem}-apr` },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: 1,
      causal: verificado ? 'Aprobación con destinatario' : 'Aprobación sin verificar destinatario',
      mensaje_socio: verificado ? 'Beneficio aprobado con pago' : 'Aprobado; pendiente verificación de destinatario',
      evidencia_id: 100,
    },
  })
  const resolved = (await apr.json()).data
  return { id: reg.id, resolved }
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const loginDir = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const loginAjeno = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.otro_socio_email, password: meta.socio_password },
  })
  const dirToken = (await loginDir.json()).token
  const ajenoToken = (await loginAjeno.json()).token
  const dh = { Authorization: `Bearer ${dirToken}`, Accept: 'application/json', 'Content-Type': 'application/json' }
  const sh = { Authorization: `Bearer ${ajenoToken}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  const sinVer = await expedienteAfiliado(page, dh, meta.causante_sin_verificar_socio_id, false, 'ben07-sin')
  if (sinVer.resolved.entrega_m09 != null) throw new Error('entrega_inesperada_sin_verificar')
  if (sinVer.resolved.motivo_revision_destinatario !== 'DESTINATARIO_SIN_VERIFICAR') {
    throw new Error(`motivo=${sinVer.resolved.motivo_revision_destinatario}`)
  }

  const conVer = await expedienteAfiliado(page, dh, meta.causante_con_verificado_socio_id, true, 'ben07-con')
  const entregaId = conVer.resolved.entrega_m09?.entrega_id
  if (!entregaId) throw new Error('sin_entrega_verificado')

  const countRows = await page.request.get(`${apiBase}/api/directorio/beneficios/solicitudes/${conVer.id}`, { headers: dh })
  const expJson = await countRows.json()
  assertSinSecreto(expJson)

  const aprDup = await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${conVer.id}/resolver`, {
    headers: { ...dh, 'Idempotency-Key': 'ben07-con-apr' },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: 1,
      causal: 'reintento',
      mensaje_socio: 'reintento',
      evidencia_id: 100,
    },
  })
  if (aprDup.status() === 200) {
    const dupBody = (await aprDup.json()).data
    if (dupBody?.entrega_m09?.entrega_id && dupBody.entrega_m09.entrega_id !== entregaId) {
      throw new Error('entrega_duplicada')
    }
  }

  const accesoAjeno = await page.request.get(`${apiBase}/api/socio/beneficios/solicitudes/${conVer.id}`, { headers: sh })
  if (accesoAjeno.status() !== 404) throw new Error(`acceso_ajeno_status=${accesoAjeno.status()}`)
  const listaSocio = await (await page.request.get(`${apiBase}/api/socio/beneficios/solicitudes`, { headers: sh })).json()
  assertSinSecreto(listaSocio)

  const cartola = await (await page.request.get(`${apiBase}/api/socio/cartola/resumen?anio=2026`, { headers: sh })).json()
  assertSinSecreto(cartola)
  const movs = await (
    await page.request.get(`${apiBase}/api/socio/cartola/movimientos?seccion=ayudas&anio=2026`, { headers: sh })
  ).json()
  assertSinSecreto(movs)

  const audSocio = await page.request.get(`${apiBase}/api/directorio/auditoria/eventos?modulo=M05`, { headers: sh })
  if (audSocio.status() === 200) {
    assertSinSecreto(await audSocio.json())
  } else if (audSocio.status() !== 403 && audSocio.status() !== 401) {
    throw new Error(`auditoria_socio_status=${audSocio.status()}`)
  }

  console.log(
    `E2E_M05_BEN07_CIERRE_OK sin_verificar=${sinVer.id} motivo=${sinVer.resolved.motivo_revision_destinatario} ` +
      `con_verificado=${conVer.id} entrega=${entregaId} M09_LIMITE=registrarTransferencia_no_consume_m09_entrega_destinatario_privado`,
  )
} finally {
  await browser.close()
}