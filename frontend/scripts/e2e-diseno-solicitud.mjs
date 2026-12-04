/** Requires the synthetic M05 catalog seed. Creates and observes one test reimbursement. */
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { join } from 'node:path'
import { chromium } from './e2e-playwright-evidencias.mjs'

const base = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const output = process.env.E2E_UI_OUTPUT ?? '/tmp/peralillo-ui-evidence'
await mkdir(output, { recursive: true })
const browser = await chromium.launch({ headless: true })

async function login(page, role) {
  await page.goto(`${base}/login`)
  await page.getByLabel('Correo').fill(role === 'socio' ? 'elena.vargas@ejemplo.cl' : 'directorio@peralillo.demo')
  await page.getByLabel('Contraseña').fill(role === 'socio' ? 'socio123' : 'directorio123')
  await page.getByRole('button', { name: 'Ingresar', exact: true }).click()
  await page.waitForURL(`**/${role}`)
}

async function contained(page, dialog, name, width) {
  const bounds = await dialog.boundingBox()
  assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width + 1, `${name}: horizontal bounds`)
  assert.ok(bounds.y >= 0 && bounds.y + bounds.height <= 901, `${name}: vertical bounds`)
  assert.ok(await dialog.evaluate(el => el.contains(document.activeElement)), `${name}: initial focus`)
  const controls = dialog.locator('input:visible, select:visible, textarea:visible, button:enabled:visible')
  await controls.first().focus()
  await page.keyboard.press('Shift+Tab')
  assert.ok(await controls.last().evaluate(el => el === document.activeElement), `${name}: reverse tab`)
  await page.keyboard.press('Tab')
  assert.ok(await controls.first().evaluate(el => el === document.activeElement), `${name}: tab cycle`)
  assert.ok(await controls.first().evaluate(el => getComputedStyle(el).outlineStyle !== 'none'), `${name}: visible focus`)
  await page.screenshot({ path: join(output, `${name}-${width}.png`) })
}

try {
  const socioContext = await browser.newContext({ viewport: { width: 360, height: 900 } })
  const socio = await socioContext.newPage()
  await login(socio, 'socio')
  await socio.goto(`${base}/socio/reembolsos`)
  await socio.locator('.loading-state').waitFor({ state: 'hidden' })
  await socio.getByLabel('Monto pagado').fill('12000')
  const id = Date.now()
  await socio.locator('input[type=file]').setInputFiles(['receta', 'boleta'].map(name => ({
    name: `${name}-${id}.pdf`, mimeType: 'application/pdf',
    buffer: Buffer.from(`%PDF-1.4\n1 0 obj\n<< /Title (${name}-${id}) >>\nendobj\ntrailer\n<<>>\n%%EOF\n`),
  })))
  await socio.getByLabel('Declaro que los antecedentes y documentos presentados son auténticos.').check()
  await socio.getByRole('button', { name: 'Enviar solicitud', exact: true }).click()
  const heading = socio.getByRole('heading', { name: /^Solicitud #/ })
  await heading.waitFor()
  const folio = (await heading.innerText()).replace('Solicitud #', '').trim()

  const dirContext = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const dir = await dirContext.newPage()
  await login(dir, 'directorio')
  await dir.goto(`${base}/directorio/solicitudes/${folio}`)
  const trigger = dir.getByRole('button', { name: 'Devolver', exact: true })
  await trigger.waitFor()
  for (const width of [360, 768, 1440]) {
    await dir.setViewportSize({ width, height: 900 })
    await trigger.click()
    const dialog = dir.getByRole('dialog', { name: 'Devolver con observaciones' })
    await contained(dir, dialog, 'revision-modal', width)
    await dialog.getByLabel('Observación').fill('Corta')
    await dialog.getByRole('button', { name: 'Devolver', exact: true }).click()
    await dialog.getByRole('alert').waitFor()
    assert.equal(await dialog.getByLabel('Observación').inputValue(), 'Corta', 'validation keeps input')
    await dir.keyboard.press('Escape')
    await dialog.waitFor({ state: 'hidden' })
    assert.ok(await trigger.evaluate(el => el === document.activeElement), 'modal restores trigger')
  }
  await trigger.click()
  const dialog = dir.getByRole('dialog', { name: 'Devolver con observaciones' })
  await dialog.getByLabel('Observación').fill('Adjunte una boleta legible para revisar su solicitud.')
  await dialog.getByRole('button', { name: 'Devolver', exact: true }).click()
  await dir.getByText('La solicitud quedó observada.', { exact: true }).waitFor()
  await socio.goto(`${base}/socio/solicitudes`)
  const record = socio.locator('.record').filter({ hasText: folio })
  await record.getByText('Observada', { exact: true }).waitFor()
  await record.getByRole('link', { name: /Subsanar/ }).waitFor()

  await dir.goto(`${base}/directorio`)
  await dir.locator('.table-wrap tbody tr').filter({ has: dir.locator(`a[href="/directorio/solicitudes/${folio}"]`) }).getByText('Observada', { exact: true }).waitFor()

  // Native dialogs use the same focus contract and retain all role restrictions.
  await dir.goto(`${base}/directorio/usuarios`)
  for (const width of [360, 768, 1440]) {
    await dir.setViewportSize({ width, height: 900 })
    const reserve = dir.getByTestId('accion-reservar').first()
    await reserve.click()
    const native = dir.getByTestId('modal-asignar')
    await contained(dir, native, 'cupo-modal', width)
    await dir.keyboard.press('Escape')
    await native.waitFor({ state: 'hidden' })
    assert.ok(await reserve.evaluate(el => el === document.activeElement), 'native dialog restores trigger')
  }
  console.log(`E2E_DISENO_SOLICITUD_OK folio=${folio} socio_envio=ok directorio_observacion=ok validation_retains_values=ok modals=360,768,1440`)
} finally {
  await browser.close()
}
