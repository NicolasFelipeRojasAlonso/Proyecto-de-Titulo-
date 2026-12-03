#!/usr/bin/env bash
# Ejecutar en terminal LOCAL de Ubuntu (fuera del cgroup app-cursor-* saturado).
# Puertos alternativos si 8001/5173 están ocupados:
#   E2E_API_PORT=18081 E2E_WEB_PORT=15173 bash scripts/run_m03_verificacion_local.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND="$ROOT/backend"
FRONTEND="$ROOT/frontend"
PLAYWRIGHT_ROOT="$ROOT/docs/evidencias-ea2"
LOG_DIR="$ROOT/backend/storage/logs"
mkdir -p "$LOG_DIR"
EVIDENCE="$LOG_DIR/m03_verificacion_evidencia.txt"
exec > >(tee -a "$EVIDENCE") 2>&1

E2E_API_PORT="${E2E_API_PORT:-18081}"
E2E_WEB_PORT="${E2E_WEB_PORT:-15173}"
export E2E_API_BASE="http://127.0.0.1:${E2E_API_PORT}"
export E2E_WEB_BASE="http://127.0.0.1:${E2E_WEB_PORT}"

SERVE_PID=""
VITE_PID=""

port_listening() {
  local port=$1
  if command -v ss >/dev/null 2>&1; then
    ss -ltn 2>/dev/null | grep -q ":${port} "
    return $?
  fi
  if command -v nc >/dev/null 2>&1; then
    nc -z 127.0.0.1 "$port" 2>/dev/null
    return $?
  fi
  return 1
}

require_port_free() {
  local port=$1 label=$2
  if port_listening "$port"; then
    echo "Puerto ${label} (${port}) ocupado. Cierre el proceso que lo usa o exporte otro puerto, por ejemplo:" >&2
    echo "  E2E_API_PORT=18091 E2E_WEB_PORT=15183 bash scripts/run_m03_verificacion_local.sh" >&2
    exit 1
  fi
}

wait_tcp() {
  local port=$1
  local label=$2
  local max=${3:-90}
  local i=0
  while (( i < max )); do
    if (echo >/dev/tcp/127.0.0.1/"$port") 2>/dev/null; then
      echo "${label}_READY port=${port}"
      return 0
    fi
    sleep 1
    ((i++)) || true
  done
  echo "${label}_FAIL: puerto ${port} no escucha en ${max}s" >&2
  return 1
}

start_api() {
  require_port_free "$E2E_API_PORT" "API"
  (cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH="${M03_PV06_RECTIFICACION_RUN_SYNTH:-0}" \
    php scripts/serve_e2e_sqlite.php database/database.sqlite "$E2E_API_PORT") &
  SERVE_PID=$!
  wait_tcp "$E2E_API_PORT" "API" 60
}

start_vite() {
  require_port_free "$E2E_WEB_PORT" "Vite"
  (cd "$FRONTEND" && VITE_DEV_API_TARGET="${E2E_API_BASE}" npm run dev -- --host 127.0.0.1 --port "$E2E_WEB_PORT" --strictPort) &
  VITE_PID=$!
  wait_tcp "$E2E_WEB_PORT" "VITE" 90
  if ! curl -sf -o /dev/null "${E2E_WEB_BASE}/"; then
    echo "VITE_WARN: HTTP a ${E2E_WEB_BASE}/ aún no responde; se reintenta 5s" >&2
    sleep 5
    curl -sf -o /dev/null "${E2E_WEB_BASE}/" || {
      echo "VITE_FAIL: front no responde en ${E2E_WEB_BASE}" >&2
      exit 1
    }
  fi
}

cleanup() {
  if [[ -n "$VITE_PID" ]] && kill -0 "$VITE_PID" 2>/dev/null; then
    kill "$VITE_PID" 2>/dev/null || true
    wait "$VITE_PID" 2>/dev/null || true
  fi
  if [[ -n "$SERVE_PID" ]] && kill -0 "$SERVE_PID" 2>/dev/null; then
    kill "$SERVE_PID" 2>/dev/null || true
    wait "$SERVE_PID" 2>/dev/null || true
  fi
  VITE_PID=""
  SERVE_PID=""
}
trap cleanup EXIT

ensure_playwright_chromium() {
  if [[ ! -d "$PLAYWRIGHT_ROOT/node_modules/playwright" ]]; then
  (cd "$PLAYWRIGHT_ROOT" && npm install)
  fi
  echo "=== Playwright (evidencias-ea2 ^1.65) — instalación Chromium ==="
  (cd "$PLAYWRIGHT_ROOT" && npx playwright install chromium)
  export NODE_PATH="$PLAYWRIGHT_ROOT/node_modules${NODE_PATH:+:$NODE_PATH}"
}

echo "=== M03 verificación $(date -Iseconds) api_port=${E2E_API_PORT} web_port=${E2E_WEB_PORT} ==="
echo "=== cgroup self ==="
cat /proc/self/cgroup
echo "ulimit -u: $(ulimit -u)"
free -h | head -3

echo "=== 1) PHPUnit ==="
(cd "$BACKEND" && php vendor/bin/phpunit)
echo "PHPUNIT_OK"

echo "=== 2) npm build ==="
(cd "$FRONTEND" && npm run build)
shopt -s nullglob
bundle_files=("$FRONTEND/dist/assets/index-"*.js)
shopt -u nullglob
bundle_path=""
if ((${#bundle_files[@]} == 1)); then
  bundle_path="${bundle_files[0]}"
elif ((${#bundle_files[@]} > 1)) && [[ -f "$FRONTEND/dist/index.html" ]]; then
  ref=$(grep -oE 'assets/index-[^"]+\.js' "$FRONTEND/dist/index.html" | head -1 || true)
  if [[ -n "$ref" ]]; then
    bundle_path="$FRONTEND/dist/$ref"
  else
    bundle_path="${bundle_files[0]}"
  fi
elif ((${#bundle_files[@]} > 0)); then
  bundle_path="${bundle_files[0]}"
fi
if [[ -z "$bundle_path" ]]; then
  echo "BUILD_FAIL: no se encontró dist/assets/index-*.js" >&2
  exit 1
fi
BUILT="${bundle_path##*/}"
echo "BUILD_OK hash=$BUILT"

echo "=== 3) VIG-04 dual ==="
(cd "$BACKEND" && php scripts/verify_m03_alta_concurrente_dual.php)

ensure_playwright_chromium

echo "=== 4) Prepare rectificación ==="
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH=1 php scripts/prepare_e2e_m03_rectificacion_run.php)

export M03_PV06_RECTIFICACION_RUN_SYNTH=1
start_api
start_vite

echo "=== 5) E2E rectificación RUN ==="
(cd "$FRONTEND" && M05_E2E_SKIP_PREPARE=1 \
  E2E_API_BASE="$E2E_API_BASE" E2E_WEB_BASE="$E2E_WEB_BASE" \
  NODE_PATH="$PLAYWRIGHT_ROOT/node_modules" \
  node scripts/e2e-m03-rectificacion-run-ui.mjs)

echo "=== 6) E2E baja/reactivación (prepare vigencia) ==="
cleanup
trap - EXIT
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php)
trap cleanup EXIT
unset M03_PV06_RECTIFICACION_RUN_SYNTH
start_api

(cd "$FRONTEND" && M05_E2E_SKIP_PREPARE=1 \
  E2E_API_BASE="$E2E_API_BASE" \
  NODE_PATH="$PLAYWRIGHT_ROOT/node_modules" \
  node scripts/e2e-m03-vigencia-baja-reactivacion.mjs)

echo "=== M03_VERIFICACION_COMPLETA_OK ports api=${E2E_API_PORT} web=${E2E_WEB_PORT} ==="