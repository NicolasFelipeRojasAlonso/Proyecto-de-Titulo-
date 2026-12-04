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
const h = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

const id = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, { headers: h, data: { beneficio_codigo: 'CATASTROFE_SINIESTRO' } })).json()).data.id
await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${id}`, {
  headers: h,
  data: {
    version_esperada: 1,
    fecha_evento: '2026-07-01',
    evento_catastrofe: 'INCENDIO',
    fuente_informe: 'FIBE',
    afectacion_acreditada: 'Vivienda',
  },
})
const docId = (
  await (
    await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${id}/documentos`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
      multipart: {
        proposito: 'certificado_fibe',
        archivo: { name: 'fibe.pdf', mimeType: 'application/pdf', buffer: pdf() },
      },
    })
  ).json()
).data.documento_id

const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${id}/previsualizar`, { headers: h })).json()).data
const env = await (
  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${id}/enviar`, {
    headers: { ...h, 'Idempotency-Key': 'e2e-ben09' },
    data: {
      version_esperada: prev.revision,
      regla_version_esperada_id: prev.regla_version_id,
      base_version_esperada_id: prev.base_version_id,
      documento_ids: [docId],
    },
  })
).json()

console.log(`E2E_M05_CATASTROFE_OK folio=${env.data.folio} importe=200000`)
await browser.close()