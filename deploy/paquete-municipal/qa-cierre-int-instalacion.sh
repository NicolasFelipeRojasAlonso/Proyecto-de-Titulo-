#!/usr/bin/env bash
# Ejecutar desde la raíz de una instalación limpia del paquete municipal (backend/ y frontend/).
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
LOG="${QA_INT_LOG:-/tmp/qa-int-cierre.log}"
API_PORT="${QA_INT_API_PORT:-8001}"
WEB_BASE="${QA_INT_WEB_BASE:-http://127.0.0.1:5173}"
API_BASE="http://127.0.0.1:${API_PORT}"
VITE_PID=""
SERVE_PID=""

: >"$LOG"

log() { echo "$*" | tee -a "$LOG"; }

cleanup() {
  [[ -n "$SERVE_PID" ]] && kill "$SERVE_PID" 2>/dev/null || true
  [[ -n "$VITE_PID" ]] && kill "$VITE_PID" 2>/dev/null || true
}
trap cleanup EXIT

start_vite() {
  local target="$1"
  fuser -k 5173/tcp 2>/dev/null || true
  sleep 1
  (
    cd "$ROOT/frontend"
    VITE_DEV_API_TARGET="$target" npm run dev -- --host 127.0.0.1 --port 5173 >>"$LOG" 2>&1
  ) &
  VITE_PID=$!
  for _ in $(seq 1 40); do
    curl -sf "$WEB_BASE/" >/dev/null 2>&1 && return 0
    sleep 0.5
  done
  log "FAIL vite no responde en 5173"
  return 1
}

serve_sqlite() {
  local sqlite_path="$1"
  fuser -k "${API_PORT}/tcp" 2>/dev/null || true
  sleep 1
  (
    cd "$ROOT/backend"
    php scripts/serve_e2e_sqlite.php "$sqlite_path" "$API_PORT" >>"$LOG" 2>&1
  ) &
  SERVE_PID=$!
  for _ in $(seq 1 40); do
  local code
  code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API_BASE/api/auth/login" \
    -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -d '{"email":"x@y.z","password":"x","perfil":"directorio"}' 2>/dev/null || echo 000)
  if [[ "$code" =~ ^(200|401|403|422|503)$ ]]; then
    return 0
  fi
  sleep 0.5
  done
  log "FAIL API $API_BASE no responde tras serve (último código $code)"
  return 1
}

run_phpunit_filter() {
  local id="$1"
  local filter="$2"
  log "=== $id PHPUnit: $filter ==="
  if (cd "$ROOT/backend" && php artisan test --filter="$filter" >>"$LOG" 2>&1); then
    log "PASS $id PHPUnit"
  else
    log "FAIL $id PHPUnit"
    return 1
  fi
}

run_e2e_prepare() {
  local id="$1"
  local prepare="$2"
  local sqlite_rel="$3"
  local script="$4"
  local extra_env="${5:-}"
  log "=== $id E2E: $script ==="
  cd "$ROOT/backend"
  eval "$extra_env" php "scripts/$prepare" >>"$LOG" 2>&1
  serve_sqlite "database/$sqlite_rel" || return 1
  start_vite "$API_BASE" || return 1
  cd "$ROOT/frontend"
  if ! command -v node >/dev/null; then
    log "FAIL $id E2E: node no disponible"
    return 1
  fi
  if [[ ! -d node_modules/playwright ]]; then
    npm install playwright@^1.65.1 --no-save >>"$LOG" 2>&1
  fi
  npx playwright install chromium >>"$LOG" 2>&1 || true
  if eval "E2E_API_BASE=$API_BASE E2E_WEB_BASE=$WEB_BASE $extra_env node scripts/$script" >>"$LOG" 2>&1; then
    grep '^E2E_' "$LOG" | tail -1 | tee -a "$LOG"
    log "PASS $id E2E"
  else
    tail -15 "$LOG" | tee -a "$LOG"
    log "FAIL $id E2E"
    return 1
  fi
  kill "$SERVE_PID" 2>/dev/null || true
  SERVE_PID=""
}

run_verify_municipal() {
  local port="$1"
  log "=== INT-10 verify municipal API :$port ==="
  cd "$ROOT/backend"
  if VERIFY_API_BASE="http://127.0.0.1:${port}" php scripts/verify_demo_municipal_reportes.php >>"$LOG" 2>&1; then
    grep 'VERIFY_DEMO' "$LOG" | tail -1 | tee -a "$LOG"
    log "PASS INT-10 verify"
  else
    log "FAIL INT-10 verify"
    return 1
  fi
}

run_e2e_municipal() {
  local port="$1"
  log "=== INT-10 E2E municipal demo :$port ==="
  start_vite "http://127.0.0.1:${port}"
  cd "$ROOT/frontend"
  [[ -d node_modules/playwright ]] || npm install playwright@^1.65.1 --no-save >>"$LOG" 2>&1
  if E2E_API_BASE="http://127.0.0.1:${port}" E2E_WEB_BASE="$WEB_BASE" \
    DEMO_MUNICIPAL_META_PATH="$ROOT/backend/database/.demo_municipal_peralillo_meta.json" \
    node scripts/e2e-municipal-demo-reportes.mjs >>"$LOG" 2>&1; then
    grep 'E2E_MUNICIPAL' "$LOG" | tail -1 | tee -a "$LOG"
    log "PASS INT-10 E2E municipal"
  else
    log "FAIL INT-10 E2E municipal"
    return 1
  fi
}

FAILS=0
pass_or_fail() { "$@" || FAILS=$((FAILS + 1)); }

log "QA_CIERRE_INT_INICIO root=$ROOT"

pass_or_fail run_phpunit_filter INT-01 M01M11SesionCapacidadesTest
pass_or_fail run_e2e_prepare INT-01 prepare_e2e_m11_cupos.php m11_e2e_cupos.sqlite e2e-m11-politica.mjs 'M11_E2E_SKIP_PREPARE=1'

pass_or_fail run_phpunit_filter INT-02 IncorporacionFlujoTest
pass_or_fail run_e2e_prepare INT-02 prepare_e2e_m02_incorporacion.php m02_incorporacion_e2e.sqlite e2e-m02-incorporacion.mjs

pass_or_fail run_phpunit_filter INT-03 M04SaludCupoReservaTest
pass_or_fail run_phpunit_filter INT-03 ReembolsoFlujoTest
pass_or_fail run_e2e_prepare INT-03 prepare_e2e_m04_reserva_cupo.php m04_reserva_cupo_e2e.sqlite e2e-m04-reserva-cupo.mjs

pass_or_fail run_phpunit_filter INT-04 M04SubsanacionReembolsoTest
pass_or_fail run_e2e_prepare INT-04 prepare_e2e_m04_int04_subsanacion.php m04_int04_subsanacion_e2e.sqlite e2e-m04-int04-subsanacion.mjs

pass_or_fail run_phpunit_filter INT-05 M09RectificacionReembolsoSaludTest
pass_or_fail run_e2e_prepare INT-05 prepare_e2e_m09_rectificacion_reembolso.php m09_rectificacion_reembolso_e2e.sqlite e2e-m09-rectificacion-reembolso.mjs

pass_or_fail run_phpunit_filter INT-06 M09FinanzasMovimientoP06Test
pass_or_fail run_e2e_prepare INT-06 prepare_e2e_m09_p06_rectificacion.php m09_p06_rectificacion_e2e.sqlite e2e-m09-p06-rectificacion.mjs

pass_or_fail run_phpunit_filter INT-07 M09BeneficioCartolaAcreditacionTest
pass_or_fail run_e2e_prepare INT-07 prepare_e2e_m09_beneficio_pago.php database.sqlite e2e-m09-m10-beneficio-pago.mjs 'M09_E2E_SKIP_PREPARE=1'

pass_or_fail run_phpunit_filter INT-08 AportesReversoTest
pass_or_fail run_e2e_prepare INT-08 prepare_e2e_m07_m12_auditoria_abono.php m07_m12_auditoria_abono.sqlite e2e-m07-m12-auditoria-abono.mjs

pass_or_fail run_phpunit_filter INT-09 M06BonosDespachoAcreditacionTest
pass_or_fail run_e2e_prepare INT-09 prepare_e2e_m06_bonos_invierno.php m06_bonos_invierno_e2e.sqlite e2e-m06-finanzas-cartola.mjs 'M06_E2E_SKIP_PREPARE=1'

pass_or_fail run_phpunit_filter INT-10 M13CartolaAyudasExportTest
MUNI_PORT=8010
fuser -k "${MUNI_PORT}/tcp" 2>/dev/null || true
sleep 1
(cd "$ROOT/backend" && DEMO_MUNICIPAL_GIT_REF="${QA_GIT_REF:-unknown}" php scripts/prepare_demo_municipal_sqlite.php >>"$LOG" 2>&1)
(cd "$ROOT/backend" && php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite "$MUNI_PORT" >>"$LOG" 2>&1) &
SERVE_PID=$!
sleep 2
pass_or_fail run_verify_municipal "$MUNI_PORT"
pass_or_fail run_e2e_municipal "$MUNI_PORT"
kill "$SERVE_PID" 2>/dev/null || true
SERVE_PID=""

pass_or_fail run_phpunit_filter INT-11 M12ConsultaBitacoraApiTest
pass_or_fail run_e2e_prepare INT-11 prepare_e2e_m12_auditoria.php m12_e2e_auditoria.sqlite e2e-m12-auditoria.mjs

pass_or_fail run_phpunit_filter INT-12 M15EscalacionAntiguedadTest
pass_or_fail run_phpunit_filter INT-12 M15CorreoEntregaTest
pass_or_fail run_e2e_prepare INT-12 prepare_e2e_m15_escalacion.php m15_antiguedad_e2e.sqlite e2e-m15-escalacion.mjs 'M15_ESCALACION_E2E_SKIP_PREPARE=1'

log "QA_CIERRE_INT_FIN fails=$FAILS log=$LOG"
exit "$FAILS"