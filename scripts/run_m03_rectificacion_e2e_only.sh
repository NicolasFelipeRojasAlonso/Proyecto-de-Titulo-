#!/usr/bin/env bash
exec env \
  E2E_API_PORT="${E2E_API_PORT:-18101}" \
  E2E_WEB_PORT="${E2E_WEB_PORT:-15203}" \
  bash "$(cd "$(dirname "$0")" && pwd)/run_m03_verificacion_local.sh" --e2e-rectificacion-only