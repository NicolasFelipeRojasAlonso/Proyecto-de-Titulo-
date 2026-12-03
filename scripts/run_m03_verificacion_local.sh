#!/usr/bin/env bash
# Ejecutar en terminal LOCAL de Ubuntu (fuera del cgroup app-cursor-* saturado).
# Puertos alternativos si 8001/5173 están ocupados:
#   E2E_API_PORT=18081 E2E_WEB_PORT=15173 bash scripts/run_m03_verificacion_local.sh
# Solo arranque API+Vite + curl (sin PHPUnit):
#   E2E_API_PORT=18091 E2E_WEB_PORT=15183 bash scripts/run_m03_verificacion_local.sh --smoke-e2e-stack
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
export PLAYWRIGHT_EVIDENCIAS_ROOT="$PLAYWRIGHT_ROOT"

SERVE_PID=""
VITE_PID=""
API_LOG=""
VITE_LOG=""

port_listening() {
  local port=$1
  if command -v ss >/dev/null 2>&1; then
    ss -ltn "sport = :${port}" 2>/dev/null | grep -q LISTEN
    return $?
  fi
  if command -v nc >/dev/null 2>&1; then
    nc -z 127.0.0.1 "$port" 2>/dev/null
    return $?
  fi
  return 1
}

log_port_listeners() {
  local port=$1
  echo "PORT_LISTENERS port=${port}" >&2
  if command -v ss >/dev/null 2>&1; then
    ss -ltnp "sport = :${port}" 2>/dev/null >&2 || ss -ltn "sport = :${port}" 2>/dev/null >&2 || echo "(ss: sin listeners)" >&2
  elif command -v lsof >/dev/null 2>&1; then
    lsof -iTCP:"${port}" -sTCP:LISTEN 2>/dev/null >&2 || echo "(lsof: sin listeners)" >&2
  else
    echo "(sin ss/lsof)" >&2
  fi
}

# Probe HTTP sin proxy del entorno (evita VITE_FAIL con http_proxy en localhost).
# Imprime: CURL_PROBE url=… curl_exit=… http=… stderr=…
# Códigos de retorno: 0 si curl exit 0 y HTTP 2xx/3xx; 1 en caso contrario.
curl_probe_url() {
  local url=$1
  local err_body http code
  err_body=$(mktemp)
  set +e
  http=$(curl --noproxy '*' --connect-timeout 2 --max-time 5 -sS -o /dev/null -w '%{http_code}' "$url" 2>"$err_body")
  local curl_exit=$?
  set -e
  code="${http:-000}"
  local err
  err=$(tr '\n' ' ' <"$err_body" | sed 's/  */ /g')
  rm -f "$err_body"
  echo "CURL_PROBE url=${url} curl_exit=${curl_exit} http=${code} stderr=${err:-∅}"
  if (( curl_exit == 0 )) && [[ "$code" =~ ^[23][0-9][0-9]$ ]]; then
    return 0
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

show_log_tail() {
  local label=$1 file=$2
  echo "=== ${label} (últimas 120 líneas de ${file}) ===" >&2
  if [[ -f "$file" ]]; then
    tail -n 120 "$file" >&2
  else
    echo "(sin archivo de log)" >&2
  fi
}

wait_api_ready() {
  local pid=$1
  local port=$2
  local log=$3
  local max=${4:-90}
  local i=0
  while (( i < max )); do
    if ! kill -0 "$pid" 2>/dev/null; then
      echo "API_DIED pid=${pid}" >&2
      show_log_tail "API" "$log"
      return 1
    fi
    if port_listening "$port"; then
      local api_url="http://127.0.0.1:${port}/"
      if curl_probe_url "$api_url" >/dev/null; then
        echo "API_READY port=${port} pid=${pid} url=${api_url}"
        curl_probe_url "$api_url"
        return 0
      fi
      if grep -q 'Server running' "$log" 2>/dev/null; then
        echo "API_READY port=${port} pid=${pid} log=Server_running"
        curl_probe_url "$api_url" || true
        return 0
      fi
    fi
    sleep 1
    ((i++)) || true
  done
  echo "API_FAIL: sin HTTP en ${max}s port=${port}" >&2
  show_log_tail "API" "$log"
  return 1
}

wait_vite_ready() {
  local pid=$1
  local port=$2
  local log=$3
  local max=${4:-120}
  local vite_url="http://127.0.0.1:${port}/"
  local i=0
  local logged_probe=0
  while (( i < max )); do
    if ! kill -0 "$pid" 2>/dev/null; then
      echo "VITE_DIED pid=${pid}" >&2
      log_port_listeners "$port"
      curl_probe_url "$vite_url" || true
      show_log_tail "Vite" "$log"
      return 1
    fi
  local vite_log_ready=0
  if [[ -f "$log" ]] && grep -qE 'ready in [0-9]+ ms' "$log" 2>/dev/null; then
    vite_log_ready=1
  fi
  local listen=0
  if port_listening "$port"; then
    listen=1
  fi
  if (( vite_log_ready == 1 && logged_probe == 0 )); then
    logged_probe=1
    echo "VITE_DIAG log=ready pid=${pid} listen=${listen}" >&2
    log_port_listeners "$port"
    curl_probe_url "$vite_url" || true
  fi
    if (( listen == 1 )) && curl_probe_url "$vite_url"; then
      echo "VITE_READY port=${port} pid=${pid} url=${vite_url}"
      log_port_listeners "$port"
      return 0
    fi
    sleep 1
    ((i++)) || true
  done
  echo "VITE_FAIL: sin HTTP 2xx/3xx en ${vite_url} tras ${max}s (E2E_WEB_BASE=${E2E_WEB_BASE})" >&2
  log_port_listeners "$port"
  curl_probe_url "$vite_url" || true
  show_log_tail "Vite" "$log"
  return 1
}

start_api() {
  require_port_free "$E2E_API_PORT" "API"
  API_LOG="$LOG_DIR/m03_e2e_api_${E2E_API_PORT}.log"
  : >"$API_LOG"
  (
    cd "$BACKEND"
    export M03_PV01_VIGENCIA_SYNTH=1
    export M03_PV06_RECTIFICACION_RUN_SYNTH="${M03_PV06_RECTIFICACION_RUN_SYNTH:-0}"
    exec php scripts/serve_e2e_sqlite.php database/database.sqlite "$E2E_API_PORT"
  ) >>"$API_LOG" 2>&1 &
  SERVE_PID=$!
  wait_api_ready "$SERVE_PID" "$E2E_API_PORT" "$API_LOG" 60
}

start_vite() {
  require_port_free "$E2E_WEB_PORT" "Vite"
  VITE_LOG="$LOG_DIR/m03_e2e_vite_${E2E_WEB_PORT}.log"
  : >"$VITE_LOG"
  echo "VITE_START port=${E2E_WEB_PORT} proxy_target=${E2E_API_BASE} log=${VITE_LOG}"
  (
    cd "$FRONTEND"
    export VITE_DEV_API_TARGET="${E2E_API_BASE}"
    export NO_PROXY='*'
    export no_proxy='*'
    exec npm run dev -- --host 127.0.0.1 --port "$E2E_WEB_PORT" --strictPort
  ) >>"$VITE_LOG" 2>&1 &
  VITE_PID=$!
  echo "VITE_PID=${VITE_PID}"
  wait_vite_ready "$VITE_PID" "$E2E_WEB_PORT" "$VITE_LOG" 120
}

smoke_e2e_stack() {
  echo "=== SMOKE: solo API + Vite (sin PHPUnit/E2E) ==="
  require_port_free "$E2E_API_PORT" "API"
  require_port_free "$E2E_WEB_PORT" "Vite"
  export M03_PV01_VIGENCIA_SYNTH=1
  export M03_PV06_RECTIFICACION_RUN_SYNTH=1
  start_api
  start_vite
  local vite_url="http://127.0.0.1:${E2E_WEB_PORT}/"
  echo "=== SMOKE: prueba manual equivalente ==="
  echo "curl --noproxy '*' --connect-timeout 2 --max-time 5 -sS -o /dev/null -w 'HTTP %{http_code}\n' ${vite_url}"
  curl --noproxy '*' --connect-timeout 2 --max-time 5 -sS -o /dev/null -w 'HTTP %{http_code}\n' "$vite_url"
  echo "SMOKE_E2E_STACK_OK api=${E2E_API_PORT} web=${E2E_WEB_PORT}"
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
  export PLAYWRIGHT_PACKAGE_ROOT="$PLAYWRIGHT_ROOT/node_modules/playwright"
  local pw_bin="$PLAYWRIGHT_ROOT/node_modules/.bin/playwright"
  echo "=== Playwright (evidencias-ea2; CLI del paquete instalado) — Chromium ==="
  (cd "$PLAYWRIGHT_ROOT" && "$pw_bin" install chromium)
  echo "=== Comprobación chromium.launch (evidencias-ea2) ==="
  (
    cd "$FRONTEND"
    PLAYWRIGHT_EVIDENCIAS_ROOT="$PLAYWRIGHT_ROOT" \
      node --input-type=module -e "import { assertChromiumLaunchable } from './scripts/e2e-playwright-evidencias.mjs'; assertChromiumLaunchable(); console.log('PLAYWRIGHT_CHROMIUM_OK');"
  )
}

run_e2e_browser_or_abort() {
  local script=$1
  if ! start_api; then
    echo "E2E_ABORT: API no operativa; se omite ${script}" >&2
    exit 1
  fi
  if ! start_vite; then
    echo "E2E_ABORT: Vite no operativo; se omite ${script}" >&2
    exit 1
  fi
  (
    cd "$FRONTEND"
    export M05_E2E_SKIP_PREPARE=1
    export E2E_API_BASE E2E_WEB_BASE PLAYWRIGHT_EVIDENCIAS_ROOT
    node "scripts/${script}"
  )
}

if [[ "${1:-}" == "--smoke-e2e-stack" ]]; then
  smoke_e2e_stack
  exit 0
fi

if [[ "${1:-}" == "--e2e-rectificacion-only" ]]; then
  require_port_free "$E2E_API_PORT" "API"
  require_port_free "$E2E_WEB_PORT" "Vite"
  ensure_playwright_chromium
  echo "=== Prepare rectificación ==="
  (cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH=1 php scripts/prepare_e2e_m03_rectificacion_run.php)
  export M03_PV06_RECTIFICACION_RUN_SYNTH=1
  run_e2e_browser_or_abort "e2e-m03-rectificacion-run-ui.mjs"
  exit 0
fi

if [[ "${1:-}" == "--e2e-vigencia-only" ]]; then
  require_port_free "$E2E_API_PORT" "API"
  echo "=== Prepare vigencia ==="
  (cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php)
  start_api
  (
    cd "$FRONTEND"
    export M05_E2E_SKIP_PREPARE=1 E2E_API_BASE
    node scripts/e2e-m03-vigencia-baja-reactivacion.mjs
  )
  exit 0
fi

echo "=== M03 verificación $(date -Iseconds) api_port=${E2E_API_PORT} web_port=${E2E_WEB_PORT} ==="
echo "=== Puertos libres (pre-arranque E2E) ==="
if port_listening "$E2E_API_PORT"; then
  echo "PRE_CHECK_FAIL: API port ${E2E_API_PORT} ya en uso" >&2
  exit 1
fi
if port_listening "$E2E_WEB_PORT"; then
  echo "PRE_CHECK_FAIL: Vite port ${E2E_WEB_PORT} ya en uso" >&2
  exit 1
fi
echo "PORTS_FREE api=${E2E_API_PORT} web=${E2E_WEB_PORT}"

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
echo "=== 5) E2E rectificación RUN ==="
run_e2e_browser_or_abort "e2e-m03-rectificacion-run-ui.mjs"

echo "=== 6) E2E baja/reactivación (prepare vigencia) ==="
cleanup
trap - EXIT
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php)
trap cleanup EXIT
unset M03_PV06_RECTIFICACION_RUN_SYNTH
require_port_free "$E2E_API_PORT" "API"
start_api

(cd "$FRONTEND" && M05_E2E_SKIP_PREPARE=1 \
  E2E_API_BASE="$E2E_API_BASE" \
  node scripts/e2e-m03-vigencia-baja-reactivacion.mjs)

echo "=== M03_VERIFICACION_COMPLETA_OK ports api=${E2E_API_PORT} web=${E2E_WEB_PORT} ==="