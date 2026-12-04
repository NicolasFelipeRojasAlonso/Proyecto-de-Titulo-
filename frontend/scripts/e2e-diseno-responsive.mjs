/** Run against an isolated backend seeded with prepare_e2e_m05_ben01_catalogo.php.
 * E2E_WEB_BASE and E2E_UI_OUTPUT select the local server and evidence directory.
 * Uses real API responses; does not prepare or replace any database.
 */
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { join } from 'node:path'
import { chromium } from './e2e-playwright-evidencias.mjs'

const base = process.env.E2E_WEB_BASE ?? 'http://127.0.0.1:5173'
const output = process.env.E2E_UI_OUTPUT ?? '/tmp/peralillo-ui-evidence'
await mkdir(output, { recursive: true })
const browser = await chromium.launch({ headless: true })
const failures = []
const pagesChecked = []
const runtimeErrors = []

async function settle(page) {
  await page.waitForLoadState('networkidle')
  await page.locator('.loading-state').first().waitFor({ state: 'hidden', timeout: 15000 })
  await page.evaluate(() => document.fonts.ready)
}

async function inspect(page, name, width) {
  await settle(page)
  const dimensions = await page.evaluate(() => ({ viewport: innerWidth, content: document.documentElement.scrollWidth }))
  if (dimensions.content > dimensions.viewport + 1) failures.push(`${name}@${width}: overflow ${JSON.stringify(dimensions)}`)
  for (const region of await page.locator('.table-wrap:visible').all()) {
    assert.equal(await region.getAttribute('tabindex'), '0', `${name}: table keyboard access`)
    if (await region.evaluate(el => el.scrollWidth > el.clientWidth)) {
      await region.focus()
      await page.keyboard.press('ArrowRight')
      await page.waitForTimeout(120)
      assert.ok(await region.evaluate(el => el.scrollLeft > 0), `${name}: table does not scroll with keyboard`)
      await region.evaluate(el => { el.scrollLeft = 0 })
    }
  }
  await page.screenshot({ path: join(output, `${name}-${width}.png`), fullPage: true })
  pagesChecked.push(`${name}@${width}`)
}

async function menu(page, width) {
  const trigger = page.getByRole('button', { name: 'Abrir menú', exact: true })
  if (width === 360) {
    assert.equal(await page.locator('.sidebar').getAttribute('inert'), '')
    await trigger.focus()
    await page.keyboard.press('Enter')
    await page.waitForFunction(() => document.activeElement?.closest('.sidebar'))
    const close = page.locator('.sidebar').getByRole('button', { name: 'Cerrar menú' })
    await close.focus()
    await page.keyboard.press('Shift+Tab')
    assert.ok(await page.locator('.sidebar .nav-link').last().evaluate(el => el === document.activeElement), 'menu reverse focus trap')
    await page.keyboard.press('Tab')
    assert.ok(await close.evaluate(el => el === document.activeElement), 'menu forward focus trap')
    await page.keyboard.press('Escape')
    assert.ok(await trigger.evaluate(el => el === document.activeElement), 'menu restores trigger')
    await trigger.press('Enter')
    const first = page.locator('.sidebar .nav-link').first()
    await first.focus()
    await page.keyboard.press('Enter')
    // Click the current page too: the drawer must close even without a route change.
    await page.locator('.sidebar[inert]').waitFor({ state: 'attached' })
  } else if (width === 768) {
    await trigger.focus()
    await page.keyboard.press('Enter')
    assert.equal(await page.locator('.sidebar--compacto').count(), 0)
    await page.getByRole('button', { name: 'Cerrar menú', exact: true }).press('Enter')
    assert.equal(await page.locator('.sidebar--compacto').count(), 1)
  }
}

try {
  const loginContext = await browser.newContext()
  const loginPage = await loginContext.newPage()
  for (const width of [360, 768, 1440]) {
    await loginPage.setViewportSize({ width, height: 900 })
    await loginPage.goto(`${base}/login`)
    await inspect(loginPage, 'login', width)
  }
  await loginPage.getByLabel('Correo').fill('invalid.ui@example.test')
  await loginPage.getByLabel('Contraseña').fill('invalid-password')
  await loginPage.getByRole('button', { name: 'Ingresar', exact: true }).click()
  await loginPage.getByRole('alert').waitFor()
  assert.equal(await loginPage.getByLabel('Correo').inputValue(), 'invalid.ui@example.test')
  assert.equal(await loginPage.getByLabel('Contraseña').inputValue(), 'invalid-password')
  await loginContext.close()

  for (const role of ['socio', 'directorio']) {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
    const page = await ctx.newPage()
    page.on('pageerror', error => runtimeErrors.push(error.message))
    await page.goto(`${base}/login`)
    await page.getByLabel('Correo').fill(role === 'socio' ? 'elena.vargas@ejemplo.cl' : 'directorio@peralillo.demo')
    await page.getByLabel('Contraseña').fill(role === 'socio' ? 'socio123' : 'directorio123')
    await page.getByRole('button', { name: 'Ingresar', exact: true }).click()
    await page.waitForURL(`**/${role}`)
    await settle(page)
    const paths = role === 'socio'
      ? ['/socio', '/socio/solicitudes', '/socio/perfil', '/socio/cartola', '/socio/beneficios', '/socio/cargas', '/socio/reembolsos']
      : ['/directorio', '/directorio/solicitudes', '/directorio/socios', '/directorio/beneficios', '/directorio/aportes', '/directorio/finanzas', '/directorio/incorporaciones', '/directorio/usuarios']
    for (const width of [360, 768, 1440]) {
      await page.setViewportSize({ width, height: 900 })
      await page.waitForFunction((w) => {
        const sidebar = document.querySelector('.sidebar')
        return w === 768 ? sidebar?.classList.contains('sidebar--compacto') : !sidebar?.classList.contains('sidebar--compacto')
      }, width)
      await menu(page, width)
      for (const path of paths) {
        await page.goto(base + path)
        await inspect(page, path.slice(1).replaceAll('/', '-'), width)
        if (path === '/directorio/socios') {
          const ficha = page.locator('main a[href^="/directorio/socios/"]:visible').first()
          await ficha.click()
          await inspect(page, 'directorio-ficha', width)
        }
      }
    }
    await page.getByTestId('app-salir').click()
    await page.waitForURL('**/login')
    await ctx.close()
  }
  assert.deepEqual(runtimeErrors, [], 'browser runtime errors')
  assert.deepEqual(failures, [], 'responsive overflow')
  console.log(`E2E_DISENO_RESPONSIVE_OK screens=${pagesChecked.length} widths=360,768,1440 login_error_retains_values=ok menu_keyboard=ok table_scroll=ok logout=ok`)
} finally {
  await browser.close()
}
