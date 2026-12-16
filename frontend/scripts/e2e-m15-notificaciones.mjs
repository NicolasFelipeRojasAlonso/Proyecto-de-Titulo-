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
  if (process.env.M15_E2E_SKIP_PREPARE === '1') return
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m15_notificaciones.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare M15 exit ' + code))))
  })
}

function pdfBuffer() {
  return Buffer.from('%PDF-1.4\n%%EOF\n')
}

await prepareDb()
const verify = spawnSync('php', ['scripts/verify_e2e_http_m09_beneficio.php', apiBase], {
  cwd: join(root, 'backend'),
  encoding: 'utf8',
})
if (verify.status !== 0) {
  console.error(verify.stdout || verify.stderr)
  throw new Error('Verificación HTTP previa falló')
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const sh = { Accept: 'application/json', 'Content-Type': 'application/json' }
  const socioLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.socio_email, password: meta.socio_password },
  })
  const socioToken = (await socioLogin.json()).token
  const dirLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const dirToken = (await dirLogin.json()).token
  const socioH = { ...sh, Authorization: `Bearer ${socioToken}` }
  const dirH = { ...sh, Authorization: `Bearer ${dirToken}` }

  const cargas = (await (await page.request.get(`${apiBase}/api/socio/cargas-familiares`, { headers: socioH })).json()).cargas
  const borrador = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, { headers: socioH, data: { beneficio_codigo: 'NACIMIENTO' } })).json()).data
  await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}`, {
    headers: socioH,
    data: { version_esperada: borrador.revision, fecha_evento: '2026-06-12', carga_id: cargas[0].id },
  })
  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/documentos`, {
    headers: { Authorization: `Bearer ${socioToken}`, Accept: 'application/json' },
    multipart: {
      proposito: 'certificado_nacimiento',
      archivo: { name: 'cert.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
    },
  })
  const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/previsualizar`, { headers: socioH })).json()).data
  const enviado = (
    await (
      await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/enviar`, {
        headers: { ...socioH, 'Idempotency-Key': 'm15-e2e-env' },
        data: {
          version_esperada: prev.revision,
          regla_version_esperada_id: prev.regla_version_id,
          base_version_esperada_id: prev.base_version_id,
          documento_ids: prev.documento_ids,
        },
      })
    ).json()
  ).data

  await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/tomar`, {
    headers: dirH,
    data: { revision_expediente_esperada: enviado.revision_expediente },
  })
  const apr = await page.request.post(`${apiBase}/api/directorio/beneficios/solicitudes/${enviado.id}/resolver`, {
    headers: { ...dirH, 'Idempotency-Key': 'm15-e2e-apr' },
    data: {
      decision: 'aprobar',
      revision_expediente_esperada: enviado.revision_expediente,
      causal: 'Acta sintética PV-03 demostración',
      mensaje_socio: 'Beneficio aprobado.',
      evidencia_id: 100,
    },
  })
  const entregaId = (await apr.json()).data?.entrega_m09?.entrega_id
  const rec = await page.request.post(`${apiBase}/api/directorio/finanzas/entregas/${entregaId}/recibir`, {
    headers: { ...dirH, 'Idempotency-Key': 'm15-e2e-rec' },
    data: {},
  })
  const orden = (await rec.json()).data
  await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${orden.orden_id}/visar`, {
    headers: { ...dirH, 'Idempotency-Key': 'm15-e2e-vis' },
    data: { revision_esperada: orden.revision },
  })
  await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${orden.orden_id}/registrar`, {
    headers: { ...dirH, 'Idempotency-Key': 'm15-e2e-reg' },
    data: {
      revision_esperada: orden.revision,
      cuenta_id: 1,
      referencia_pago: 'TR-M15-E2E',
      fecha_pago_efectiva: '2026-06-20',
      comprobante_documento_id: meta.comprobante_documento_id,
    },
  })

  let notif
  let nj = { meta: { sin_leer: 0 } }
  for (let i = 0; i < 20; i++) {
    notif = await page.request.get(`${apiBase}/api/socio/notificaciones`, { headers: socioH })
    nj = await notif.json()
    if (nj.meta?.sin_leer === 2) break
    await page.waitForTimeout(500)
  }
  if (nj.meta?.sin_leer !== 2) throw new Error('Esperaba 2 avisos, tiene ' + nj.meta?.sin_leer)

  const otroLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.otro_socio_email, password: meta.socio_password },
  })
  const otroToken = (await otroLogin.json()).token
  const otroNj = await (await page.request.get(`${apiBase}/api/socio/notificaciones`, {
    headers: { Authorization: `Bearer ${otroToken}`, Accept: 'application/json' },
  })).json()
  if ((otroNj.meta?.sin_leer ?? 0) !== 0) throw new Error('Otro socio ve avisos ajenos')

  await page.goto(`${webBase}/login?perfil=socio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), socioToken)
  await page.goto(`${webBase}/socio/notificaciones`)
  await page.waitForSelector('[data-testid="m15-lista"]', { timeout: 15000 })
  const contadorAntes = await page.getByTestId('m15-contador-sidebar').textContent().catch(() => '2')
  const primerAviso = page.locator('[data-testid^="m15-aviso-"]').first()
  const idAttr = await primerAviso.getAttribute('data-testid')
  const avisoId = idAttr?.replace('m15-aviso-', '') ?? ''
  await page.getByTestId('m15-leer-' + avisoId).click()
  await page.waitForTimeout(500)
  await page.getByTestId('m15-marcar-todas').click()
  await page.waitForTimeout(800)

  notif = await page.request.get(`${apiBase}/api/socio/notificaciones`, { headers: socioH })
  nj = await notif.json()
  if (nj.meta?.sin_leer !== 0) throw new Error('Contador debe ser 0 tras leer')

  const contadorDespues = await page.getByTestId('m15-contador-sidebar').count()
  if (contadorDespues > 0) throw new Error('Badge sidebar aún visible')

  console.log('E2E_M15_NOTIFICACIONES_OK avisos=2 contador_antes=' + contadorAntes)
} finally {
  await browser.close()
}