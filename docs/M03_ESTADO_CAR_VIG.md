# M03 · Estado CAR / VIG (sintético local · dic 2026)

Referencias: **M03** especificación integral **p. 19–20** (impresas) — catálogo CAR-01…CAR-11 y VIG-01…VIG-11. Circuito de incorporación reutilizado desde M02 (`prepare_e2e_m02_incorporacion.php`, `IncorporacionFlujoTest`, `E2E_M02_INCORPORACION_OK`).

Política vigencia directorio en piloto: `M03_PV01_VIGENCIA_SYNTH=1` (`bienestar.m03.pv01_vigencia_sintetica`). **PV-M03-01 productivo:** [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Rutas y pantallas

| Ámbito | Evidencia |
|--------|-----------|
| Socio · declaración en incorporación | `POST /api/socio/incorporacion`, UI incorporación socio |
| Directorio · bandeja y resolución M02 | `GET/POST /api/directorio/incorporaciones/{folio}/…`, UI directorio incorporaciones |
| Directorio · vigencia carga (API) | `GET …/socios/{socioId}/cargas/{cargaId}/vigencia`, `POST …/baja`, `…/reactivacion`, `…/rechazar-cambio` |
| Directorio · vigencia carga (UI) | **Pendiente** — solo API; ficha socio sin flujo baja/reactivación en Vue |
| Socio · ficha cargas | `CargasView.vue` (consulta/edición socio; sin resolución directorio) |

## Matriz CAR (alta vía incorporación M02)

| ID | Evidencia acreditada | Pendiente concreto |
|----|----------------------|-------------------|
| CAR-01 | `IncorporacionFlujoTest` (cargas vacías / omitidas); `E2E_M02_INCORPORACION_OK` con 2 cargas declaradas y 0 omitidas explícitas en E2E actual | Caso dedicado “sin fila cargas” en E2E |
| CAR-02 | `IncorporacionFlujoTest`, `prepare_e2e_m02_incorporacion.php` (2 RUN), E2E M02 | — |
| CAR-03 | `IncorporacionFlujoTest` (validación 422 por fila) | Conservación de formulario en UI (assert Playwright) |
| CAR-04 | `IncorporacionFlujoTest` (DV inválido) | — |
| CAR-05 | `IncorporacionFlujoTest` (duplicado normalizado) | — |
| CAR-06 | `IncorporacionFlujoTest` (mismo nombre, RUN distinto) | — |
| CAR-07 | `AprobarIncorporacionService` (intervalo inicial `carga_familiar_vigencias`); `IncorporacionFlujoTest` aprobación; E2E M02 | Fecha efectiva futura programada (VIG-01) |
| CAR-08 | `IncorporacionFlujoTest` rechazo | — |
| CAR-09 | Idempotencia parcial en aprobación (`IncorporacionFlujoTest`) | Prueba explícita reintento post-confirmación |
| CAR-10 | — | Simulación fallo transacción (rollback incorporación+carga) |
| CAR-11 | `SociosDirectorioTest` / permisos directorio; `M03VigenciaDirectorioTest::consulta_carga_en_ficha_ajena_404` (carga en socio incorrecto) | 403/404 declaración ajena en expediente incorporación |

## Matriz VIG (historia y directorio)

| ID | Evidencia acreditada | Pendiente concreto |
|----|----------------------|-------------------|
| VIG-01 | Intervalo desde incorporación con `desde` inmediato en piloto | Afiliación/carga con fecha efectiva **futura** |
| VIG-02 | `M03VigenciaDirectorioTest::baja_y_reactivacion…`, `E2E_M03_VIGENCIA_OK` (01/10/2026, consulta 30/09 y 01/10) | UI directorio |
| VIG-03 | Mismo PHPUnit + E2E (reactivación 10/11/2026, brecha 01/10–09/11) | UI directorio |
| VIG-04 | — | Concurrencia dos altas mismo RUN |
| VIG-05 | — | RUN en otro socio + política pendiente/validada |
| VIG-06 | `revision_identidad` + 409 en mutaciones (`M03DirectorioCargaVigenciaService`) | Rectificación RUN con evidencia (flujo completo) |
| VIG-07 | `M03VigenciaDirectorioTest::rechazo_cambio_conserva_vigencia_vig_07` | — |
| VIG-08 | `M05BeneficioFallecimientoFlujoTest::fallecimiento_25pct_con_vigencia_m03_y_baja_posterior`, `fallecimiento_sin_historial_m03_explicito` | Cobertura con fuentes **no sintéticas** (PV-M03-01) |
| VIG-09 | `M03VigenciaDirectorioTest::consulta_carga_en_ficha_ajena_404`; export sin permiso cubierto en M13/M11 | Descarga documental carga ajena |
| VIG-10 | — | Migración legados duplicados |
| VIG-11 | UI socio incorporación/cargas sin auditoría accesibilidad formal | Revisión a11y móvil/escritorio |

## Reproducción verificación M03 vigencia

```bash
cd backend && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m03-vigencia-baja-reactivacion.mjs
cd backend && php artisan test --filter=M03VigenciaDirectorioTest
```

Salida E2E esperada: `E2E_M03_VIGENCIA_OK socio=… carga=… run=…`