# M03 · Estado CAR / VIG (sintético local · dic 2026)

Referencias: **M03** especificación integral **p. 19–20** (impresas) — catálogo CAR-01…CAR-11 y VIG-01…VIG-11. Circuito de incorporación reutilizado desde M02 (`prepare_e2e_m02_incorporacion.php`, `IncorporacionFlujoTest`, `E2E_M02_INCORPORACION_OK`).

Política vigencia directorio en piloto: `M03_PV01_VIGENCIA_SYNTH=1` (`bienestar.m03.pv01_vigencia_sintetica`). Alta posterior / cruce RUN: `M03_PV02_RUN_CRUCE_SYNTH=1`. **PV-M03-01 / PV-M03-02 productivo:** [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Rutas y pantallas

| Ámbito | Evidencia |
|--------|-----------|
| Socio · declaración en incorporación | `POST /api/socio/incorporacion`, UI incorporación socio (`carga-error-{i}`) |
| Directorio · bandeja y resolución M02 | `GET/POST /api/directorio/incorporaciones/{folio}/…` (+ `fecha_efectiva` opcional), UI directorio (`inc-fecha-efectiva-afiliacion`) |
| Directorio · alta posterior carga | `POST /api/directorio/socios/{socioId}/cargas` (+ `Idempotency-Key`; PV-M03-02) |
| Directorio · vigencia carga (API) | `GET …/vigencia`, `GET …/historial-vigencia`, `POST …/baja`, `…/reactivacion`, `…/rechazar-cambio`, `POST …/rectificar-run` (PV-M03-06) |
| Directorio · vigencia carga (UI) | `SocioFichaCargasPanel` en ficha socio (`/directorio/socios/{id}`); M11 `cargas.vigencia.consultar` / `resolver` |
| Socio · ficha cargas | `CargasView.vue` (sin resolución directorio) |

## Matriz CAR (alta vía incorporación M02)

| ID | Evidencia acreditada | Pendiente concreto |
|----|----------------------|-------------------|
| CAR-01 | `IncorporacionFlujoTest` (cargas vacías); E2E M02 | Caso dedicado “sin fila cargas” en E2E |
| CAR-02 | `IncorporacionFlujoTest`, `prepare_e2e_m02_incorporacion.php`, E2E M02 | — |
| CAR-03 | `IncorporacionFlujoTest` (422 por fila); **`E2E_M02_M03_INCORPORACION_UI_OK`** (error por fila, conservación, corrección) | — |
| CAR-04 | `IncorporacionFlujoTest` (DV inválido) | — |
| CAR-05 | `IncorporacionFlujoTest` (duplicado normalizado) | — |
| CAR-06 | `IncorporacionFlujoTest` (mismo nombre, RUN distinto) | — |
| CAR-07 | `AprobarIncorporacionService` + intervalo `carga_familiar_vigencias`; E2E M02 | — |
| CAR-08 | `IncorporacionFlujoTest` rechazo | — |
| CAR-09 | `IncorporacionM03CargaTest::car09_reintento…`; `IncorporacionFlujoTest` re-aprobación OK | — |
| CAR-10 | `IncorporacionM03CargaTest::car10_fallo…` (`M02_FALLO_MATERIALIZACION_CARGA=1`) | Solo sintético testing |
| CAR-11 | `SociosDirectorioTest`; `M03VigenciaDirectorioTest` ficha ajena 404 | Declaración ajena en expediente incorporación |

## Matriz VIG (historia y directorio)

| ID | Evidencia acreditada | Pendiente concreto |
|----|----------------------|-------------------|
| VIG-01 | `IncorporacionM03CargaTest::vig01…`; **`E2E_M02_M03_INCORPORACION_UI_OK`** (`fecha_efectiva` UI, `programada` / vigente por fecha) | — |
| VIG-02 | PHPUnit + `E2E_M03_VIGENCIA_OK` + **`E2E_M03_VIGENCIA_UI_OK`** | — |
| VIG-03 | Igual que VIG-02 (UI + API) | — |
| VIG-04 | **`M03AltaCargaDirectorioTest`**; **`VERIFY_M03_ALTA_CONCURRENTE_OK`** (curl, un `serve`); motor dual **`verify_m03_alta_concurrente_dual.php`** (pendiente de salida en host con `posix_spawn` disponible) | **`overlap_demostrado`** solo con traza `m03_concurrencia_traza` (ventanas `inicio_transaccion`/`commit_carga_*` que se cruzan). Verificación 2026-12-02: script dual **bloqueado** (`passthru`/`fork` EAGAIN); matriz mantiene **`overlap_pendiente`** |
| VIG-05 | **`M03AltaCargaDirectorioTest`** (revisión 202 / bloqueo 409 política validada) | Producción sin sintético (PV-M03-02) |
| VIG-06 | **`M03RectificacionRunDirectorioTest`** (5/5 en PHPUnit directo); Playwright **`e2e-m03-rectificacion-run-ui.mjs`** + regresión baja/reactivación **no re-ejecutados** en verificación 2026-12-02 (bloqueo `fork`/`uv_thread_create`) | Producción PV-M03-06 municipal; E2E: preparar con `prepare_e2e_m03_rectificacion_run.php` |
| VIG-07 | `M03VigenciaDirectorioTest::rechazo_cambio…` | UI rechazo (solo API hoy) |
| VIG-08 | `M05BeneficioFallecimientoFlujoTest` (regresión BEN-06 conservada) | Fuentes no sintéticas (PV-M03-01) |
| VIG-09 | `M03VigenciaDirectorioTest` ficha ajena; permisos M11 en UI consultor | Descarga documental carga ajena |
| VIG-10 | **`M03Vig10BackfillLegadoTest`**; **`VERIFY_M03_VIG10_OK`** (`sqlite+artisan+m03:backfill-cargas-legado`, 2 pasadas) | Producción: **PV-11/PV-13** datos y motor municipales |
| VIG-11 | **`E2E_M03_VIGENCIA_UI_OK`** (validación HTML5 móvil, foco, escritorio baja/reactivación) | Auditoría a11y ampliada |

## Reproducción

### Incorporación UI (CAR-03, VIG-01)

```bash
cd backend && php scripts/prepare_e2e_m02_socio_incorporacion.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
# otra terminal (ajustar puerto si Vite usa 5174):
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5174 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m02-m03-incorporacion-ui.mjs
```

Salida esperada: `E2E_M02_M03_INCORPORACION_UI_OK folio=… CAR-03 VIG-01`

### API vigencia baja/reactivación

```bash
cd backend && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m03-vigencia-baja-reactivacion.mjs
```

### UI Playwright (VIG-11)

```bash
cd backend && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m03-vigencia-ui.mjs
```

### Backfill legado VIG-10 (PV-M03-10 sintético)

```bash
cd backend && M03_PV10_BACKFILL_SYNTH=1 php scripts/prepare_e2e_m03_vig10_legado.php
M03_PV10_BACKFILL_SYNTH=1 php scripts/verify_m03_vig10_backfill.php
# o pasadas explícitas:
M03_PV10_BACKFILL_SYNTH=1 php artisan m03:backfill-cargas-legado --inventario
M03_PV10_BACKFILL_SYNTH=1 php artisan m03:backfill-cargas-legado --pasada=1
M03_PV10_BACKFILL_SYNTH=1 php artisan m03:backfill-cargas-legado --pasada=2
```

Salida verificada (dic 2026): `VERIFY_M03_VIG10_OK` — inventario 7 cargas / 2 grupos RUN equivalente / 1 ambiguo previsto; pasada 1 `intervalos_certificados=1`, `revision_pendiente=2`, `sombra=1`; pasada 2 conserva huella (IDs, vigencias, revisiones).

### Alta concurrente VIG-04 (PV-M03-02)

```bash
cd backend && M03_PV02_RUN_CRUCE_SYNTH=1 php scripts/prepare_e2e_m03_alta_concurrente.php
M03_PV01_VIGENCIA_SYNTH=1 M03_PV02_RUN_CRUCE_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
php scripts/verify_m03_alta_concurrente.php http://127.0.0.1:8001
# Motor dual proceso (misma SQLite, sin HTTP):
php scripts/verify_m03_alta_concurrente_dual.php
```

Salida curl: `VERIFY_M03_ALTA_CONCURRENTE_OK carga=… motor=curl+dual_background+sqlite`  
Salida dual: `VERIFY_M03_ALTA_CONCURRENTE_DUAL_OK … overlap_demostrado|overlap_pendiente`

### Rectificación RUN VIG-06 (PV-M03-06)

```bash
cd backend && M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH=1 php scripts/prepare_e2e_m03_rectificacion_run.php
M03_PV01_VIGENCIA_SYNTH=1 M03_PV06_RECTIFICACION_RUN_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m03-rectificacion-run-ui.mjs
# Regresión baja/reactivación (misma SQLite tras serve):
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m03-vigencia-baja-reactivacion.mjs
```

Salidas esperadas: `E2E_M03_RECTIFICACION_RUN_OK` · `E2E_M03_VIGENCIA_OK`

### PHPUnit

```bash
cd backend && php artisan test
# Si artisan no puede proc_open (ProcessStartFailedException), equivalente en el mismo árbol:
cd backend && composer test-direct
# o: php vendor/bin/phpunit
```

### Verificación de cierre (2026-12-02 · post-`f2058d0`)

| Comando | Resultado | Notas |
|---------|-----------|--------|
| `php artisan test` | **Bloqueado** | `proc_open(): posix_spawn() failed` (Symfony `Process` al arrancar `artisan test`, `artisan:16`) |
| `php vendor/bin/phpunit` | **385 OK · 2 errores** | **387** tests, **2834** aserciones, ~26 s, PHP 8.5.4. Errores: `M11CupoConcurrenciaAccTest::acc_02_*`, `acc_03_*` (líneas 69 y 100, `proc_open` EAGAIN). Resto verde (incl. `M03RectificacionRunDirectorioTest`, VIG-10, BEN-06, alta M03) |
| `npm run build` / `vite build` | **Bloqueado** | Node: `uv_thread_create` / `WorkerThreadsTaskRunner` (OS 11 `WouldBlock`) |
| `php scripts/verify_m03_alta_concurrente_dual.php` | **Bloqueado** | `prepare` vía `passthru`: `sh: Cannot fork` |
| Playwright rectificación + vigencia | **No ejecutado** | Requiere `serve_e2e_sqlite` + Vite + Chromium (múltiples `fork`) |

**Causa raíz EAGAIN (evidencia 2026-12-02):** cgroup **`app-cursor-7308.scope`** (shell del agente Cursor): **`pids.current` = `pids.max` = 14335**, `pids.events max 489`. **`ulimit -u` = 47786** (no limita). **MemAvailable ~3,2 GiB.** Fallan `fork` / `proc_open` / hilos Node. Diagnóstico archivado en `docs/m03_pids_diagnostico_2026-12-02.txt`.

**Solución:** ejecutar la batería en **terminal Ubuntu fuera de Cursor** (TTY o terminal del sistema, no el panel integrado del IDE) o **reiniciar Cursor** para vaciar el scope; luego:

```bash
bash scripts/run_m03_verificacion_local.sh
```

La salida completa queda en `backend/storage/logs/m03_verificacion_evidencia.txt` (no versionar). Tras ejecución local, actualizar esta sección con hash de build, línea `overlap_*` del dual y salidas E2E.

Cierre implementación (dic 2026, rama `feature/roles-permisos`): commits **`749cc30`** (VIG-06) · **`e2d5e41`** (VIG-04) · **`f2058d0`** (docs) · **`faf2a96`** · **`45b60d8`** (diagnóstico EAGAIN + script local). Revalidar en estación local con margen de procesos: build `index-*.js`, salida dual con `overlap_*`, `E2E_M03_RECTIFICACION_RUN_OK`, `E2E_M03_VIGENCIA_*`.