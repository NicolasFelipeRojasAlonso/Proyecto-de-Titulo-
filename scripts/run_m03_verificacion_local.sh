#!/usr/bin/env bash
# Ejecutar en terminal LOCAL de Ubuntu (fuera del cgroup app-cursor-* saturado).
# Uso: bash scripts/run_m03_verificacion_local.sh | tee /tmp/m03_verificacion_$(date +%Y%m%d_%H%M%S).log
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND="$ROOT/backend"
FRONTEND="$ROOT/frontend"
LOG_DIR="$ROOT/backend/storage/logs"
mkdir -p "$LOG_DIR"
EVIDENCE="$LOG_DIR/m03_verificacion_evidencia.txt"
exec > >(tee -a "$EVIDENCE") 2>&1

echo "=== M03 verificación $(date -Iseconds) ==="
echo "=== cgroup self ==="
cat /proc/self/cgroup
if [[ -f /sys/fs/cgroup/pids.current ]]; then
  echo "pids.current=$(cat /sys/fs/cgroup/pids.current) pids.max=$(cat /sys/fs/cgroup/pids.max 2>/dev/null || echo n/a)"
fi
SCOPE=$(grep -o 'app-cursor[^/]*' /proc/self/cgroup | head -1 || true)
if [[ -n "$SCOPE" && -f "/sys/fs/cgroup/user.slice/user-1000.slice/user@1000.service/app.slice/${SCOPE}/pids.current" ]]; then
  echo "scope=$SCOPE current=$(cat "/sys/fs/cgroup/user.slice/user-1000.slice/user@1000.service/app.slice/${SCOPE}/pids.current") max=$(cat "/sys/fs/cgroup/user.slice/user-1000.slice/user@1000.service/app.slice/${SCOPE}/pids.max")"
fi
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

echo "=== 4) Prepare rectificación + serve en background 8001 ==="
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH=1 php scripts/prepare_e2e_m03_rectificacion_run.php)
SERVE_PID=""
cleanup() { [[ -n "$SERVE_PID" ]] && kill "$SERVE_PID" 2>/dev/null || true; }
trap cleanup EXIT
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001) &
SERVE_PID=$!
sleep 3

echo "=== 5) Vite dev 5173 background ==="
VITE_PID=""
(cd "$FRONTEND" && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort) &
VITE_PID=$!
sleep 5
trap 'kill $SERVE_PID $VITE_PID 2>/dev/null || true' EXIT

echo "=== 6) E2E rectificación RUN ==="
(cd "$FRONTEND" && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH="$ROOT/docs/evidencias-ea2/node_modules" node scripts/e2e-m03-rectificacion-run-ui.mjs)

echo "=== 7) E2E baja/reactivación (prepare vigencia copia sqlite) ==="
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php)
kill "$SERVE_PID" 2>/dev/null || true
SERVE_PID=""
(cd "$BACKEND" && M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001) &
SERVE_PID=$!
sleep 3
(cd "$FRONTEND" && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 \
  NODE_PATH="$ROOT/docs/evidencias-ea2/node_modules" node scripts/e2e-m03-vigencia-baja-reactivacion.mjs)

echo "=== M03_VERIFICACION_COMPLETA_OK ==="