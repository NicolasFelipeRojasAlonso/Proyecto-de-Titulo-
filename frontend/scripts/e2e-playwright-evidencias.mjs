import { dirname, join, resolve } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const base =
  process.env.PLAYWRIGHT_PACKAGE_ROOT ??
  join(root, 'docs/evidencias-ea2/node_modules/playwright')

const entry = pathToFileURL(join(base, 'index.js')).href
const playwright = await import(entry)

export const { chromium, firefox, webkit } = playwright