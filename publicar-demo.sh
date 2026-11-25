#!/usr/bin/env bash
# Demo pública en Vercel (Preview). Ejecutar una vez; el navegador abrirá el login de Vercel.
set -euo pipefail
cd "$(dirname "$0")"
npm run build
echo ""
echo "→ Si es la primera vez, inicia sesión en Vercel cuando se abra el navegador."
npx vercel deploy --yes
echo ""
echo "Listo. Vuelve a ejecutar este script cuando quieras actualizar la demo."
echo "Para URL de producción estable: npx vercel --prod"
