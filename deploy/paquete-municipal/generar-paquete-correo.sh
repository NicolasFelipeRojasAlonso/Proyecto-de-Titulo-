#!/usr/bin/env bash
set -euo pipefail

SRC="$(cd "$(dirname "$0")/../.." && pwd)"
DIST="$(dirname "$0")/dist"
HASH="$(git -C "$SRC" rev-parse HEAD 2>/dev/null || echo unknown)"
STAMP="$(date -u +%Y%m%d)"
ARCHIVO="peralillo-bienestar-entrega-${STAMP}-${HASH:0:12}.tar.gz"

mkdir -p "$DIST"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

MANIFIESTO="$TMP/MANIFIESTO_ENTREGA.txt"
{
  echo "Portal Comité de Bienestar — Municipalidad de Peralillo"
  echo "Paquete entrega demo (piloto local, datos ficticios)"
  echo "git_ref=$HASH"
  echo "fecha_utc=$(date -u -Iseconds)"
  echo ""
  echo "Leer primero: deploy/paquete-municipal/INSTRUCTIVO_DEMO_MUNICIPAL.md"
  echo "              docs/ENTREGA_MUNICIPAL_PERALILLO.md"
  echo ""
  echo "Instalar: ./deploy/paquete-municipal/instalar-demo-limpia.sh /ruta/destino"
  echo "Verificar: ./deploy/paquete-municipal/verificar-entrega-municipal.sh /ruta/destino"
} >"$MANIFIESTO"

rsync -a \
  --exclude '.git' \
  --exclude 'backend/vendor' \
  --exclude 'frontend/node_modules' \
  --exclude 'backend/database/*.sqlite' \
  --exclude 'backend/database/.env' \
  --exclude 'frontend/dist' \
  --exclude 'deploy/paquete-municipal/dist' \
  --exclude 'frontend/.env.local' \
  --exclude 'frontend/.env.development.local' \
  "$SRC/" "$TMP/peralillo-bienestar/"

cp "$MANIFIESTO" "$TMP/peralillo-bienestar/MANIFIESTO_ENTREGA.txt"

tar -C "$TMP" -czf "$DIST/$ARCHIVO" peralillo-bienestar

( cd "$DIST" && sha256sum "$ARCHIVO" >"$ARCHIVO.sha256" )

echo "GENERAR_PAQUETE_CORREO_OK archivo=$DIST/$ARCHIVO checksum=$DIST/$ARCHIVO.sha256 git_ref=$HASH bytes=$(wc -c <"$DIST/$ARCHIVO")"