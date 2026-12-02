import { chromium } from 'playwright'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m05_beneficios_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

function pdf() {
  return Buffer.from('%PDF-1.4\n%%EOF\n')
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()
const login = await page.request.post(`${apiBase}/api/auth/login`, {
  data: { email: meta.socio_email, password: meta.socio_password },
})
const token = (await login.json()).token
const h = { Authorization: `Bearer ${token}`, Accept: 'application/json' }

const id = (
  await (
    await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, {
      headers: { ...h, 'Content-Type': 'application/json' },
      data: { beneficio_codigo: 'ENFERMEDAD_CATASTROFICA' },
    })
  ).json()
).data.id

await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${id}`, {
  headers: { ...h, 'Content-Type': 'application/json' },
  data: { version_esperada: 1, fecha_evento: '2026-05-10' },
})

const docId = (
  await (
    await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${id}/documentos`, {
      headers: h,
      multipart: {
        proposito: 'informe_especialista',
        archivo: { name: 'informe.pdf', mimeType: 'application/pdf', buffer: pdf() },
      },
    })
  ).json()
).data.documento_id

const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${id}/previsualizar`, { headers: h })).json()).data
if (prev.calculo.importe_redondeado_clp !== 400000) throw new Error(`importe ${prev.calculo.importe_redondeado_clp}`)

const env = await (
  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${id}/enviar`, {
    headers: { ...h, 'Content-Type': 'application/json', 'Idempotency-Key': 'e2e-ben08' },
    data: {
      version_esperada: prev.revision,
      regla_version_esperada_id: prev.regla_version_id,
      base_version_esperada_id: prev.base_version_id,
      documento_ids: [docId],
    },
  })
).json()

console.log(`E2E_M05_ENFERMEDAD_OK folio=${env.data.folio} importe=400000`)
await browser.close()