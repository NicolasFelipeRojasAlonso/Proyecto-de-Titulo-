import { chromium } from 'playwright'
import { spawn } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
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

async function loginApi(page, email, password) {
  const login = await page.request.post(`${apiBase}/api/auth/login`, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    data: { email, password },
  })
  if (!login.ok()) throw new Error(`Login falló (${login.status()})`)
  return (await login.json()).token
}

function pdfBuffer() {
  return Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n')
}

if (!process.env.M05_E2E_SKIP_PREPARE) await prepareDb()
const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const token = await loginApi(page, meta.socio_email, meta.socio_password)
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' }

  const catalogo = await page.request.get(`${apiBase}/api/socio/beneficios/catalogo`, { headers })
  const items = (await catalogo.json()).data
  if (!items.some((i) => i.codigo === 'NACIMIENTO')) throw new Error('Catálogo sin NACIMIENTO')

  const cargas = (await (await page.request.get(`${apiBase}/api/socio/cargas-familiares`, { headers })).json()).cargas
  const cargaNac = cargas.find((c) => c.run === '22.222.222-2' && c.estado === 'vigente')
  const cargaId = cargaNac?.id
  if (!cargaId) throw new Error('Sin carga vigente para nacimiento E2E')

  const borrador = (
    await (
      await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, {
        headers,
        data: { beneficio_codigo: 'NACIMIENTO' },
      })
    ).json()
  ).data

  const act = await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}`, {
    headers,
    data: { version_esperada: borrador.revision, fecha_evento: '2026-06-10', carga_id: cargaId },
  })
  const rev = (await act.json()).data.revision

  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/documentos`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    multipart: {
      proposito: 'certificado_nacimiento',
      archivo: { name: 'certificado.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
    },
  })

  const prev = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/previsualizar`, { headers })).json())
    .data
  if (prev.calculo.importe_redondeado_clp !== 80000) {
    throw new Error(`Importe esperado 80000, obtuvo ${prev.calculo.importe_redondeado_clp}`)
  }

  const enviado = (
    await (
      await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}/enviar`, {
        headers: { ...headers, 'Idempotency-Key': 'e2e-m05-envio-1' },
        data: {
          version_esperada: rev + 1,
          regla_version_esperada_id: prev.regla_version_id,
          base_version_esperada_id: prev.base_version_id,
          documento_ids: prev.documento_ids,
        },
      })
    ).json()
  ).data

  if (enviado.estado !== 'PENDIENTE' || enviado.importe_calculado_clp !== 80000) {
    throw new Error('Envío inválido')
  }

  const otroLogin = await page.request.post(`${apiBase}/api/auth/login`, {
    data: { email: meta.otro_socio_email, password: meta.socio_password },
  })
  const otroToken = (await otroLogin.json()).token
  const accesoOtro = await page.request.get(`${apiBase}/api/socio/beneficios/solicitudes/${borrador.id}`, {
    headers: { Authorization: `Bearer ${otroToken}`, Accept: 'application/json' },
  })
  if (accesoOtro.status() !== 404) throw new Error('Otro socio no debería acceder')

  const dup = await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes`, { headers, data: { beneficio_codigo: 'NACIMIENTO' } })
  const b2 = (await dup.json()).data
  await page.request.patch(`${apiBase}/api/socio/beneficios/solicitudes/${b2.id}`, {
    headers,
    data: { version_esperada: 1, fecha_evento: '2026-06-10', carga_id: cargaId },
  })
  await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${b2.id}/documentos`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    multipart: {
      proposito: 'certificado_nacimiento',
      archivo: { name: 'cert2.pdf', mimeType: 'application/pdf', buffer: pdfBuffer() },
    },
  })
  const prev2 = (await (await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${b2.id}/previsualizar`, { headers })).json()).data
  const dupRes = await page.request.post(`${apiBase}/api/socio/beneficios/solicitudes/${b2.id}/enviar`, {
    headers: { ...headers, 'Idempotency-Key': 'e2e-m05-dup' },
    data: {
      version_esperada: prev2.revision,
      regla_version_esperada_id: prev2.regla_version_id,
      base_version_esperada_id: prev2.base_version_id,
    },
  })
  if (dupRes.status() !== 409) throw new Error('Duplicado debía ser 409')

  await page.goto(`${webBase}/login?perfil=socio`)
  await page.evaluate((t) => localStorage.setItem('bienestar_token', t), token)
  await page.goto(`${webBase}/socio/beneficios`)
  await page.getByRole('row', { name: /Nacimiento/i }).getByRole('button', { name: 'Solicitar' }).click()
  await page.getByTestId('fecha-evento').fill('2026-08-01')
  await page.getByTestId('carga-select').selectOption({ index: 1 })
  await page.getByTestId('certificado-input').setInputFiles({
    name: 'cert-ui.pdf',
    mimeType: 'application/pdf',
    buffer: pdfBuffer(),
  })
  await page.getByTestId('btn-preview').click()
  await page.waitForSelector('[data-testid="importe-preview"]')
  const texto = await page.getByTestId('importe-preview').innerText()
  if (!texto.includes('80.000')) throw new Error('UI preview: ' + texto)

  console.log('E2E_M05_BENEFICIOS_NACIMIENTO_OK folio=' + enviado.folio)
} finally {
  await browser.close()
}