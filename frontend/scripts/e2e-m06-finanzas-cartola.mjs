import { chromium } from 'playwright'
import { spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m06_bonos_invierno_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'
const webBase = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'

spawnSync('php', ['scripts/prepare_e2e_m06_bonos_invierno.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
const verify = spawnSync('php', ['scripts/verify_e2e_http_m06_bonos.php', apiBase], { cwd: join(root, 'backend'), encoding: 'utf8' })
if (verify.status !== 0) throw new Error('Verificación HTTP falló')
console.log((verify.stdout || '').trim())

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.directorio_email, password: meta.directorio_password },
  })
  const token = (await login.json()).token
  await page.goto(`${webBase}/login?perfil=directorio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  const h = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  const liq = (await (await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones`, {
    headers: h,
    data: {
      beneficio_codigo: 'INVIERNO',
      periodo_clave: '2026-08',
      fecha_corte: '2026-08-28',
      fecha_referencia_regla: '2026-08-01',
      respaldo_documento_id: meta.respaldo_documento_id,
    },
  })).json()).data

  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/fuentes`, { headers: h, data: {} })
  const calc = (await (await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/calcular`, { headers: h, data: {} })).json()).data
  if (calc.total_clp !== 100252) throw new Error('Total esperado 100252')
  const val = (await (await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/validar`, {
    headers: h,
    data: { revision_id: calc.revision_id, version_esperada: 1 },
  })).json()).data
  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/confirmar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-m06-fc-conf' },
    data: {
      revision_id: calc.revision_id,
      version_esperada: 2,
      huella: val.huella,
      evidencia_acuerdo_id: 100,
    },
  })

  await page.request.post(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/procesar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-m06-fc-desp' },
    data: {},
  })

  const pend = await page.request.get(`${apiBase}/api/directorio/finanzas/entregas/pendientes`, { headers: h })
  const entregas = (await pend.json()).data.filter((e) => e.origen_modulo === 'M06')
  if (entregas.length !== 2) throw new Error('Se esperaban 2 entregas M06')

  const ordenes = []
  for (const [i, e] of entregas.entries()) {
    const rec = await page.request.post(`${apiBase}/api/directorio/finanzas/entregas/${e.entrega_id}/recibir`, {
      headers: { ...h, 'Idempotency-Key': `e2e-rec-fc-${i}` },
      data: {},
    })
    const recBody = await rec.json()
    const orden = recBody.data
    if (!orden?.orden_id) throw new Error('Recibir sin orden')
    ordenes.push(orden)
    await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${orden.orden_id}/visar`, {
      headers: { ...h, 'Idempotency-Key': `e2e-vis-fc-${i}` },
      data: { revision_esperada: 1 },
    })
  }

  await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${ordenes[0].orden_id}/registrar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-reg-fc-a' },
    data: {
      revision_esperada: 1,
      cuenta_id: 1,
      referencia_pago: 'TR-E2E-M06-A',
      fecha_pago_efectiva: '2026-08-20',
      comprobante_documento_id: meta.respaldo_documento_id,
    },
  })

  const av1 = (await (await page.request.get(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/avance`, { headers: h })).json()).data
  if (av1.importe_acreditado_clp !== 50126 || av1.importe_pendiente_clp !== 50126) {
    throw new Error('Avance parcial incorrecto')
  }

  const elenaLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: 'elena.vargas@ejemplo.cl', password: 'socio123' },
  })
  const elenaToken = (await elenaLogin.json()).token
  const ayudas = await page.request.get(`${apiBase}/api/socio/cartola/movimientos?seccion=ayudas&anio=2026`, {
    headers: { Authorization: `Bearer ${elenaToken}`, Accept: 'application/json' },
  })
  if ((await ayudas.json()).meta.total < 1) throw new Error('Cartola Elena sin ayuda')

  await page.request.post(`${apiBase}/api/directorio/finanzas/ordenes/${ordenes[1].orden_id}/registrar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-reg-fc-b' },
    data: {
      revision_esperada: 1,
      cuenta_id: 1,
      referencia_pago: 'TR-E2E-M06-B',
      fecha_pago_efectiva: '2026-08-21',
      comprobante_documento_id: meta.respaldo_documento_id,
    },
  })

  const av2 = (await (await page.request.get(`${apiBase}/api/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}/avance`, { headers: h })).json()).data
  if (av2.estado !== 'PROCESADA') throw new Error('Lote debería quedar PROCESADA')

  console.log('E2E_M06_FINANZAS_CARTOLA_OK liquidacion=' + liq.liquidacion_id)
} finally {
  await browser.close()
}