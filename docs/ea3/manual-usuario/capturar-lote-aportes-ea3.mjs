#!/usr/bin/env node
/**
 * Recorre y captura el pago por lote y la conciliación de aportes (figuras del manual EA3).
 * Requiere una copia aislada bajo /tmp con la demo municipal + sembrar-datos-manual-ea3.php,
 * su API y el frontend compilado. Nunca apuntar a datos reales.
 *
 *   EA3_API=http://127.0.0.1:8030 EA3_WEB=http://127.0.0.1:5190 node capturar-lote-aportes-ea3.mjs
 */
import { chromium } from 'playwright'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const capturas = join(here, 'capturas')
const api = process.env.EA3_API ?? 'http://127.0.0.1:8030'
const web = process.env.EA3_WEB ?? 'http://127.0.0.1:5190'
const archivos = process.env.EA3_ARCHIVOS ?? '/tmp'

const archivo = (nombre) => join(archivos, nombre)

const browser = await chromium.launch({
  channel: 'chromium', // muestra «Seleccionar archivo» en español
  args: ['--lang=es-419'],
  env: { ...process.env, LANGUAGE: 'es_419' },
})
const ctx = await browser.newContext({ viewport: { width: 1200, height: 1100 }, deviceScaleFactor: 1.5, locale: 'es-CL' })

async function json(path, { token, body, idem } = {}) {
  const headers = { Accept: 'application/json', 'Content-Type': 'application/json' }
  if (token) headers.Authorization = `Bearer ${token}`
  if (idem) headers['Idempotency-Key'] = idem
  const res = await ctx.request.fetch(`${api}/api${path}`, {
    method: body === undefined ? 'GET' : 'POST',
    headers,
    data: body,
  })
  if (!res.ok()) throw new Error(`${path} ${res.status()} ${await res.text()}`)
  return res.json()
}

const { token } = await json('/auth/login', {
  body: { email: 'administracion@peralillo.demo', password: 'Peralillo2026', perfil: 'directorio' },
})

// Nómina ficticia de Bono Invierno (3 personas) hasta dejarla lista para recepcionar en Finanzas.
const liq = (await json('/directorio/bonos-masivos/liquidaciones', {
  token,
  body: {
    beneficio_codigo: 'INVIERNO',
    periodo_clave: '2026-08',
    fecha_corte: '2026-08-28',
    fecha_referencia_regla: '2026-08-01',
    respaldo_documento_id: 9600,
  },
})).data
if ((await json('/directorio/finanzas/entregas/pendientes', { token })).data.length === 0) {
  const base = `/directorio/bonos-masivos/liquidaciones/${liq.liquidacion_id}`
  await json(`${base}/fuentes`, { token, body: {} })
  const calc = (await json(`${base}/calcular`, { token, body: {} })).data
  const val = (await json(`${base}/validar`, { token, body: { revision_id: calc.revision_id, version_esperada: 1 } })).data
  await json(`${base}/confirmar`, {
    token,
    idem: 'ea3-confirmar',
    body: { revision_id: calc.revision_id, version_esperada: 2, huella: val.huella, evidencia_acuerdo_id: 100 },
  })
  await json(`${base}/procesar`, { token, idem: 'ea3-procesar', body: {} })
}

await ctx.addInitScript((t) => localStorage.setItem('bienestar_token', t), token)
const page = await ctx.newPage()
const pausa = (ms = 700) => page.waitForTimeout(ms)
const sinBarrasFijas = () =>
  page.evaluate(() => {
    for (const el of document.querySelectorAll('body *')) {
      if (el.closest('[data-testid^="finanzas-modal"]')) continue
      const p = getComputedStyle(el).position
      if (p === 'sticky') el.style.position = 'static'
      if (p === 'fixed' && el.getBoundingClientRect().top < 5) el.style.position = 'absolute'
    }
  })
const foto = async (nombre, locator) => {
  await pausa(400)
  await sinBarrasFijas()
  const destino = join(capturas, `${nombre}.png`)
  if (locator) await locator.screenshot({ path: destino })
  else await page.screenshot({ path: destino })
  console.log('captura', nombre)
}
/** Recorte vertical del contenido, desde el inicio de `desde` hasta el final de `hasta`. */
const recorte = async (nombre, desde, hasta) => {
  await pausa(400)
  await sinBarrasFijas()
  await page.evaluate(() => window.scrollTo(0, 0))
  const a = await desde.boundingBox()
  const b = await hasta.boundingBox()
  await page.screenshot({
    path: join(capturas, `${nombre}.png`),
    fullPage: true,
    clip: { x: a.x - 8, y: a.y - 8, width: Math.max(a.width, b.width) + 16, height: b.y + b.height - a.y + 16 },
  })
  console.log('captura', nombre)
}
const texto = async (etiqueta, locator) => console.log(`--- ${etiqueta}\n${await locator.innerText()}`)

// ---------- Pago por lote ----------
await page.goto(`${web}/directorio/finanzas`, { waitUntil: 'networkidle' })
await page.getByTestId('finanzas-entregas').waitFor()
await foto('24_lote_entregas_por_recibir')
const accion = async (testId, ruta) => {
  await Promise.all([
    page.waitForResponse((r) => r.request().method() === 'POST' && ruta.test(r.url()) && r.ok()),
    page.getByTestId(testId).first().click(),
  ])
  await page.reload({ waitUntil: 'networkidle' })
}
for (let i = 0; i < 3; i++) await accion('recibir-entrega', /recibir/)
// Se visan solo dos de las tres órdenes para mostrar cómo se corrige una fila fallida.
for (let i = 0; i < 2; i++) await accion('visar-orden', /visar/)
await texto('finanzas', page.locator('main'))
const botonLote = page.getByTestId('finanzas-registrar-lote')
const panelLote = page.locator('section.panel', { has: botonLote })
await recorte('25_lote_nominas_y_ordenes', panelLote, page.getByTestId('finanzas-ordenes'))

const enviados = []
page.on('request', (r) => {
  if (r.method() === 'POST' && /ordenes\/\d+\/registrar/.test(r.url())) enviados.push(r.postDataJSON())
})

await botonLote.click()
const modal = page.getByTestId('finanzas-modal-registrar-lote')
await modal.waitFor()
const dialogo = modal.locator('[role="dialog"]')
const filas = page.getByTestId('finanzas-lote-tabla').locator('tbody tr')
const nombres = await filas.locator('td:nth-child(2)').allInnerTexts()
console.log('filas del lote', nombres)

async function adjuntar(fila, pdf) {
  await filas.nth(fila).locator('input[type=file]').setInputFiles(archivo(pdf))
  await filas.nth(fila).getByText(pdf).waitFor({ timeout: 15000 })
}
const comprobante = (nombre) =>
  `comprobante-transferencia-${nombre.split(' ')[0].toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')}.pdf`

await page.getByTestId('finanzas-lote-ref-masiva').fill('TRF-INV-2026')
await page.getByRole('button', { name: 'Aplicar prefijo a filas seleccionadas' }).click()
// Comprobar si cambiar la fecha predeterminada llega al registro.
await modal.locator('input[type=date]').fill('2026-12-21')
await adjuntar(0, comprobante(nombres[0]))
await adjuntar(2, comprobante(nombres[2]))
const desplazarTabla = (x) =>
  page.getByTestId('finanzas-lote-tabla').evaluate((el, left) => {
    let p = el.parentElement
    while (p && p.scrollWidth <= p.clientWidth) p = p.parentElement
    if (p) p.scrollLeft = left
  }, x)
await desplazarTabla(0)
await foto('26_lote_formulario', dialogo)
await desplazarTabla(9999)
await foto('26b_lote_respaldos', page.getByTestId('finanzas-lote-tabla').locator('xpath=..'))
await desplazarTabla(0)
await page.getByTestId('finanzas-lote-confirmar').click()
const resumen = page.getByTestId('finanzas-lote-resumen')
await resumen.waitFor({ timeout: 20000 })
await texto('primer intento', resumen)
await foto('27_lote_resultado_con_fallas', dialogo)

await dialogo.getByRole('button', { name: 'Cerrar' }).click()
await accion('visar-orden', /visar/)
await botonLote.click()
await modal.waitFor()
await texto('lote reabierto', page.getByTestId('finanzas-lote-tabla'))
const n = await filas.count()
for (let i = 0; i < n; i++) {
  const fila = filas.nth(i)
  if ((await fila.innerText()).includes('Lista para pago')) {
    const nombre = await fila.locator('td:nth-child(2)').innerText()
    await fila.locator('input.input-sm').fill(`TRF-INV-2026-${i + 1}`)
    await adjuntar(i, comprobante(nombre))
  }
}
await desplazarTabla(0)
await foto('28_lote_reintento', dialogo)
await page.getByTestId('finanzas-lote-confirmar').click()
await resumen.waitFor({ timeout: 20000 })
await texto('segundo intento', resumen)
await foto('29_lote_resultado_final', dialogo)
await dialogo.getByRole('button', { name: 'Cerrar' }).click()
await page.reload({ waitUntil: 'networkidle' })
await texto('ordenes', page.getByTestId('finanzas-ordenes'))
await foto('30_lote_ordenes_pagadas', page.getByTestId('finanzas-ordenes'))
console.log('cuerpos enviados', JSON.stringify(enviados))

// ---------- Conciliación de aportes ----------
await page.goto(`${web}/directorio/aportes`, { waitUntil: 'networkidle' })
const importar = page.locator('#aportes-importar-panel')
const elegirArchivo = async (nombre) => {
  await page.getByTestId('aportes-import-periodo').fill('2026-11')
  await importar.locator('input[type=file]').setInputFiles(archivo(nombre))
  await page.getByRole('button', { name: 'Cargar nómina' }).click()
  await page.getByRole('button', { name: 'Validar nómina' }).waitFor()
}
const validar = async () => {
  await page.getByRole('button', { name: 'Validar nómina' }).click()
  await page.getByRole('heading', { name: 'Filas procesadas' }).waitFor({ timeout: 20000 })
  await pausa()
}
const encabezado = (t) => page.locator('.section-head', { has: page.getByRole('heading', { name: t, exact: true }) })

await elegirArchivo('ea3-nomina-con-error.xlsx')
await validar()
await texto('validacion con error', page.locator('main'))
await recorte('31_aportes_incidencias', encabezado('Vista previa del lote'), page.locator('main table.data').last())
await page.getByTestId('aportes-motivo-descarte').fill('Corregir RUN en la planilla')
await page.getByTestId('aportes-descartar').click()
await page.getByText('Borrador descartado.').waitFor()

await page.reload({ waitUntil: 'networkidle' })
await elegirArchivo('ea3-nomina-noviembre-2026.xlsx')
await validar()
await page.getByText('Nómina validada sin errores bloqueantes.').waitFor()
await recorte('32_aportes_nomina_validada', importar, page.getByRole('button', { name: 'Actualizar detalle' }))
await page.getByRole('button', { name: 'Confirmar nómina', exact: true }).click()
await page.getByText('Nómina confirmada · Pendiente de conciliación').first().waitFor()

await page.getByTestId('aportes-filtrar').click()
await page.getByTestId('aportes-periodo-fila').filter({ hasText: '2026-11' }).getByTestId('aportes-periodo-abrir').click()
await page.getByTestId('aportes-base-abrir-formulario').click()
await page.getByTestId('aportes-base-documento').selectOption('9200')
await page.getByTestId('aportes-base-registrar').click()
await page.getByTestId('aportes-base-estado').filter({ hasText: 'Versión base' }).waitFor()
await texto('base', page.getByTestId('aportes-periodo-consulta'))
await page.getByTestId('aportes-abono-adjuntar').setInputFiles(archivo('comprobante-abono-noviembre.pdf'))
await page.getByTestId('aportes-abono-panel').getByText(/Comprobante: comprobante-abono/).waitFor()
await page.getByTestId('aportes-abono-monto').fill('86000')
await page.getByTestId('aportes-abono-referencia').fill('ABONO-NOV-2026')
await page.getByTestId('aportes-abono-fecha').fill('2026-12-05')
// Desde «Modalidad» hasta el botón.
await recorte(
  '33_aportes_abono',
  page.getByTestId('aportes-abono-modalidad').locator('xpath=..'),
  page.getByTestId('aportes-abono-registrar'),
)
await page.getByTestId('aportes-abono-registrar').click()
await page.getByText('Abono de planilla registrado.').waitFor()

await page.getByTestId('aportes-periodo-previsualizar').click()
const panelConc = page.getByTestId('aportes-conciliacion-periodo-panel')
await page.getByTestId('aportes-periodo-preview-socios').waitFor()
await texto('previsualizacion', panelConc)
await foto('34_aportes_diferencias', panelConc)
await page.getByTestId('aportes-periodo-confirmar-conciliacion').click()
await page.getByText('Conciliación confirmada.').waitFor()
await texto('periodo tras confirmar', page.getByTestId('aportes-periodo-consulta'))

await page.reload({ waitUntil: 'networkidle' })
await page.getByTestId('aportes-filtrar').click()
await pausa()
await texto('listado', page.getByTestId('aportes-periodos-panel'))
await foto('35_aportes_periodos', page.getByTestId('aportes-periodos-panel'))
await page.getByTestId('aportes-historial-mes').fill('2026-11')
await page.getByTestId('aportes-historial-cargar').click()
await page.getByTestId('aportes-historial-panel').getByRole('button', { name: 'Abrir' }).first().click()
await page.getByTestId('aportes-historial-detalle').waitFor()
await texto('historial', page.getByTestId('aportes-historial-panel'))
await foto('36_aportes_historial', page.getByTestId('aportes-historial-panel'))

// ---------- Cartola de la socia tras el pago (figura 8) ----------
const socia = await json('/auth/login', {
  body: { email: 'maria.venegas@peralillo.demo', password: 'Peralillo2026', perfil: 'socio' },
})
const ctxSocia = await browser.newContext({ viewport: { width: 1200, height: 860 }, deviceScaleFactor: 1.5, locale: 'es-CL' })
await ctxSocia.addInitScript((t) => localStorage.setItem('bienestar_token', t), socia.token)
const cartola = await ctxSocia.newPage()
await cartola.goto(`${web}/socio/cartola`, { waitUntil: 'networkidle' })
await cartola.getByTestId('cartola-ayudas').waitFor()
console.log('--- cartola', await cartola.locator('main').innerText())
await cartola.screenshot({ path: join(capturas, '37_cartola_socia.png'), fullPage: true })

await browser.close()
console.log('RECORRIDOS_EA3_LOTE_APORTES_OK')
