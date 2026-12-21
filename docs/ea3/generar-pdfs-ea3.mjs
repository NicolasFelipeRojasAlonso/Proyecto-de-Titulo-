#!/usr/bin/env node
/**
 * Genera PDFs EA3 desde HTML local (Playwright).
 * Ejecutar desde docs/evidencias-ea2: node ../ea3/generar-pdfs-ea3.mjs
 */
import { chromium } from 'playwright'
import { dirname, join } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))

async function htmlToPdf(browser, htmlName, pdfName, extra = {}) {
  const htmlPath = join(here, htmlName)
  const pdfPath = join(here, pdfName)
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
  await htmlToPdf(browser, 'manual-usuario-ea3.html', 'Manual_Usuario_EA3_Peralillo.pdf')
  await htmlToPdf(browser, 'informe-ejecutivo-ea3.html', 'Informe_Ejecutivo_EA3_Peralillo.pdf')
} finally {
  await browser.close()
}