#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 ]]; then
  echo "Uso: $0 /ruta/carpeta-instalada" >&2
  exit 2
fi

DEST="$1"
API_PORT="${VERIFY_ENTREGA_API_PORT:-8015}"

if [[ ! -f "$DEST/backend/scripts/verify_demo_municipal_reportes.php" ]]; then
  echo "No parece instalación municipal: falta backend/scripts/verify_demo_municipal_reportes.php" >&2
  exit 1
fi

cd "$DEST/backend"
php scripts/prepare_demo_municipal_sqlite.php

php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite "$API_PORT" &
PID=$!
trap 'kill $PID 2>/dev/null || true' EXIT
sleep 2

VERIFY_API_BASE="http://127.0.0.1:${API_PORT}" php scripts/verify_demo_municipal_reportes.php

cd "$DEST/frontend"
npm run build --silent 2>&1 | tail -2

echo "VERIFICAR_ENTREGA_MUNICIPAL_OK destino=$DEST api_port=$API_PORT"