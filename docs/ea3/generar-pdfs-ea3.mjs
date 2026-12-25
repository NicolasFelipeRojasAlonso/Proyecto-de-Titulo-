#!/usr/bin/env node
/**
 * Genera PDFs EA3 desde HTML local (Playwright).
 * Ejecutar desde docs/ea3: node generar-pdfs-ea3.mjs
 */
import { chromium } from 'playwright'
import { dirname, join } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const manualDir = join(here, 'manual-usuario')
const informeDir = join(here, 'informe')

async function htmlToPdf(browser, htmlPath, pdfPath, extra = {}) {
  const page = await browser.newPage()
  try {
    await page.goto(pathToFileURL(htmlPath).href, { waitUntil: 'networkidle' })
    await page.waitForTimeout(500)
    await page.pdf({
      path: pdfPath,
      format: 'A4',
      printBackground: true,
      margin: { top: '12mm', bottom: '12mm', left: '12mm', right: '12mm' },
      ...extra,
    })
    console.log('PDF_OK', pdfPath)
    return pdfPath
  } finally {
    await page.close()
  }
}

const browser = await chromium.launch({ headless: true })
try {
  await htmlToPdf(
    browser,
    join(manualDir, 'manual-usuario-ea3.html'),
    join(manualDir, 'Manual_Usuario_EA3_Peralillo.pdf'),
  )
  await htmlToPdf(
    browser,
    join(informeDir, 'informe-ejecutivo-ea3.html'),
    join(informeDir, 'Informe_Ejecutivo_EA3_Peralillo.pdf'),
  )
} finally {
  await browser.close()
}