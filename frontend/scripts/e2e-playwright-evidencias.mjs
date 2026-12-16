import { createRequire } from 'node:module'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const evidenciasRoot =
  process.env.PLAYWRIGHT_EVIDENCIAS_ROOT ?? join(root, 'docs/evidencias-ea2')

/** Resolución anclada al package.json de evidencias-ea2 (mismo árbol que `playwright install`). */
const require = createRequire(join(evidenciasRoot, 'package.json'))
const playwright = require('playwright')

export const { chromium, firefox, webkit } = playwright

export function assertChromiumLaunchable() {
  if (typeof chromium?.launch !== 'function') {
    throw new Error(
      `PLAYWRIGHT_INVALID: chromium.launch no es función (evidencias-ea2 en ${evidenciasRoot})`,
    )
  }
}

assertChromiumLaunchable()