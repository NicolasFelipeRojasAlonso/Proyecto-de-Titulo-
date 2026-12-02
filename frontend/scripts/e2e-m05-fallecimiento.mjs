import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m05_beneficios_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function prepareDb() {
  await new Promise((resolveP, reject) => {
    const p = spawn('php', ['scripts/prepare_e2e_m05_beneficios.php'], { cwd: join(root, 'backend'), stdio: 'inherit' })
    p.on('exit', (code) => (code === 0 ? resolveP() : reject(new Error('prepare exit ' + code))))
  })
}

function pdfBuffer() {
  return Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n')
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()
const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email: meta.socio_email, password: meta.socio_password },
  })
  const token = (await login.json()).token
  const h = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  const cargas = (await (await page.request.get(`${apiBase}/api/socio/cargas-familiares`, { headers: h })).json()).cargas
  const carga = cargas.find((c) => c.run === '17.777.777-7')
  if (!carga) throw new Error('sin carga fallecimiento')

  const borrador = (
    await (
      await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, {
        headers: h,
        data: { beneficio_codigo: 'FALLECIMIENTO_FAMILIAR' },
      })
    ).json()
  ).data

  const rev = (
    await (
      await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}`, {
        headers: h,
        data: { version_esperada: borrador.revision, fecha_evento: '2026-06-15', carga_id: carga.id },
      })
    ).json()
  ).data.revision

  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/documentos`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    multipart: {
      proposito: 'certificado_defuncion',
      archivo: { name: 'defuncion.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
    },
  })

  const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/previsualizar`, { headers: h })).json())
    .data
  if (prev.calculo.importe_redondeado_clp !== 100000) throw new Error(`importe=${prev.calculo.importe_redondeado_clp}`)

  const enviado = (
    await (
      await page.request.post(
        `${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/enviar`,
        {
          headers: { ...h, 'Idempotency-Key': 'e2e-fall-1' },
          data: {
            version_esperada: rev + 1,
            regla_version_esperada_id: prev.regla_version_id,
            base_version_esperada_id: prev.base_version_id,
            documento_ids: prev.documento_ids,
          },
        },
      )
    ).json()
  ).data

  console.log(`E2E_M05_FALLECIMIENTO_OK folio=${enviado.folio} importe=${enviado.importe_calculado_clp}`)
} finally {
  await browser.close()
}