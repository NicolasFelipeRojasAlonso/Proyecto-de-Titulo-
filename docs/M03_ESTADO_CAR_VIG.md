# M03 · Estado CAR / VIG (sintético local · dic 2026)

Referencias: **M03** especificación integral **p. 19–20** (impresas) — catálogo CAR-01…CAR-11 y VIG-01…VIG-11. Circuito de incorporación reutilizado desde M02 (`prepare_e2e_m02_incorporacion.php`, `IncorporacionFlujoTest`, `E2E_M02_INCORPORACION_OK`).

Política vigencia directorio en piloto: `M03_PV01_VIGENCIA_SYNTH=1` (`bienestar.m03.pv01_vigencia_sintetica`). **PV-M03-01 productivo:** [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Rutas y pantallas

| Ámbito | Evidencia |
|--------|-----------|
| Socio · declaración en incorporación | `POST /api/socio/incorporacion`, UI incorporación socio |
| Directorio · bandeja y resolución M02 | `GET/POST /api/directorio/incorporaciones/{folio}/…` (+ `fecha_efectiva` opcional), UI directorio incorporaciones |
| Directorio · vigencia carga (API) | `GET …/vigencia`, `GET …/historial-vigencia`, `POST …/baja`, `…/reactivacion`, `…/rechazar-cambio` |
| Directorio · vigencia carga (UI) | `SocioFichaCargasPanel` en ficha socio (`/directorio/socios/{id}`); M11 `cargas.vigencia.consultar` / `resolver` |
| Socio · ficha cargas | `CargasView.vue` (sin resolución directorio) |

## Matriz CAR (alta vía incorporación M02)

| ID | Evidencia acreditada | Pendiente concreto |
|----|----------------------|-------------------|
| CAR-01 | `IncorporacionFlujoTest` (cargas vacías); E2E M02 | Caso dedicado “sin fila cargas” en E2E |
| CAR-02 | `IncorporacionFlujoTest`, `prepare_e2e_m02_incorporacion.php`, E2E M02 | — |
| CAR-03 | `IncorporacionFlujoTest` (422 por fila) | Conservación de formulario en UI Playwright |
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
| VIG-01 | `IncorporacionM03CargaTest::vig01_fecha_efectiva_futura…` (`fecha_efectiva` en aprobación, estado `programada`) | UI fecha efectiva en aprobación directorio |
| VIG-02 | PHPUnit + `E2E_M03_VIGENCIA_OK` + **`E2E_M03_VIGENCIA_UI_OK`** | — |
| VIG-03 | Igual que VIG-02 (UI + API) | — |
| VIG-04 | — | Concurrencia dos altas mismo RUN |
| VIG-05 | — | RUN en otro socio + política pendiente/validada |
| VIG-06 | 409 `VERSION_OBSOLETA` en API; UI refresca revisión y conserva causal | Rectificación RUN con evidencia (flujo completo) |
| VIG-07 | `M03VigenciaDirectorioTest::rechazo_cambio…` | UI rechazo (solo API hoy) |
| VIG-08 | `M05BeneficioFallecimientoFlujoTest` (regresión BEN-06 conservada) | Fuentes no sintéticas (PV-M03-01) |
| VIG-09 | `M03VigenciaDirectorioTest` ficha ajena; permisos M11 en UI consultor | Descarga documental carga ajena |
| VIG-10 | — | Migración legados duplicados |
| VIG-11 | **`E2E_M03_VIGENCIA_UI_OK`** (validación HTML5 móvil, foco, escritorio baja/reactivación) | Auditoría a11y ampliada |

## Reproducción

### API (regresión rápida)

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
# otra terminal:
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m03-vigencia-ui.mjs
```

### PHPUnit M02→M03

```bash
cd backend && php artisan test --filter=IncorporacionM03CargaTest
```

Salidas esperadas: `E2E_M03_VIGENCIA_OK`, `E2E_M03_VIGENCIA_UI_OK vig11=movil+escritorio`, suite **374** tests (cierre entrega).