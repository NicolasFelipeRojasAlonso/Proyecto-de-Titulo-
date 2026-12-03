# M02 · SOC vigencia y carencia (p. 8–10 y 22–23 impresas)

Fuente: `modulos/M02_Incorporacion_y_Socios_Especificacion_Integral.pdf`. Política sintética: `M02_PV_VIGENCIA_AFILIACION_SYNTH`, `M02_PV_INTERVALOS_AFILIACION_SYNTH` (`config/bienestar.php`). Productivo: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Matriz SOC (planificadas p. 22)

| ID | Evidencia acreditada | Pendiente |
|----|----------------------|-----------|
| **SOC-01** | `M02SocVigenciaCarenciaTest::soc01_*` + API `GET …/socios/{id}/afiliacion-vigencia?fecha=`; `ReglasReembolso` + `fecha_efectiva` en aprobación | FV-02 productivo municipal |
| **SOC-02** | `soc02_fin_de_mes_agosto_habilitacion_febrero` (`addMonthsNoOverflow` → 28/02/2027 y 29/02/2028) | — |
| **SOC-03** | `soc03_afiliacion_futura_*` · `soc03_cese_aplica_*` (`FUERA_VIGENCIA`, `CESE_ANTERIOR`, inclusivo habilitación) | Historia suspensión/reingreso productivo |
| **SOC-04** | `soc04_intervalos_solapados` · `soc04_run_duplicado_*` + `IncorporacionFlujoTest` duplicado RUN | RUN socio duplicado entre fichas (fuera incorporación) |
| **SOC-05** | `M02ReingresoRrhhTest::soc05_*` + `POST …/socios/{id}/reingreso` (`Idempotency-Key`); `M02ReingresoSocioService`; consulta por intervalos en `M02ConsultaAfiliacionService` | Política municipal reingreso (productivo); continuidad certificada fuera de sintético |
| **SOC-06** | `soc06_padron_m08_*` + `M02VigenciaHistoricaService` / `fuente_tipo=M02_INCOMPLETO` | Evidencia histórica municipal certificada |
| **SOC-07** | `M02EntregaRrhhTest::soc07_*` + `POST …/entrega-rrhh` y `…/confirmar`; canal `M02_RRHH_SYNTH`; clave `M02|socio:{id}|desde:{fecha}|v:{n}` | **FV-05** canal RR.HH.; **PV-12** formato/responsable/período municipal |
| **SOC-08** | `M02SocPermisosConsultaTest::soc08_*` + `GET /api/socio/ficha` y `…/comprobantes/incorporacion/{folio}` | — |
| **SOC-09** | `M02Soc09BackfillLegadoTest` + `m02:backfill-socios-legado` (`M02_PV09_BACKFILL_SYNTH`) | Validación motor/datos municipales reales |
| **SOC-10** | `M02SocPermisosConsultaTest::soc10_*` + `M02AccesoM11` + `GET …/entrega-rrhh/{id}` (vista limitada) | Matriz productiva M11 fuera del sintético |
| **SOC-11** | `e2e-m02-soc11-incorporacion-rechazo.mjs` + `prepare_e2e_m02_soc11.php` · validación por fila, rechazo directorio, consulta causal/comprobante (móvil+escritorio) | — |

## Incorporación (INC · planificadas M02)

| ID | Evidencia acreditada | Pendiente |
|----|----------------------|-----------|
| **INC-01…04** | `IncorporacionFlujoTest`, `SociosDirectorioTest`, `IncorporacionM03CargaTest` (auth, envío, directorio, cargas) | **PV-02** productivo |
| **INC-05** | `M02IncorporacionInc0506Test::inc05_*` · medianoche `America/Santiago` 30/06 vs 01/07; aviso vs `periodo_incorporacion_bloqueante` | **PV-02** municipal |
| **INC-06** | `M02IncorporacionInc0506Test::inc06_*` · `Idempotency-Key` mismo folio; 409 segunda clave con pendiente | — |
| **INC-07…08** | `IncorporacionM03CargaTest` / `IncorporacionFlujoTest` (aprobación atómica; permisos directorio) | Evidencia/acta productiva |
| **INC-09** | `M02Inc09RechazoAvisoTest::inc09_*` + `RechazarIncorporacionService` → M15 `INCORPORACION_RECHAZADA`; correo simulado `fallo_transitorio`→`REINTENTO`; `GET /api/socio/incorporacion` y `…/comprobantes/incorporacion/{folio}` rechazada | **FV-04** correo productivo |
| **INC-10** | `M02IncorporacionInc1011Test::inc10_*` (secuencial 200+422); **`M02IncorporacionInc10DualTest`** (dos procesos PHP, barrera `M02_INC10_BARRIER_DIR`, traza `traza_{w1,w2}_antes_lock`, `overlap_demostrado`); `verify_m02_incorporacion_resolucion_concurrente.php` | — |
| **INC-11** | `M02IncorporacionInc1011Test::inc11_*` + `IncorporacionM03CargaTest::car10_*` (M12 forzado + materialización) | — |

## API / servicios

- `M02ConsultaAfiliacionService` — carencia y vigencia a fecha (consumido por M05/M04); prioriza `socio_afiliacion_vigencias` si existen.
- `M02SocioAfiliacionIntervaloService` — intervalos `[desde, hasta_exclusivo)` sin solapamiento (tabla `socio_afiliacion_vigencias`).
- `M02ReingresoSocioService` — cotejo RUN/cuenta, resolución, fecha efectiva, carencia (`M02_REINGRESO_*`).
- `M02EntregaRrhhService` — envío y acuse simulado (`M02_PV_ENTREGA_RRHH_SYNTH`); sin movimientos de caja al confirmar.
- `M02AccesoM11` / `M02ConsultaEntregaRrhhService` — permisos consulta directorio (SOC-10) y payload RR.HH. filtrado.
- `M02SocioPortalConsultaService` — ficha y comprobante propios (SOC-08).
- `M02BackfillSociosLegadoService` — migración repetible de socios legados (SOC-09).
- `AprobarIncorporacionService` — persiste `fecha_ingreso` y `fecha_habilitacion_beneficios` desde `fecha_efectiva`.
- `M02IncorporacionRechazoAvisoService` — evento M15 al rechazar (INC-09).
- `RechazarIncorporacionService` — historial `rechazada` + aviso portal/correo sintético.

## Regresión

- Incorporación M02→M03: `IncorporacionM03CargaTest`, `E2E_M02_M03_INCORPORACION_UI_OK`.
- Padrón M08 al corte: `M08PadronAporteTest` cp05/cp06 + SOC-06 en `M02SocVigenciaCarenciaTest`.

## Reproducción

```bash
cd backend && php vendor/bin/phpunit tests/Feature/M02IncorporacionInc0506Test.php tests/Feature/M02IncorporacionInc1011Test.php tests/Feature/M02Inc09RechazoAvisoTest.php tests/Feature/IncorporacionM03CargaTest.php
```

E2E SOC-11 / INC-09 UI:

```bash
cd backend && php scripts/prepare_e2e_m02_soc11.php && php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
# otra terminal: cd frontend && npm run dev -- --host 127.0.0.1 --port 5173
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m02-soc11-incorporacion-rechazo.mjs
```

| Estado demo M02 (sintético) | **Completo** — matriz INC/SOC acreditada; pendientes productivos en [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md) (PV-02, FV-02, FV-04, FV-05/PV-12, etc.). |

## PHPUnit (local · feature/roles-permisos)

INC-10 concurrente (SQLite aislada):

```bash
cd backend && php vendor/bin/phpunit tests/Feature/M02IncorporacionInc10DualTest.php
# HTTP dual (curl):
cd backend && php scripts/prepare_e2e_m02_incorporacion_concurrente.php
php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
php scripts/verify_m02_incorporacion_resolucion_concurrente.php http://127.0.0.1:8001
```

```
Tests: 409 passed (2989 assertions)
```