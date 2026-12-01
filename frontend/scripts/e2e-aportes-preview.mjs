import { chromium } from 'playwright'
import { fileURLToPath } from 'node:url'
import { dirname, join, resolve } from 'node:path'

const __dirname = dirname(fileURLToPath(import.meta.url))
const root = resolve(__dirname, '../..')
const fixtures = join(
  root,
  'backend/tests/fixtures/aportes/demo',
)

async function login(page) {
  await page.goto('http://127.0.0.1:5173/login?perfil=directorio&redirect=/directorio/aportes')
  await page.getByLabel('Correo').fill('directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill('directorio123')
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.status() === 200),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
  await page.waitForURL(/\/directorio/, { timeout: 15_000 })
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
}

async function confirmarSiValidada(page) {
  const confirmar = page.getByRole('button', { name: 'Confirmar nómina' })
  if (await confirmar.isVisible({ timeout: 2000 }).catch(() => false)) {
  await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes('/confirmar') && r.request().method() === 'POST',
    ),
    confirmar.click(),
  ])
    await page
      .getByText('Nómina confirmada · Pendiente de conciliación', { exact: true })
      .first()
      .waitFor({ timeout: 20_000 })
  }
}

async function flujoNomina(page, archivo, esperado) {
  await page.goto('http://127.0.0.1:5173/directorio/aportes', { waitUntil: 'networkidle' })
  await page.getByRole('heading', { name: 'Importar nómina' }).waitFor({ timeout: 15_000 })
  await page.locator('input[type="month"]').waitFor({ timeout: 15_000 })
  await page.locator('input[type="month"]').fill('2025-11')
  const input = page.locator('input[type="file"]')
  await input.setInputFiles(join(fixtures, archivo))
  await page.getByRole('button', { name: 'Cargar nómina' }).click()
  await page.getByRole('button', { name: 'Validar nómina' }).waitFor({ timeout: 20_000 })
  await page.getByRole('button', { name: 'Validar nómina' }).click()
  await page.getByText(esperado.badge, { exact: true }).first().waitFor({ timeout: 20_000 })
  if (esperado.confirmar) {
    await confirmarSiValidada(page)
    for (const need of esperado.contieneConfirmacion ?? []) {
      if (!(await page.locator('#contenido, main').first().innerText()).includes(need)) {
        throw new Error(`Falta tras confirmar: «${need}»`)
      }
    }
  }
  if (esperado.incidencias) {
    await page.getByRole('heading', { name: 'Incidencias' }).waitFor({ timeout: 10_000 })
  }
  const texto = await page.locator('#contenido, main').first().innerText()
  for (const need of esperado.contiene) {
    if (!texto.includes(need)) {
      throw new Error(`Falta texto esperado «${need}» en pantalla`)
    }
  }
  return texto
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

try {
  await login(page)
  await flujoNomina(page, 'nomina_valida_demo.xlsx', {
    badge: 'Nómina validada',
    confirmar: true,
    contiene: ['15.000', 'VALIDA'],
    contieneConfirmacion: ['Pendiente de conciliación'],
  })

  await page.getByRole('button', { name: 'Previsualizar conciliación' }).waitFor({ timeout: 5000 }).catch(() => {})
  if (await page.getByRole('button', { name: 'Previsualizar conciliación' }).isVisible()) {
    await page.evaluate(async () => {
      const token = localStorage.getItem('bienestar_token')
      const headers = {
        Authorization: `Bearer ${token}`,
        Accept: 'application/json',
        'Content-Type': 'application/json',
      }
      const periodo = await fetch('/api/directorio/aportes/periodos/2025-11', { headers })
      const { data } = await periodo.json()
      let v = data.periodo_version_vigente
      await fetch('/api/directorio/aportes/periodos/2025-11/bases', {
        method: 'POST',
        headers: { ...headers, 'Idempotency-Key': 'e2e-base' },
        body: JSON.stringify({
          version_esperada: v,
          fuente_ref: 'PERALILLO_RRHH_BASE_SYNTH',
          documento_id: 9300,
        }),
      })
      const p2 = await fetch('/api/directorio/aportes/periodos/2025-11', { headers })
      v = (await p2.json()).data.periodo_version_vigente
      await fetch('/api/directorio/aportes/periodos/2025-11/abonos', {
        method: 'POST',
        headers: { ...headers, 'Idempotency-Key': 'e2e-abono' },
        body: JSON.stringify({
          version_esperada: v,
          documento_id: 5300,
          cuenta_id: 1,
          medio: 'TRANSFERENCIA',
          fecha_efectiva: '2025-11-28',
          monto_clp: 15000,
          referencia: 'E2E-ABONO-15000',
        }),
      })
    })
    await page.getByRole('button', { name: 'Previsualizar conciliación' }).click()
    await page.getByText('Resultado propuesto:').waitFor({ timeout: 15_000 })
    await page.getByRole('button', { name: 'Confirmar conciliación' }).click()
    await page.getByText('Conciliación confirmada', { timeout: 15_000 }).waitFor()
  }

  await flujoNomina(page, 'nomina_run_duplicado_demo.xlsx', {
    badge: 'Cargada',
    incidencias: true,
    contiene: ['RUN_DUPLICADO', 'D', 'duplicado', 'Sí'],
  })
  console.log('E2E_APORTES_OK')
} finally {
  await browser.close()
}