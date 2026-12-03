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
| CAR-01 | `IncorporacionFlujoTest` (cargas vacías); **`IncorporacionM03CargaTest::car01_aprobacion_sin_filas_carga_deja_cero_carga_familiar`**; E2E M02 | — |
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
| VIG-04 | **`M03AltaCargaDirectorioTest`**; Ghostty: **`VERIFY_M03_ALTA_CONCURRENTE_DUAL_OK`** + **`overlap_demostrado`** + conflicto **200/409**; PHPUnit **387**/2840; build **`index-Dk9E68xN.js`** | — |
| VIG-05 | **`M03AltaCargaDirectorioTest`** (revisión 202 / bloqueo 409 política validada) | Producción sin sintético (PV-M03-02) |
| VIG-06 | **`M03RectificacionRunDirectorioTest`**; Ghostty/aislado: **`E2E_M03_RECTIFICACION_RUN_OK`** (Playwright, puertos libres, prepare desacopla RUN hermana M02) | Producción PV-M03-06 municipal |
| VIG-07 | `M03VigenciaDirectorioTest::rechazo_cambio…` (PENDIENTE→RECHAZADA); **`SocioFichaCargasPanel`**; **`E2E_M03_VIGENCIA_UI_OK vig07=rechazo`** | — |
| VIG-08 | `M05BeneficioFallecimientoFlujoTest` (regresión BEN-06 conservada) | Fuentes no sintéticas (PV-M03-01) |
| VIG-09 | `M03VigenciaDirectorioTest::consulta_carga_en_ficha_ajena_404`; **`M03VigenciaAccesoAlcanceTest`** (mutaciones 404, export `ASIGNADO`/`m10_cartola_asignaciones`, consultor sin `resolver`) | UI consultor ampliada |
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
# Batería completa (puertos por defecto 18081 / 15173 si 8001/5173 ocupados):
E2E_API_PORT=18081 E2E_WEB_PORT=15173 bash scripts/run_m03_verificacion_local.sh
# Solo smoke API+Vite + curl diagnóstico:
E2E_API_PORT=18091 E2E_WEB_PORT=15183 bash scripts/run_m03_verificacion_local.sh --smoke-e2e-stack
# Playwright: docs/evidencias-ea2 — node_modules/.bin/playwright install chromium; import createRequire
```

Salidas esperadas: `PHPUNIT_OK` · `BUILD_OK hash=index-*.js` · `VERIFY_M03_ALTA_CONCURRENTE_DUAL_*` · `overlap_demostrado|overlap_pendiente` · `E2E_M03_RECTIFICACION_RUN_OK` · `E2E_M03_VIGENCIA_OK`

### PHPUnit

```bash
cd backend && php artisan test
# Si artisan no puede proc_open (ProcessStartFailedException), equivalente en el mismo árbol:
cd backend && composer test-direct
# o: php vendor/bin/phpunit
```

### Verificación de cierre (Ghostty · 2026-12-02 · post-`76897e0`)

| Paso | Resultado | Notas |
|------|-----------|--------|
| `php vendor/bin/phpunit` | **OK** | **387** tests, **2840** aserciones (incl. M11 concurrencia) |
| `npm run build` | **OK** | Vite ~722 ms (`BUILD_OK` en script) |
| `verify_m03_alta_concurrente_dual.php` | **OK** | **`overlap_demostrado`** + conflicto 200/409 (Ghostty, barrera `at_recurso`) |
| `BUILD_OK` | **OK** | `index-Dk9E68xN.js` (~532 ms) |
| E2E rectificación RUN | **OK** | **`E2E_M03_RECTIFICACION_RUN_OK`** socio=3 carga=1; `E2E_LOGIN_FICHA_OK`; POST 200 |
| E2E baja/reactivación | **OK** | **`E2E_M03_VIGENCIA_OK`** socio=3 carga=1 |

**Causa raíz EAGAIN (evidencia 2026-12-02):** cgroup **`app-cursor-7308.scope`** (shell del agente Cursor): **`pids.current` = `pids.max` = 14335**, `pids.events max 489`. **`ulimit -u` = 47786** (no limita). **MemAvailable ~3,2 GiB.** Fallan `fork` / `proc_open` / hilos Node. Diagnóstico archivado en `docs/m03_pids_diagnostico_2026-12-02.txt`.

**Solución:** ejecutar la batería en **terminal Ubuntu fuera de Cursor** (TTY o terminal del sistema, no el panel integrado del IDE) o **reiniciar Cursor** para vaciar el scope; luego:

```bash
bash scripts/run_m03_verificacion_local.sh
```

La salida completa queda en `backend/storage/logs/m03_verificacion_evidencia.txt` (no versionar). Tras ejecución local, actualizar esta sección con hash de build, línea `overlap_*` del dual y salidas E2E.

Cierre implementación (dic 2026, rama `feature/roles-permisos`): **`76897e0`** (dual idempotencia) · **`87597d4`** (BUILD basename) · **`f1383ac`** (puertos E2E, Playwright Chromium, barrera overlap VIG-04). Tras pull: `E2E_API_PORT=18081 E2E_WEB_PORT=15173 bash scripts/run_m03_verificacion_local.sh` y confirmar **`overlap_demostrado`** + `E2E_M03_RECTIFICACION_RUN_OK` + `E2E_M03_VIGENCIA_OK`.