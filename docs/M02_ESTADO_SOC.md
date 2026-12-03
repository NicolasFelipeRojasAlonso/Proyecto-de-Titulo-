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

## API / servicios

- `M02ConsultaAfiliacionService` — carencia y vigencia a fecha (consumido por M05/M04); prioriza `socio_afiliacion_vigencias` si existen.
- `M02SocioAfiliacionIntervaloService` — intervalos `[desde, hasta_exclusivo)` sin solapamiento (tabla `socio_afiliacion_vigencias`).
- `M02ReingresoSocioService` — cotejo RUN/cuenta, resolución, fecha efectiva, carencia (`M02_REINGRESO_*`).
- `M02EntregaRrhhService` — envío y acuse simulado (`M02_PV_ENTREGA_RRHH_SYNTH`); sin movimientos de caja al confirmar.
- `M02AccesoM11` / `M02ConsultaEntregaRrhhService` — permisos consulta directorio (SOC-10) y payload RR.HH. filtrado.
- `M02SocioPortalConsultaService` — ficha y comprobante propios (SOC-08).
- `M02BackfillSociosLegadoService` — migración repetible de socios legados (SOC-09).
- `AprobarIncorporacionService` — persiste `fecha_ingreso` y `fecha_habilitacion_beneficios` desde `fecha_efectiva`.

## Regresión

- Incorporación M02→M03: `IncorporacionM03CargaTest`, `E2E_M02_M03_INCORPORACION_UI_OK`.
- Padrón M08 al corte: `M08PadronAporteTest` cp05/cp06 + SOC-06 en `M02SocVigenciaCarenciaTest`.

## Reproducción

```bash
cd backend && php vendor/bin/phpunit tests/Feature/M02SocVigenciaCarenciaTest.php tests/Feature/M02ReingresoRrhhTest.php tests/Feature/M02EntregaRrhhTest.php tests/Feature/M02SocPermisosConsultaTest.php tests/Feature/M02Soc09BackfillLegadoTest.php
```

## PHPUnit (local · feature/roles-permisos)

```
Tests: 404 passed (2935 assertions)
```