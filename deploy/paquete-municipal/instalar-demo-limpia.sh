#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 ]]; then
  echo "Uso: $0 /ruta/carpeta-limpia" >&2
  exit 2
fi

DEST="$1"
SRC="$(cd "$(dirname "$0")/../.." && pwd)"

if [[ -e "$DEST" ]] && [[ -n "$(ls -A "$DEST" 2>/dev/null || true)" ]]; then
  echo "El destino debe estar vacío: $DEST" >&2
  exit 1
fi

mkdir -p "$DEST"
rsync -a --exclude '.git' --exclude 'backend/vendor' --exclude 'frontend/node_modules' \
  --exclude 'backend/database/*.sqlite' --exclude 'backend/database/.env' \
  --exclude 'frontend/dist' --exclude 'frontend/.env.local' \
  "$SRC/" "$DEST/"

cat >"$DEST/frontend/.env.development.local" <<'EOF'
VITE_DEV_API_TARGET=http://127.0.0.1:8010
EOF

cd "$DEST/backend"
composer install --no-interaction --prefer-dist --ignore-platform-reqs

cd "$DEST/frontend"
npm ci

if [[ -f "$DEST/docs/evidencias-ea2/package.json" ]]; then
  cd "$DEST/docs/evidencias-ea2"
  npm ci --ignore-platform-reqs 2>/dev/null || npm install --ignore-platform-reqs
fi

cd "$DEST/backend"
export DEMO_MUNICIPAL_GIT_REF="$(git -C "$SRC" rev-parse HEAD 2>/dev/null || echo unknown)"
php scripts/prepare_demo_municipal_sqlite.php

echo "INSTALAR_DEMO_LIMPIA_OK destino=$DEST"
echo "Siguiente: INSTRUCTIVO en deploy/paquete-municipal/INSTRUCTIVO_DEMO_MUNICIPAL.md"