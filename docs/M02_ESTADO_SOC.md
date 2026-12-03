# M02 · SOC vigencia y carencia (p. 8–9 y 22 impresas)

Fuente: `modulos/M02_Incorporacion_y_Socios_Especificacion_Integral.pdf`. Política sintética: `M02_PV_VIGENCIA_AFILIACION_SYNTH`, `M02_PV_INTERVALOS_AFILIACION_SYNTH` (`config/bienestar.php`). Productivo: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Matriz SOC (planificadas p. 22)

| ID | Evidencia acreditada | Pendiente |
|----|----------------------|-----------|
| **SOC-01** | `M02SocVigenciaCarenciaTest::soc01_*` + API `GET …/socios/{id}/afiliacion-vigencia?fecha=`; `ReglasReembolso` + `fecha_efectiva` en aprobación | FV-02 productivo municipal |
| **SOC-02** | `soc02_fin_de_mes_agosto_habilitacion_febrero` (`addMonthsNoOverflow` → 28/02/2027 y 29/02/2028) | — |
| **SOC-03** | `soc03_afiliacion_futura_*` · `soc03_cese_aplica_*` (`FUERA_VIGENCIA`, `CESE_ANTERIOR`, inclusivo habilitación) | Historia suspensión/reingreso productivo |
| **SOC-04** | `soc04_intervalos_solapados` · `soc04_run_duplicado_*` + `IncorporacionFlujoTest` duplicado RUN | RUN socio duplicado entre fichas (fuera incorporación) |
| **SOC-05** | — | Reingreso política aprobada (no implementado) |
| **SOC-06** | `soc06_padron_m08_*` + `M02VigenciaHistoricaService` / `fuente_tipo=M02_INCOMPLETO` | Evidencia histórica municipal certificada |

## API / servicios

- `M02ConsultaAfiliacionService` — carencia y vigencia a fecha (consumido por M05/M04).
- `M02SocioAfiliacionIntervaloService` — intervalos `[desde, hasta_exclusivo)` sin solapamiento (tabla `socio_afiliacion_vigencias`).
- `AprobarIncorporacionService` — persiste `fecha_ingreso` y `fecha_habilitacion_beneficios` desde `fecha_efectiva`.

## Regresión

- Incorporación M02→M03: `IncorporacionM03CargaTest`, `E2E_M02_M03_INCORPORACION_UI_OK`.
- Padrón M08 al corte: `M08PadronAporteTest` cp05/cp06 + SOC-06 en `M02SocVigenciaCarenciaTest`.

## Reproducción

```bash
cd backend && php vendor/bin/phpunit tests/Feature/M02SocVigenciaCarenciaTest.php
```