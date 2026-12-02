import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '../..')
const meta = JSON.parse(readFileSync(join(root, 'backend/database/.e2e_m04_int04_subsanacion_meta.json'), 'utf8'))
const apiBase = process.env.E2E_API_BASE ?? 'http://127.0.0.1:8001'

async function login(page, email, password, redirect) {
  await page.goto(`http://127.0.0.1:5173/login?redirect=${encodeURIComponent(redirect)}`)
  await page.getByLabel('Correo').fill(email)
  await page.getByLabel('Contraseña').fill(password)
  await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/auth/login') && r.ok()),
    page.getByRole('button', { name: 'Ingresar' }).click(),
  ])
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()

  await login(page, meta.elena_email, meta.elena_password, `/socio/solicitudes/${meta.folio}/subsanar`)
  await page.waitForURL(new RegExp(`/socio/solicitudes/${meta.folio}/subsanar`), { timeout: 20_000 })

  const tokenSocio = await page.evaluate(() => localStorage.getItem('bienestar_token'))

  const lista = await page.request.get(`${apiBase}/api/socio/solicitudes`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${tokenSocio}` },
  })
  const fila = (await lista.json()).find?.((r) => r.id === meta.folio) ?? (await lista.json()).data?.find((r) => r.id === meta.folio)
  if (!fila || fila.estado !== 'pagada') {
    throw new Error(`estado_esperado_pagada=${fila?.estado}`)
  }
  const reenviada = (fila.timeline ?? []).some((t) => String(t.titulo).toLowerCase() === 'reenviada')
  if (!reenviada) throw new Error('falta_historial_reenviada')

  const resumen = await page.request.get(`${apiBase}/api/socio/cartola/resumen?anio=${meta.anio}`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${tokenSocio}` },
  })
  const salud = (await resumen.json()).data?.salud ?? {}
  if (salud.reservado_clp !== meta.reservado_esperado) throw new Error(`reservado=${salud.reservado_clp}`)
  if (salud.consumo_neto_clp !== meta.consumo_esperado) throw new Error(`consumo=${salud.consumo_neto_clp}`)
  if (salud.disponible_clp !== meta.disponible_esperado) throw new Error(`disponible=${salud.disponible_clp}`)

  await page.goto('http://127.0.0.1:5173/socio/solicitudes', { waitUntil: 'networkidle' })
  await page.getByText(meta.folio).first().waitFor({ timeout: 10_000 })

  console.log(
    `E2E_M04_INT04_SUBSANACION_OK folio=${meta.folio} consumo=${salud.consumo_neto_clp} disponible=${salud.disponible_clp}`,
  )
  await page.close()
} finally {
  await browser.close()
}