# M11 · Plan de avance (rama `feature/roles-permisos`)

Base rama: `ffeeb8c`. Datos sintéticos en local/testing. Aprobaciones municipales: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md). Cierre por módulo: [`ESTADO_CIERRE_MODULOS.md`](ESTADO_CIERRE_MODULOS.md) (corte **`ab7a75b`**).

## Verificación CU (M11)

| CU | Commit | PHPUnit | Build | Playwright | Notas |
|----|--------|---------|-------|------------|-------|
| CU-06 Delegaciones | `2413702` | 182 | OK | `E2E_M11_DELEGACIONES_OK` | SEC-04–06 |
| CU-07 Matrices | `0ccf503` | 189 | OK | `E2E_M11_POLITICA_OK` | ACC-09, SEC-08 |
| CU-01 Ficha/historial | `efa4445` | 189 | OK | `E2E_M11_FICHA_OK` | Permisos independientes |

## Integraciones plan maestro

| Entrega | Commit | PHPUnit (cierre) | Build | Playwright / notas |
|---------|--------|------------------|-------|---------------------|
| M01 ↔ M11 Sesión | `29f06116d0b88251da687db33f6aa1ac8765bff3` | 197 passed | OK | `refrescarCapacidadesSesion`, nav por M11, test suspensión + cartola |
| M11 → M12 Bitácora | `c8749302fd713605ccb162908b1ff1fc842a21da` | 197 passed | — | `m12_bitacora_eventos`, unicidad operación, rollback |
| M11 → M07 Piloto | `40e235db1c3195e2940fe4fe7d080d2ed03a8705` | 197 passed | OK | `APORTES_PILOTO_PERMISOS_M11`, `E2E_APORTES_HISTORIAL_DESCARGA_OK` |
| M07 piloto verificado (E2E) | `09b6bc2` | (véase cierre) | OK | `E2E_M07_PILOTO_PERMISOS_OK`; legado: `E2E_APORTES_HISTORIAL_DESCARGA_OK` sin piloto |
| M12 consulta bitácora (lectura) | `dadd8f4` | (véase cierre) | OK | `E2E_M12_AUDITORIA_OK`, API `directorio/auditoria/eventos` |
| M07 → M12 Bitácora | `5416cc7` | 205 passed | OK | `E2E_M07_M12_AUDITORIA_ABONO_OK`, piloto `E2E_M07_PILOTO_PERMISOS_OK` |
| M04/M09 → M12 (pago reembolso) | `3873eeb` | 208 passed | — | `M12M04M09BitacoraIntegracionTest`, correlación única operación |
| M04/M09 fuente salud (cartola) | `39183a1` | 212 passed | — | egreso `REEMBOLSO_SALUD`, proyecciones cupo/pago |
| M10 cartola salud (socio) | `773ed25` | 212 passed | OK | `E2E_M10_CARTOLA_SALUD_OK`, `M10CartolaSaludTest` |
| M10 cartola aportes (socio) | `cd30e6c` | 216 passed | OK | `E2E_M10_CARTOLA_APORTES_OK`, `M10CartolaAportesTest` |
| M13 export cartola salud | `a6dbc1b` | 221 passed | OK | `E2E_M13_CARTOLA_EXPORT_SALUD_OK`, `M13CartolaSaludExportTest` |
| M13 export cartola aportes | `8df39dd` | 223 passed | OK | `M13CartolaAportesExportTest` |
| M13 export CON-09 (cierre) | `4d5525a` | 230 passed | OK | `M13CartolaExportCon09Test` |
| M13 Playwright CON-09 | `eaf0094` | — | OK | `E2E_M13_CARTOLA_EXPORT_CON09_OK`, `verify_e2e_http_m13.php` + `verify_e2e_m13_export_con09_xlsx.php` |
| M14 configuración (flujo 1) | `ddcb517` | 233 passed | OK | `M14ConfiguracionFlujoTest` |
| M14 agenda/cierres VER-01–03 | `b08c9bc` | 233 passed | OK | `M14ConfiguracionAgendaVerTest`, `POST .../cierres`, `E2E_M14_CONFIGURACION_OK` |
| M14 CFG-08/09/11 + VER-01/03/08 | **`f20a74c`** | **461** passed | OK (`index-DO93poAg.js`) | `M14ConfiguracionPublicacionTest`, `M14ConfiguracionPublicacionDualTest`, `M14ConfiguracionVerIntegracionTest`; **`E2E_M14_CONFIGURACION_OK`** (corrida local) |
| M14 **CFG-08** dual SQLite 409 contención | commit 1 local | **465**/466 PHPUnit | OK | `M14ConfiguracionPublicacionDualTest` 201+409 / idem 201+201; `M14ConfiguracionPublicacionTest::cfg_11_fallo_auditoria_*` rollback M12 |
| M05 nacimiento (flujo 1) | `2a152cf` | 239 passed | OK | `M05BeneficioNacimientoFlujoTest`, `E2E_M05_BENEFICIOS_NACIMIENTO_OK` |
| M05 directorio revisión (flujo 2) | `6d122cf` | 246 passed | OK | `M05BeneficioDirectorioFlujoTest`, `E2E_M05_DIRECTORIO_REVISION_OK` |
| M05→M09 recibir y visar orden | `b3c57ef` | 250 passed | OK | `M09BeneficioFinanzasFlujoTest` |
| M09→M10 acreditar egreso / cartola ayudas | `dd2b3b2` | 252 passed | OK | `M09BeneficioCartolaAcreditacionTest`, `E2E_M09_M10_BENEFICIO_PAGO_OK` |
| M06 bonos Invierno (flujo 1) | `dd13991` | 258 passed | OK | `M06BonosInviernoFlujoTest`, `E2E_M06_BONOS_INVIERNO_OK`, base demo 334.173 → 50.126 CLP |
| M06 → M09 despacho (LIQ-06/07) | `c6a546c` | 263 passed | OK | `M06BonosDespachoAcreditacionTest` (despacho, 2 órdenes) |
| M06 acreditación / cartola (LIQ-09) | `d0b9db3` | 263 passed | OK | avance parcial, `PROCESADA`, `E2E_M06_FINANZAS_CARTOLA_OK` |
| M06 Navidad importación XLSX (LOT-03–05) | `d929487` + verify | 270 passed | OK | `M06BonosNavidadImportacionTest`, `e2e-m06-navidad-importacion.mjs`; **E2E real** `VERIFY_M06_NAVIDAD_HTTP_OK` + `E2E_M06_NAVIDAD_IMPORTACION_OK` hash fixture `7d366a9165c36f59b4b2f0eb12b115c6a565fc6955dd01e53027ea8f0ad71b8d`; **homologación Excel productivo pendiente** |
| M05/M06 Vacaciones UI + E2E (LOT-06/07/10) | `8469e11` | 277 passed | OK | `M05M06VacacionesOtorgamientoTest`, E2E `E2E_M05_M06_VACACIONES_OK` importe=60151 |
| M06 matriz LOT-01…11 / LIQ-01…11 (LIQ-08/10/11) | ref. **`4a71b48`** + cierre E2E | **478** passed | OK | `M06MatrizCasosDemoPdfTest`; **`prepare_e2e_m06_liq081011.php`** + **`verify_e2e_http_m06_liq081011.php`** → `VERIFY_M06_LIQ081011_HTTP_OK` (LIQ-08/10/11 líneas abajo); **`e2e-m06-liq081011-http.mjs`**; **homologación Excel productivo pendiente** |
| M05 BEN-01 catálogo portal (Navidad cerrada / Nacimiento vigente) | cierre E2E 2026-12-03 | — | OK | **`prepare_e2e_m05_ben01_catalogo.php`** (cierre M14 `CERRAR`); **`E2E_M05_BEN01_CATALOGO_PORTAL_OK navidad=cerrada_sin_postular nacimiento=postulable`** (`e2e-m05-ben01-catalogo-portal.mjs`, API `8015`, Vite proxy) |
| M08 aporte municipal flujo 1 (CU-02–CU-04) | `ff0abb7` | 289 passed | OK | `M08PadronAporteTest` + `M08CalculoAporteMunicipalTest` (CP01–CP10); E2E flujo padrón/simulación |
| M08 confirmación cálculo anual (guardar/confirmar) | *(commit local 1)* | 297 passed | — | `M08ConfirmacionAporteTest` (CP13, CP18); POST guardar/confirmar; caja intacta en confirmación; padrón/UTM congelados |
| M08 recepciones M09 + UI (CU-05–CU-06) | `9db6586` | 297 passed | OK | `M08TransferenciaAporteTest` (CP11–CP15, CP17); UI listado/detalle/recepciones; E2E extendido abajo |
| M15 avisos portal flujo 1 (M05/M09) | `8c612ab` | 304 passed | OK | `M15NotificacionFlujoTest` CP08/10–12/14/15; API socio + UI contador; E2E `E2E_M15_NOTIFICACIONES_OK` |
| M15 bandeja antigüedad A01 (M04/M05/M02) | `ed80b24` | 311 passed | OK | `M15AntiguedadBandejaTest` CP01–CP06; E2E `E2E_M15_ANTIGUEDAD_OK` |
| M15 escalaciones persistentes + portal dir. | `81cf1d3` | 316 passed | OK | `M15EscalacionAntiguedadTest` CP02/CP16; `m15:evaluar-escalaciones-antiguedad`; E2E `E2E_M15_ESCALACION_OK` |
| M15 correo de prueba (transporte simulado) | `f1a5064` | 320 passed | OK | `M15CorreoEntregaTest`; `m15:procesar-entregas-correo`; **productivo pendiente** |
| M15 **CP09/17/18** matriz aportes + export + a11y | `d98750e` + E2E | **466** passed | OK | `M15Cp09Cp17Cp18Test`; **`VERIFY_M15_ANTIGUEDAD_HTTP_OK`** + **`E2E_M15_CP18_OK viewports=360,768,1920`** (`prepare_e2e_m15_antiguedad.php`, API `18190`, Vite `5188`); correo/scheduler **pendiente** |
| M05 **matriz PDF BEN-01…11 / INT-01…11** + M15 demo completo | commit local post-`b7d8a0e` | **471** passed | — | `M05MatrizCasosDemoPdfTest` (BEN-01/02/05); `M05BeneficioNacimientoEnvioDualTest` + `m05_envio_worker.php` (INT-05); catálogo `estado_efectivo`/`puede_postular`; BEN-05 bloqueo M03→M09; M15 **completo demo** (correo/scheduler municipal siguen pendientes) |
| M06 **matriz PDF LOT/LIQ** + cierre demo **15/15** | commit local post-`a5a7afd` | **478** passed | — | [`ESTADO_CIERRE_MODULOS.md`](ESTADO_CIERRE_MODULOS.md) **15× completo demo**; Excel municipal sigue en [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md) |
| M04 reserva cupo salud + RN-07 | `fc02dd9` | 325 passed | OK (`index-CIh3YZzs.js`) | `M04SaludCupoReservaTest` CP RN-07; `VERIFY_M04_RESERVA_HTTP_OK` + `E2E_M04_RESERVA_CUPO_OK` (`prepare_e2e_m04_reserva_cupo.php`); **reenvío productivo PV-10 pendiente** |
| M09 rectificación reembolso salud (M04 restitución + contramovimiento) | `2d628c0` | 331 passed | OK (`index-CIh3YZzs.js`) | API + `M09RectificacionReembolsoSaludTest`; E2E cartola `E2E_M09_RECTIFICACION_REEMBOLSO_OK`; **PV-10 sin cambios** |
| M09 P06 Finanzas · rectificar desde UI | **`8454b6e`** | 333 passed | OK (`index-uTCHMCkL.js` · `10400f68a6f3763d0b6951c5e781d2bbc17835a1554be16b0b5157c6834afa6a`) | `GET .../finanzas/movimientos` + detalle; `M09FinanzasMovimientoP06Test`; **`E2E_M09_P06_RECTIFICACION_OK consumo=120000 disponible=30000 contramovimiento=2`**; **PV-10 sin cambios** |
| Matriz cierre INT-01…12 + E2E M02 | *(commit local)* | 333 passed | OK | [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md): **10 V / 1 P / 0 Pen** (sintético); `E2E_M02_INCORPORACION_OK`; controles permisos/duplicidad/saldos **V** |
| M10 cartola directorio (ficha socio) | `55ccd66` | 343 passed | OK (`index-U0zZ0ZEB.js`) | `M10DirectorioCartolaTest`; API `GET /api/directorio/socios/{id}/cartola/*`; Playwright cierre (ver fila Playwright) |
| M13 export cartola directorio (`CARTOLA_SOCIO`) | `be63253` + cierre E2E | 343 passed | OK | `M13DirectorioCartolaExportTest`; Playwright: revocación matriz + 403 descarga sin bytes + lectura cartola |
| M05 escolaridad BEN-04 (flujo socio + directorio) | `7cbf641` | 349 passed | OK (`index-D9b6BM7q.js`) | `M05BeneficioEscolaridadFlujoTest` (8 %, rechazo sin certificado, edad 24 inclusiva con `fecha_evaluacion_edad`); `PERIODO_ESCOLAR` duplicados; `E2E_M05_ESCOLARIDAD_OK folio=BEN-2026-001 importe=32000` |
| M05 fallecimiento familiar BEN-06 | `e5b1218` | 349 passed | OK | `M05BeneficioFallecimientoFlujoTest` (25 %, M03 histórico al evento, sin inferir ficha); `E2E_M05_FALLECIMIENTO_OK folio=BEN-2026-002 importe=100000`; regresión `E2E_M05_BENEFICIOS_NACIMIENTO_OK` (`prepare_e2e_m05_beneficios.php`, SQLite `8001`) |
| M05 enfermedad catastrófica BEN-08 | `19191bb` | 355 passed | OK (`index-8zZHTUnJ.js`) | `M05BeneficioEnfermedadCatastroficaFlujoTest` (100 %, doc. clínico privado, bitácora sin contenido clínico); `E2E_M05_ENFERMEDAD_OK importe=400000` |
| M05 catástrofe/siniestro BEN-09 | `a7e492d` | 355 passed | OK | `M05BeneficioCatastrofeFlujoTest` (50 %, FIBE/DIDECO, fuente no admitida); `E2E_M05_CATASTROFE_OK importe=200000` |
| M05 fallecimiento afiliado BEN-07 | `ee95687` | 356 passed | OK | `M05BeneficioFallecimientoAfiliadoFlujoTest` + `prepare_e2e_m05_ben07_cierre.php` → `E2E_M05_BEN07_CIERRE_OK`; base backend `8030217` |
| M05 subsanación beneficio BEN-10 · PV-10 sintética | `37ea319` | 356 passed | OK (`index-DHebbwyd.js`) | `M05BeneficioSubsanacionFlujoTest` (M14 congelada en reenvío escolaridad); API/UI socio; `prepare_e2e_m05_subsanacion.php` → `E2E_M05_SUBSANACION_OK`; **PV-10 productiva pendiente** |
| M05 votación colegiada BEN-11 · PV-03 sintética | `50cd2db` | 359 passed | OK (`index-BQCKLJrP.js`) | `M05BeneficioVotacionColegiadaTest` (duplicado, 403, rev. obsoleta); API `POST .../votar` (`beneficios.solicitud.votar`); resolución con quórum/evidencia en transacción; `M05_PV03_COLEGIADA_SYNTH=1` al servir E2E; **PV-03 productivo (quórum/roles/visación) pendiente** |
| M09 bloqueo pago tercero BEN-07 · PAG-05 | `27d010f` | 363 passed | OK (`index-BQCKLJrP.js`) | `M09PagoTerceroBloqueoTest` (destinatario no vinculado, autorización obsoleta, orden legada, regresión M05 ordinario); visar/registrar validan `m09_entrega_destinatario_privado` |
| M09 circuito pago tercero sintético · PAG-07/PAG-08 | `20a3eb2` | 367 passed | OK (`index-BQCKLJrP.js`) | `M09PagoTerceroCircuitoSynthTest`; `GET .../pago-tercero-sintetico` con `M09_PAGO_TERCERO_SYNTH=1`; idempotencia, rollback M12, cambio destinatario → nueva visación; **`M09_PAGO_TERCERO_SYNTH` obligatorio al servir E2E** |
| M03 vigencia directorio · PV-01 sintética · VIG-02/03/07 | `4914d06` | 370 passed | OK (`index-BQCKLJrP.js`) | `M03VigenciaDirectorioTest`; API directorio baja/reactivación/rechazo; E2E `E2E_M03_VIGENCIA_OK`; matriz [`M03_ESTADO_CAR_VIG.md`](M03_ESTADO_CAR_VIG.md); **PV-M03-01 productivo pendiente** |
| M03 UI ficha socio · vigencia/historial · VIG-11 | `2937f9d` | 374 passed | OK (`index-CdpL5nct.js`) | `SocioFichaCargasPanel`; `GET …/historial-vigencia`; E2E **`E2E_M03_VIGENCIA_UI_OK`** (móvil+escritorio, perfil solo consulta) |
| M02→M03 incorporación · CAR-09/10 · VIG-01 | `dc689a7` | 374 passed | OK | `IncorporacionM03CargaTest`; aprobación idempotente; `M02_FALLO_MATERIALIZACION_CARGA`; `fecha_efectiva` futura → carga `programada` |
| M02→M03 incorporación UI · CAR-03 · VIG-01 | **`2e750f8`** | 378 passed | OK (`index-BLNRYrBJ.js`) | `prepare_e2e_m02_socio_incorporacion.php`; **`E2E_M02_M03_INCORPORACION_UI_OK`**; errores por fila; `inc-fecha-efectiva-afiliacion` |
| M03 alta posterior · VIG-04/VIG-05 · PV-M03-02 | **`e80441a`** | 378 passed | OK | `M03AltaCargaDirectorioTest`; `POST …/cargas`; **`VERIFY_M03_ALTA_CONCURRENTE_OK`** (2 clientes `curl`, 1 servidor; sin solapamiento SQLite acreditado) |
| M03 backfill legado · VIG-10 · PV-M03-10 | **`5f6831c`** | 382 passed | OK (`index-DoWnvmKa.js`) | `m03:backfill-cargas-legado`; **`VERIFY_M03_VIG10_OK`**; **PV-11/PV-13 pendientes** |
| M03 cierre verificación local · VIG-04/06 | **224cfdf** + E2E | **387** passed (Ghostty) | OK (`index-Dk9E68xN.js`) | **`overlap_demostrado`** · **`E2E_M03_RECTIFICACION_RUN_OK`** · **`E2E_M03_VIGENCIA_OK`** |
| M02 SOC vigencia/carencia · pp. 8–9/22 | **e9cdcb6** | **395** passed | — | SOC-01…04,06 `M02SocVigenciaCarenciaTest` |
| M02 SOC-05 reingreso · pp. 9–10 | **`851820a`** | 398 passed | — | `M02ReingresoRrhhTest`; `POST …/reingreso`; intervalos + `M02ConsultaAfiliacionService` |
| M02 SOC-07 entrega RR.HH. · p. 22–23 | **`9af14ed`** | **399** passed | — | `M02EntregaRrhhTest`; **FV-05/PV-12** municipales pendientes |
| M02 SOC-08/10 permisos consulta · RNF-01 | **`63517a3`** | 402 passed | — | `M02SocPermisosConsultaTest`; `M02AccesoM11`; API socio ficha/comprobante |
| M02 SOC-09 backfill socios legados · RNF-03 | **`3f963ce`** | **404** passed | — | `M02Soc09BackfillLegadoTest`; `m02:backfill-socios-legado`; motor municipal pendiente |
| M02 INC-09 rechazo y aviso · FV-04 | **`8f428e1`** | **405** passed | OK (`index-sefTggdN.js`) | `M02Inc09RechazoAvisoTest`; M15 `INCORPORACION_RECHAZADA`; correo sim `fallo_transitorio`; **FV-04 productivo pendiente** |
| M02 SOC-11 incorporación UI rechazo · móvil+escritorio | **`8d8c2c9`** | 405 passed | OK (`index-sefTggdN.js`) | `prepare_e2e_m02_soc11.php`; **`E2E_M02_SOC11_INCORPORACION_RECHAZO_OK`** |
| M02 INC-05/06 ventana e idempotencia · RN-02/RNF-03 | **`cb42fd4`** | **409** passed | OK (`index-sefTggdN.js`) | `M02IncorporacionInc0506Test`; zona `America/Santiago`; **PV-02 productivo pendiente** |
| M02 INC-10/11 concurrencia y rollback · RNF-03 | **`95e45b9`** | 409 passed | OK | `M02IncorporacionInc1011Test`; **`VERIFY_M02_INC10_OK`**; M12 + CAR-10 |
| M02 INC-10 solapamiento dual proceso · RNF-03 | **`dfa52df`** | **452** passed | — | `M02IncorporacionInc10DualTest` + `M02IncorporacionResolucionBarrera`; worker `m02_inc10_worker.php`; traza `overlap_demostrado` |
| M03 CAR-01 aprobación sin cargas · VIG-09 alcance API | **`dfa52df`** | 452 passed | — | `IncorporacionM03CargaTest::car01_*`; `M03VigenciaAccesoAlcanceTest` |
| M03 VIG-07 rechazo propuesta UI · ficha socio | **`0838e14`** | 452 passed | OK (`index-DO93poAg.js`) | `SocioFichaCargasPanel`; propuesta PENDIENTE→`rechazar-cambio`; **`E2E_M03_VIGENCIA_UI_OK vig07=rechazo`** |
| **M01 sesión web CP01–CP07 (API)** | `35c4a69` | **417** passed | OK (`index-CxcHgqAQ.js`) | `M01SesionWebCpTest` CP01–CP07; expiración con reloj controlado; `VITE_M01_SESION_WEB`; **activación/recuperación/corte productivos pendientes** ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)) |
| **M01 sesión web CP01–CP07 (Playwright)** | *(commit local 1)* | 419 passed | OK | `prepare_e2e_m01_sesion_web.php` → SQLite `m01_sesion_web_e2e.sqlite`; `M01_SESION_WEB=1` + `SANCTUM_STATEFUL_DOMAINS`; **`E2E_M01_SESION_WEB_OK`** socio+directorio cookie, recarga, ruta directiva bloqueada, logout en dos pestañas |
| **M01 CP08 · cambio contraseña autenticado** | `183586e` | **419** passed | OK (`index-D79zs4Bh.js`) | `M01CambioContrasenaCpTest` + `POST /api/auth/password`; UI `CambioContrasenaPanel`; `m01_auth_version` + revocación Bearer/sesiones; **`E2E_M01_CAMBIO_CONTRASENA_OK`** |
| **M01 CP09–CP10 · invitación y activación** | **`90dc85b`** | **426** passed (1 skipped) | OK (`index-rovzjMJ-.js`) | `M01InvitacionActivacionCpTest`; alta `INVITADA` + reemisión M11; enlace propósito/vencimiento/uso único; `EnsureM01SocioPostulanteLimitado`; **`E2E_M01_INVITACION_OK`** (mismo `users.id`); **PV-08 productivo pendiente** |
| **M01 CP11–CP13 · recuperación pública** | **`4b5bd96`** | 426 passed (1 skipped) | OK (`index-rovzjMJ-.js`) | `M01RecuperacionCpTest`; 202 uniforme + cola + correo sim; confirmación con `M01RevocacionCredencialService`; **`E2E_M01_RECUPERACION_OK`** |
| **M01 CP14 · carrera sesión y revocación** | **`99cc4c2`** → CP12 fix | **466** passed | OK | `M01CarreraSesionCpTest`; **CP12** sincroniza `traza_*_confirm_prehttp` antes de HTTP; worker `ultima_fase`; suite **466** estable |
| **M01 CP15 · correo simulado en cola** | **`df86665`** | 432 passed | OK | `M01CorreoEntregaCpTest`; `m01:procesar-correo-sim`; REINTENTO sin nuevo enlace; INCIERTA/dedup; vencimiento purga sello; **remitente/proveedor productivo pendiente** |
| **M01 CP16 · recuperación asistida** | **`35f0bc3`** | **439** passed | OK (`index-rovzjMJ-.js`) | `M01RecuperacionAsistidaCpTest`; permiso `seguridad.cuenta.recuperacion_asistida` + evidencia M11 + idempotencia; enlace `REC_ASIST` al nuevo contacto; Presidencia vía M11; suspendida conserva bloqueo; **PV-08 productivo pendiente** |
| **M01 CP17 · privacidad y navegador** | **`ce8712f`** | 447 passed | OK | `M01PrivacidadNavegadorCpTest`; `M01CabecerasPrivacidadAuth` (`Cache-Control: no-store`); **`E2E_M01_PRIVACIDAD_NAVEGADOR_OK`** 360/768/1920 px; HTTPS municipal pendiente |
| **M01 CP18 · límites compartidos** | **`a575634`** | 447 passed | OK (`index-rovzjMJ-.js`) | `M01LimitesCompartidosCpTest` + worker `m01_limites_worker.php`; tabla `m01_limite_contadores`; 5/30 login·15m, 15/3 recuperación; 503 sin enlaces si limitador caído; **PV-13 almacén pendiente** |
| **M01 CP19 · transición cookies y retorno** | **`ab7a75b`** | 447 passed | OK (`index-rovzjMJ-.js`) | `M01TransicionCookiesCpTest`; inventario `GET /auth/transicion/inventario-sintetico` (sin valores); cookie+CSRF + Bearer legado; **`E2E_M01_SESION_WEB_OK`** + **`E2E_M01_CAMBIO_CONTRASENA_OK`** (`8022`/`5175`); **PV-14 corte productivo pendiente** |

### Última salida PHPUnit

```
Tests:    447 passed (3264 assertions)
Duration: ~55s
```

### Playwright (entregas 2026-12-02)

| Escenario | Salida clave |
|-----------|----------------|
| Cartola salud M10 (`prepare_e2e_m10_cartola_salud.php`) | `E2E_M10_CARTOLA_SALUD_OK` |
| Cartola aportes M10 (`prepare_e2e_m10_cartola_aportes.php`, CON-09) | `E2E_M10_CARTOLA_APORTES_OK` |
| Export cartola salud M13 (`prepare_e2e_m10_cartola_salud.php`) | `E2E_M13_CARTOLA_EXPORT_SALUD_OK` |
| Export CON-09 M13 (`prepare_e2e_m13_cartola_export_con09.php`, XLSX Salud+Aportes «En revisión») | `E2E_M13_CARTOLA_EXPORT_CON09_OK` / `VERIFY_M13_EXPORT_CON09_OK` |
| Configuración M14 (`prepare_e2e_m14_configuracion.php`) | `E2E_M14_CONFIGURACION_OK` |
| Piloto M07 | `E2E_M07_PILOTO_PERMISOS_OK` |
| M07 abono + auditoría M12 | `E2E_M07_M12_AUDITORIA_ABONO_OK` |
| Auditoría M12 | `E2E_M12_AUDITORIA_OK` |
| Bonos Invierno M06 (`prepare_e2e_m06_bonos_invierno.php`) | `E2E_M06_BONOS_INVIERNO_OK` / `VERIFY_M06_BONOS_HTTP_OK` |
| Bonos → Finanzas → Cartola M06 | `E2E_M06_FINANZAS_CARTOLA_OK` (2×50.126, avance parcial, `PROCESADA`) |
| Navidad importación M06 (`prepare_e2e_m06_navidad_importacion.php`) | `VERIFY_M06_NAVIDAD_HTTP_OK` + `E2E_M06_NAVIDAD_IMPORTACION_OK` (errores bloquean confirmar; válido 100.252 CLP; caja en PHPUnit) |
| Vacaciones M05/M06 (`prepare_e2e_m05_m06_vacaciones.php`, `e2e-m05-m06-vacaciones.mjs`) | `VERIFY_M05_M06_VACACIONES_HTTP_OK` + `E2E_M05_M06_VACACIONES_OK hash_xlsx_elena=c02af2fec46e628109c3a317e34bb632aee44af583abda8526c38f2b8d71861b importe=60151` |
| M06 LIQ-08/10/11 HTTP (`prepare_e2e_m06_liq081011.php`, `verify_e2e_http_m06_liq081011.php`, `e2e-m06-liq081011-http.mjs`, API `8015`) | **`VERIFY_M06_LIQ081011_HTTP_OK`** + `E2E_M06_LIQ08_OK block=409_ORDEN_M09_HABILITADA invalidar=ANULADA close=200 partida_id=1` + `E2E_M06_LIQ10_OK acreditado_clp=50126 dup_ok=1 rectificacion_id=1 partida_id=4 movimiento_id=1` + `E2E_M06_LIQ11_OK rotulo_pre=PRELIMINAR rotulo_def=DEFINITIVA importe_acreditado_clp=0 version_estable=2` |
| M05 BEN-01 catálogo portal (`prepare_e2e_m05_ben01_catalogo.php`, `e2e-m05-ben01-catalogo-portal.mjs`, `M05_E2E_SKIP_PREPARE=1`) | **`E2E_M05_BEN01_CATALOGO_PORTAL_OK navidad=cerrada_sin_postular nacimiento=postulable`** |
| Aporte municipal M08 (`prepare_e2e_m08_aporte_municipal.php`, `e2e-m08-aporte-municipal.mjs`) | `VERIFY_M08_APORTE_MUNICIPAL_HTTP_OK` + `E2E_M08_APORTE_MUNICIPAL_OK socios=54 importe=15120000 recibido=15000000 utm_sintetica=70000` (2 recepciones $8M+$7M; idempotencia; caja +2 ingresos) |
| Notificaciones M15 (`prepare_e2e_m15_notificaciones.php`, `e2e-m15-notificaciones.mjs`) | `E2E_M15_NOTIFICACIONES_OK avisos=2 contador_antes=2` (beneficio resuelto + pago acreditado; lectura y aislamiento titular) |
| Bandeja antigüedad M15 (`prepare_e2e_m15_antiguedad.php`, `e2e-m15-antiguedad.mjs`) | `VERIFY_M15_ANTIGUEDAD_HTTP_OK` + `E2E_M15_ANTIGUEDAD_OK folio=SAL-E2E-ANTIG nivel=SEGUIMIENTO` |
| M15 CP18 accesibilidad (`e2e-m15-cp18-accesibilidad.mjs`, API `18190`, Vite `5188`) | **`E2E_M15_CP18_OK viewports=360,768,1920`** — teclado Tab, contador encabezado, nivel legible |
| Escalación M15 (`prepare_e2e_m15_escalacion.php`, `e2e-m15-escalacion.mjs`) | `E2E_M15_ESCALACION_OK folio=SAL-E2E-ANTIG` (avisos `ESCALACION_ANTIGUEDAD` en `/directorio/notificaciones`) |
| Reserva cupo M04 RN-07 (`prepare_e2e_m04_reserva_cupo.php`, `verify_e2e_http_m04_reserva.php`, `e2e-m04-reserva-cupo.mjs`) | `VERIFY_M04_RESERVA_HTTP_OK disponible=7000` + `E2E_M04_RESERVA_CUPO_OK consumo=143000 reservado=0` |
| Rectificación reembolso salud M09 (`prepare_e2e_m09_rectificacion_reembolso.php`, `verify_e2e_http_m09_rectificacion.php`, `e2e-m09-rectificacion-reembolso.mjs`) | `VERIFY_M09_RECTIFICACION_HTTP_OK consumo=120000` + `E2E_M09_RECTIFICACION_REEMBOLSO_OK consumo=120000 disponible=30000 estado=REVERTIDO` |
| Cartola directorio M10 + export M13 (`prepare_e2e_m10_m13_directorio_cartola.php`, `e2e-m10-m13-directorio-cartola.mjs`) | **`E2E_M10_M13_DIRECTORIO_CARTOLA_OK socio=1 reporte=af81f6ba-e17e-461e-8f97-38cdd959bdf9 descarga_revocada=403 lectura_cartola=200`** — filtros Salud/Ayudas; 404 ajeno; export hasta `LISTO`; admin `admin.pol@synth` publica matriz sin `reportes.reporte.exportar` (FUNCIONAL_REF); revisor **sin re-login** recibe 403 sin bytes; lectura cartola 200 |
| P06 Finanzas rectificación UI (`prepare_e2e_m09_p06_rectificacion.php`, `e2e-m09-p06-rectificacion.mjs`) | `E2E_M09_P06_RECTIFICACION_OK consumo=120000 disponible=30000 contramovimiento=2` (formulario pantalla; 403 socio; cartola REVERTIDO) |
| M02 incorporación UI (`prepare_e2e_m02_incorporacion.php`, `e2e-m02-incorporacion.mjs`) | `E2E_M02_INCORPORACION_OK` (aprobación única → socio + 2 cargas) |
| M02→M03 incorporación socio UI (`prepare_e2e_m02_socio_incorporacion.php`, `e2e-m02-m03-incorporacion-ui.mjs`, `M03_PV01_VIGENCIA_SYNTH=1`) | **`E2E_M02_M03_INCORPORACION_UI_OK folio=000001 socio=3 CAR-03 VIG-01`** — carga incompleta por fila; `fecha_efectiva` 2027-03-01; PROGRAMADA/VIGENTE |
| M01 sesión web cookie (`prepare_e2e_m01_sesion_web.php`, `e2e-m01-sesion-web.mjs`, SQLite `m01_sesion_web_e2e.sqlite`) | **`E2E_M01_SESION_WEB_OK socio+directorio cookie reload logout_2_pestanas`** — cuentas demo socio/directorio; sin Bearer en login web; API puertos libres (ej. `8022`/`5175`) |
| M01 CP08 cambio contraseña (`e2e-m01-cambio-contrasena.mjs`; **misma SQLite** que sesión; `M01_E2E_SKIP_PREPARE=1` si el servidor ya usa la DB preparada) | **`E2E_M01_CAMBIO_CONTRASENA_OK cp08=web+bearer+relogin`** — fallo con clave incorrecta conserva sesión; cambio válido revoca 2ª pestaña + token previo |
| M01 CP09–CP10 invitación (`prepare_e2e_m01_invitacion.php`, `e2e-m01-invitacion-incorporacion.mjs`, SQLite `m01_invitacion_e2e.sqlite`, ej. `8024`/`5176`) | **`E2E_M01_INVITACION_OK`** — activación UI (`#t=`); postulación API; aprobación directorio; cartola 403 pre-socio |
| M01 CP11–CP13 recuperación (`prepare_e2e_m01_sesion_web.php`, `e2e-m01-recuperacion.mjs`; `m01:procesar-recuperaciones` tras POST; `8022`/`5175`) | **`E2E_M01_RECUPERACION_OK cp11-13=web+relogin`** — sesión previa revocada; nueva clave; login con contraseña anterior 422 |
| M01 CP14–CP12 concurrencia (PHPUnit `M01CarreraSesionCpTest`, workers `m01_carrera_worker.php`, barrier `M01_CONCURRENCIA_*`) | Barrera dual-proceso; **`php vendor/bin/phpunit --filter M01CarreraSesionCpTest`** |
| M01 CP15 correo cola (PHPUnit `M01CorreoEntregaCpTest`) | `M01_CORREO_SIM_MODO=fallo_transitorio|respuesta_perdida|aceptar`; **`php artisan m01:procesar-correo-sim`** |
| M01 CP16 recuperación asistida (PHPUnit `M01RecuperacionAsistidaCpTest`) | `POST .../cuentas/{id}/recuperacion-asistida` + resolver + `POST /api/auth/recuperacion-asistida/confirmar` |
| M01 CP17 privacidad (`prepare_e2e_m01_sesion_web.php` + token CP17 en meta, `e2e-m01-privacidad-navegador.mjs`, `8022`/`5175`) | **`E2E_M01_PRIVACIDAD_NAVEGADOR_OK viewports=360,768,1920`** — foco teclado; `Cache-Control` sin store; `https_local=no_tls`; hosting municipal pendiente |
| M01 CP18 límites compartidos (PHPUnit + worker; SQLite `m01_limites_cp.sqlite`) | **`php vendor/bin/phpunit --filter M01LimitesCompartidosCpTest`** — instancias A/B alternas + worker; reapertura 15 min; recuperación IP·15 |
| M01 CP19 transición (`M01TransicionCookiesCpTest`; E2E sesión/cambio clave `e2e-m01-sesion-web.mjs`, `e2e-m01-cambio-contrasena.mjs`) | **`E2E_M01_SESION_WEB_OK`** + **`E2E_M01_CAMBIO_CONTRASENA_OK`** (`8022`/`5175`); 3 tests PHPUnit inventario/revocación/retorno |
| M02 SOC-11 rechazo incorporación (`prepare_e2e_m02_soc11.php`, `e2e-m02-soc11-incorporacion-rechazo.mjs`, SQLite `m02_soc11_e2e.sqlite`) | **`E2E_M02_SOC11_INCORPORACION_RECHAZO_OK folio_movil=000001 folio_escritorio=000002`** — regresión aprobación/rechazo (INC-09/SOC-11) |
| M02 INC-10 resolución concurrente (`prepare_e2e_m02_incorporacion_concurrente.php`, `verify_m02_incorporacion_resolucion_concurrente.php`) | **`VERIFY_M02_INC10_OK folio=000001`** — dos revisores; un 200 y un 422 |
| M05 escolaridad BEN-04 (`prepare_e2e_m05_beneficios.php`, `e2e-m05-escolaridad.mjs`, `M05_E2E_SKIP_PREPARE` opcional) | `E2E_M05_ESCOLARIDAD_OK folio=BEN-2026-001 importe=32000` |
| M05 fallecimiento BEN-06 (mismo prepare + `e2e-m05-fallecimiento.mjs`) | `E2E_M05_FALLECIMIENTO_OK folio=BEN-2026-002 importe=100000` |
| M05 nacimiento regresión (mismo prepare; carga `22.222.222-2` vigente) | `E2E_M05_BENEFICIOS_NACIMIENTO_OK folio=BEN-2026-001` |
| M05 enfermedad BEN-08 (`e2e-m05-enfermedad.mjs`) | `E2E_M05_ENFERMEDAD_OK importe=400000` |
| M05 catástrofe BEN-09 (`e2e-m05-catastrofe.mjs`) | `E2E_M05_CATASTROFE_OK importe=200000` |
| M05 regresión nacimiento/escolaridad/fallecimiento (`e2e-m05-beneficios-regresion.mjs`) | `E2E_M05_REGRESION_OK` |
| M05 BEN-07 cierre fallecimiento afiliado (`prepare_e2e_m05_ben07_cierre.php`, `e2e-m05-fallecimiento-afiliado-cierre.mjs`, SQLite aislada) | **`E2E_M05_BEN07_CIERRE_OK sin_verificar=1 motivo=DESTINATARIO_SIN_VERIFICAR con_verificado=2 entrega=1 M09_LIMITE=registrarTransferencia_no_consume_m09_entrega_destinatario_privado`** |
| M05 BEN-10 subsanación beneficio (`prepare_e2e_m05_subsanacion.php`, `e2e-m05-subsanacion.mjs`, socio → observación → reenvío UI) | **`E2E_M05_SUBSANACION_OK folio=BEN-2026-001 revision_expediente=2 importe=32000`** |
| M05 BEN-11 votación colegiada (`prepare_e2e_m05_ben11.php`, `e2e-m05-ben11-votacion.mjs`, SQLite `8001`, `M05_PV03_COLEGIADA_SYNTH=1`) | **`E2E_M05_BEN11_OK folio=BEN-2026-001 revision=2 votos_r1=2 entrega=1`** — reproducción: `cd backend && php scripts/prepare_e2e_m05_ben11.php && M05_PV03_COLEGIADA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001` (otra terminal: Vite `5174`) → `cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5174 node scripts/e2e-m05-ben11-votacion.mjs` |
| M09 BEN-07 pago tercero (`prepare_e2e_m09_ben07_pago.php`, `e2e-m09-ben07-pago-circuito.mjs`, SQLite `8001`, `M09_PAGO_TERCERO_SYNTH=1`) | **`E2E_M09_BEN07_PAGO_OK entrega=1 orden=1 huella=6789 importe=200000`** — reproducción: `cd backend && M09_PAGO_TERCERO_SYNTH=1 php scripts/prepare_e2e_m09_ben07_pago.php && M09_PAGO_TERCERO_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001` → `cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m09-ben07-pago-circuito.mjs` |
| M03 vigencia baja/reactivación (`prepare_e2e_m03_vigencia.php`, `e2e-m03-vigencia-baja-reactivacion.mjs`, SQLite `8001`, `M03_PV01_VIGENCIA_SYNTH=1`) | **`E2E_M03_VIGENCIA_OK`** — baja 01/10/2026, reactivación 10/11/2026; consultas 30/09, 01/10, 09/11, 10/11; circuito M02 incorporación previo |
| M03 UI ficha socio (`e2e-m03-vigencia-ui.mjs`, Vite `5173` + API `8001`) | **`E2E_M03_VIGENCIA_UI_OK socio=3 carga=1 vig11=movil+escritorio`** — baja/reactivación en pantalla; consultor `m03.consulta@peralillo.demo` solo consulta; validación HTML5 móvil |
| M03 alta concurrente VIG-04 | Ghostty: **`VERIFY_M03_ALTA_CONCURRENTE_DUAL_OK overlap_demostrado`** + conflicto 200/409; barrera `at_recurso` |
| M03 E2E rectificación + vigencia | `e2e-playwright-evidencias.mjs` (`createRequire`); `run_m03_verificacion_local.sh` vigila PID+log Vite/API |
| M03 rectificación RUN VIG-06 | **`E2E_M03_RECTIFICACION_RUN_OK`** socio=3 carga=1 http=200 (`--e2e-rectificacion-only`) |
| M03 vigencia API E2E | **`E2E_M03_VIGENCIA_OK`** socio=3 (`--e2e-vigencia-only`) |
| M03 backfill legado VIG-10 (`prepare_e2e_m03_vig10_legado.php`, `verify_m03_vig10_backfill.php`, `M03_PV10_BACKFILL_SYNTH=1`) | **`VERIFY_M03_VIG10_OK motor=sqlite+artisan+m03:backfill-cargas-legado`** — pasadas 1/2 idempotentes en huella |

### M15 · avisos portal (flujo 1 · pp. 4, 9, 17, 22)

- Eventos **BENEFICIO_RESUELTO** (M05) y **PAGO_ACREDITADO** (M09): registro durable `m15_eventos_pendientes` en la misma transacción; proyección post-commit + `m15:recuperar-eventos-pendientes`.
- API socio: `GET/PATCH/POST .../notificaciones`; enlaces revalidados contra expediente/cartola; lectura con corte en “marcar todas”.
- UI: centro de notificaciones y contador en barra lateral (`useNotificacionesSocio`).
- Build: `index-6zTm-DtV.js` (vite build 2026-12-02 post-escalaciones).

### M15 · bandeja antigüedad A01 (p. 6–7, RF-20 sintético)

- `GET /api/directorio/alertas/antiguedad` (`notificaciones.alerta.consultar`); M04/M05/M02 con alcance de origen; umbrales demo en `bienestar.m15.umbrales_sinteticos`.
- UI `directorio/alertas-antiguedad`: filtros tipo/nivel, orden por días, contador de expedientes (distinto de avisos socio).
- CP02 umbrales: 19→Seguimiento, 20–30→Atención, 31+→Rezago.

### M15 · escalaciones persistentes (commit `81cf1d3`)

- Comando `m15:evaluar-escalaciones-antiguedad` (tarea con lease en `m15_escalacion_tarea`); dedup `m15_escalaciones_emitidas`; avisos `directorio` vía `GET /api/directorio/notificaciones`.
- Bitácora M12 `ESCALACION_ANTIGUEDAD_EMITIDA` / `CANCELADA`; revalidación cancela avisos sin tocar estados de trámite.
- **Pendiente productivo:** `bienestar.m15.escalaciones_productivas_pendientes` (scheduler/colas institucionales).

### M15 · correo de prueba (commit `df6d2dd`)

- Tabla `m15_entregas_correo`; `m15:procesar-entregas-correo`; transporte `M15CorreoTransporteSimulado` (`M15_CORREO_SIM`: `aceptar` | `fallo_transitorio` | `respuesta_perdida`).
- Estados: `ACEPTADA_PROVEEDOR`, `REINTENTO` (solo si proveedor rechazó), `INCIERTA` (sin reenvío automático), `CANCELADA`.
- **Pendiente productivo:** `correo_institucional_pendiente` (SMTP/API municipal real; deshabilitar `correo_prueba_habilitado` en producción).

### M08 · confirmación y recepción (2026-12-02)

- **Política sintética** en `local/testing` (`bienestar.m08`): cuota municipal, UTM y rectificaciones siguen en [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md) (PV-M08).
- API: `POST /api/directorio/aportes-municipales`, `POST .../{id}/confirmar`, `POST .../{id}/transferencias`; listado/detalle/historial y descarga respaldo transferencia.
- PHPUnit: CP11–CP15, CP17, CP18 (`M08TransferenciaAporteTest`, `M08ConfirmacionAporteTest`); rollback Finanzas/M12 en CP14/CP15.
- Build frontend: `vue-tsc -b && vite build` OK (`index-CIQFV9fU.js` tras cambio UI M08).

### Comandos de verificación

```bash
cd backend && php artisan test
cd frontend && npm run build
# M09 P06 rectificación UI
cd backend && php scripts/prepare_e2e_m09_p06_rectificacion.php
php backend/scripts/serve_e2e_sqlite.php backend/database/m09_p06_rectificacion_e2e.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m09-p06-rectificacion.mjs
# M09 rectificación reembolso salud
cd backend && php scripts/prepare_e2e_m09_rectificacion_reembolso.php
php backend/scripts/serve_e2e_sqlite.php backend/database/m09_rectificacion_reembolso_e2e.sqlite 8001
php backend/scripts/verify_e2e_http_m09_rectificacion.php http://127.0.0.1:8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m09-rectificacion-reembolso.mjs
# M04 reserva cupo RN-07
cd backend && php scripts/prepare_e2e_m04_reserva_cupo.php
php backend/scripts/serve_e2e_sqlite.php backend/database/m04_reserva_cupo_e2e.sqlite 8001
php backend/scripts/verify_e2e_http_m04_reserva.php http://127.0.0.1:8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m04-reserva-cupo.mjs
# M10 cartola salud
cd backend && php scripts/prepare_e2e_m10_cartola_salud.php
DB_DATABASE=.../m10_cartola_salud_e2e.sqlite php artisan serve --port=8001
cd frontend && npm run dev -- --port=5173
node scripts/e2e-m10-cartola-salud.mjs
# M10 cartola aportes
cd backend && php scripts/prepare_e2e_m10_cartola_aportes.php
DB_CONNECTION=sqlite DB_DATABASE=.../m10_cartola_aportes_e2e.sqlite php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
node scripts/e2e-m10-cartola-aportes.mjs
# M13 export cartola salud
cd backend && php scripts/prepare_e2e_m10_cartola_salud.php
DB_CONNECTION=sqlite DB_DATABASE=.../m10_cartola_salud_e2e.sqlite php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
node scripts/e2e-m13-cartola-export-salud.mjs
# M13 export CON-09 (S-02 · salud + aportes en revisión; escribe database.sqlite)
cd backend && php scripts/prepare_e2e_m13_cartola_export_con09.php
cd backend && php artisan optimize:clear
# Servidor con escritura SQLite (tokens Sanctum); verificar antes de Playwright:
php backend/scripts/verify_e2e_http_m13.php http://127.0.0.1:8001
cd backend && php artisan serve --host=127.0.0.1 --port=8001   # terminal 1
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host=127.0.0.1 --port=5173   # terminal 2
cd frontend && NODE_PATH=../docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m13-cartola-export-con09.mjs
# M14 configuración + agenda (reemplaza database.sqlite)
cd backend && php scripts/prepare_e2e_m14_configuracion.php && php artisan optimize:clear
cd backend && php artisan serve --host=127.0.0.1 --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
cd frontend && M14_E2E_SKIP_PREPARE=1 NODE_PATH=../docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m14-configuracion.mjs
# M10 directorio cartola + M13 export desde ficha socio
cd backend && php scripts/prepare_e2e_m10_m13_directorio_cartola.php
php backend/scripts/serve_e2e_sqlite.php backend/database/m10_m13_directorio_cartola_e2e.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
cd frontend && NODE_PATH=../docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 node scripts/e2e-m10-m13-directorio-cartola.mjs
# M03 vigencia directorio (API; requiere M02 prepare + M11 matriz en SQLite)
cd backend && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m03-vigencia-baja-reactivacion.mjs
# M03 UI vigencia (reiniciar API tras prepare; Vite en 5173)
cd backend && M03_PV01_VIGENCIA_SYNTH=1 php scripts/prepare_e2e_m03_vigencia.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m03-vigencia-ui.mjs
# M02→M03 incorporación UI (CAR-03, VIG-01)
cd backend && php scripts/prepare_e2e_m02_socio_incorporacion.php
M03_PV01_VIGENCIA_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5174 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m02-m03-incorporacion-ui.mjs
# M02 INC-10 resolución concurrente
cd backend && php scripts/prepare_e2e_m02_incorporacion_concurrente.php
php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
php scripts/verify_m02_incorporacion_resolucion_concurrente.php http://127.0.0.1:8001
# M01 sesión web + CP08 (SQLite aislada; no mezclar prepare con servidor vivo)
cd backend && php scripts/prepare_e2e_m01_sesion_web.php
M01_SESION_WEB=1 php scripts/serve_e2e_sqlite.php database/m01_sesion_web_e2e.sqlite 8022
cd frontend && VITE_M01_SESION_WEB=true VITE_DEV_API_TARGET=http://127.0.0.1:8022 npm run dev -- --host=127.0.0.1 --port=5175 --strictPort
cd frontend && M01_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8022 E2E_WEB_BASE=http://127.0.0.1:5175 node scripts/e2e-m01-sesion-web.mjs
# CP08 (re-prepare solo si CP08 alteró claves; o reiniciar serve tras prepare)
cd frontend && M01_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8022 E2E_WEB_BASE=http://127.0.0.1:5175 node scripts/e2e-m01-cambio-contrasena.mjs
# M01 CP09–CP10 invitación + incorporación (prepare y serve en terminales distintas)
cd backend && php scripts/prepare_e2e_m01_invitacion.php
M01_SESION_WEB=1 php scripts/serve_e2e_sqlite.php database/m01_invitacion_e2e.sqlite 8024
cd frontend && VITE_M01_SESION_WEB=true VITE_DEV_API_TARGET=http://127.0.0.1:8024 npm run dev -- --host=127.0.0.1 --port=5176 --strictPort
cd frontend && M01_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8024 E2E_WEB_BASE=http://127.0.0.1:5176 node scripts/e2e-m01-invitacion-incorporacion.mjs
# M01 CP11–CP13 recuperación (reiniciar serve tras prepare si aplica)
cd backend && php scripts/prepare_e2e_m01_sesion_web.php
M01_SESION_WEB=1 php scripts/serve_e2e_sqlite.php database/m01_sesion_web_e2e.sqlite 8022
cd frontend && VITE_M01_SESION_WEB=true VITE_DEV_API_TARGET=http://127.0.0.1:8022 npm run dev -- --host=127.0.0.1 --port=5175 --strictPort
cd frontend && M01_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8022 E2E_WEB_BASE=http://127.0.0.1:5175 node scripts/e2e-m01-recuperacion.mjs
# M01 CP17 privacidad (prepare incluye token activación CP17; `M01_CORREO_PURGA_SELLO=0` con `M01_SESION_WEB=1` en serve)
cd backend && php scripts/prepare_e2e_m01_sesion_web.php
M01_SESION_WEB=1 php scripts/serve_e2e_sqlite.php database/m01_sesion_web_e2e.sqlite 8022
cd frontend && VITE_M01_SESION_WEB=true VITE_DEV_API_TARGET=http://127.0.0.1:8022 npm run dev -- --host=127.0.0.1 --port=5175 --strictPort
cd frontend && M01_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8022 E2E_WEB_BASE=http://127.0.0.1:5175 node scripts/e2e-m01-privacidad-navegador.mjs
cd backend && php vendor/bin/phpunit
cd frontend && npm run build

# M06 LIQ-08/10/11 HTTP (reiniciar API tras prepare; puerto libre ej. 8015)
cd backend && php scripts/prepare_e2e_m06_liq081011.php
php artisan serve --host=127.0.0.1 --port=8015
cd backend && php scripts/verify_e2e_http_m06_liq081011.php http://127.0.0.1:8015
# o wrapper Node (M06_E2E_SKIP_PREPARE=1 si la DB ya está lista):
# cd frontend && M06_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8015 node scripts/e2e-m06-liq081011-http.mjs
# M05 BEN-01 catálogo portal (prepare + API; Vite con proxy a la API de pruebas)
cd backend && php scripts/prepare_e2e_m05_ben01_catalogo.php
php artisan serve --host=127.0.0.1 --port=8015
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8015 npm run dev -- --host 127.0.0.1 --port 5173
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8015 E2E_WEB_BASE=http://127.0.0.1:5173 node scripts/e2e-m05-ben01-catalogo-portal.mjs
# M02 SOC-11 / INC-09 UI (rechazo incorporación, SQLite aislada)
cd backend && php scripts/prepare_e2e_m02_soc11.php
php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
cd frontend && npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
cd frontend && M05_E2E_SKIP_PREPARE=1 E2E_API_BASE=http://127.0.0.1:8001 E2E_WEB_BASE=http://127.0.0.1:5173 \
  NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m02-soc11-incorporacion-rechazo.mjs
# M03 alta concurrente VIG-04 (reiniciar API con PV02)
cd backend && M03_PV02_RUN_CRUCE_SYNTH=1 php scripts/prepare_e2e_m03_alta_concurrente.php
M03_PV01_VIGENCIA_SYNTH=1 M03_PV02_RUN_CRUCE_SYNTH=1 php scripts/serve_e2e_sqlite.php database/database.sqlite 8001
php scripts/verify_m03_alta_concurrente.php http://127.0.0.1:8001
# M03 backfill legado VIG-10
cd backend && M03_PV10_BACKFILL_SYNTH=1 php scripts/prepare_e2e_m03_vig10_legado.php
M03_PV10_BACKFILL_SYNTH=1 php scripts/verify_m03_vig10_backfill.php
```

### Cierre M13 CON-09 (verificación)

- Siembra: `E2eHistorialCon09ApplicationSeeder::sembrarM13ExportCartolaCon09()` — CON-09 publicado + reverso S-02, reembolso salud propio.
- PHPUnit: hojas **Salud** y **Aportes**, último publicado 35.000 CLP, etiqueta **En revisión**, sin monto propio ni filas de terceros (40.000).
- Playwright (2026-12-02): `E2E_M13_CARTOLA_EXPORT_CON09_OK` — `prepare` copia a `database/database.sqlite`; `verify_e2e_http_m13.php` confirma `tiene_socio` y cartola; XLSX validado con celdas Salud/Aportes.

### M14 · configuración y agenda

- Resolución por **fecha civil America/Santiago** sin jobs: último hito `ACTIVAR`/`CERRAR` no cancelado con `fecha_desde ≤ referencia` define `VIGENTE` / `INACTIVA` / `PROGRAMADA`.
- `POST /api/directorio/configuracion/reglas/{regla}/cierres`: `configuracion.regla.publicar`, causal, evidencia, `revision_agenda_esperada`, `Idempotency-Key` → hito `CERRAR` + `REGLA_CERRADA` (M12, misma transacción).
- UI: **Programar cierre** en `ConfiguracionView.vue`. Tests `M14ConfiguracionAgendaVerTest` (VER-01 víspera/día activación, VER-02 vigente hoy, VER-03 cierre e historial).
- Playwright: simulación 50.126 CLP, publicación, cierre `2028-01-01`, agenda consultada → `E2E_M14_CONFIGURACION_OK`.
- PHPUnit CFG-08/09/11: hito único por fecha, idempotencia `CONFIG_PUBLICAR`, `IDEMPOTENCIA_CONFLICTO`, rollback si `M12BitacoraEscritor::forzarFalloEnPruebas`; dual proceso `m14_publicar_worker.php`.
- VER-01 frontera `America/Santiago`; VER-03 catálogo socio sin beneficio cerrado; VER-08 expediente M05 y partida M06 confirmada (`M14ConfiguracionVerIntegracionTest`).

### M05 · nacimiento socio (flujo 1)

- Catálogo: `GET /api/socio/beneficios/catalogo` (reglas **BENEFICIO** vigentes M14).
- Borrador → certificado → `POST .../previsualizar` → `POST .../enviar` con **Idempotency-Key** y versiones esperadas; **409** `REGLA_CAMBIADA` / `BASE_NO_VIGENTE` / `OTORGAMIENTO_DUPLICADO`.
- Ejemplo sintético: base **$400.000 × 20 % = $80.000** congelados en expediente **PENDIENTE** + `SOLICITUD_ENVIADA` M12.
- UI: `BeneficiosSocioView.vue` conectada a API.

```bash
php backend/scripts/prepare_e2e_m05_beneficios.php
cd backend && php artisan optimize:clear && php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
cd frontend && NODE_PATH=../docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m05-beneficios-nacimiento.mjs
```

- Playwright (2026-12-02): `E2E_M05_BENEFICIOS_NACIMIENTO_OK folio=BEN-2026-001`.

### M05 · directorio revisión (flujo 2)

- `GET/POST /api/directorio/beneficios/solicitudes`: bandeja paginada, `tomar` (PENDIENTE→EN_REVISION), `resolver` (observar/rechazar/aprobar) con acta sintética `evidencia_id=100`, Idempotency-Key.
- Aprobación: importe congelado, M12 `RESOLUCION_APROBADA`, entrega **`m09_entregas_beneficio`** `PENDIENTE_M09` (idempotente por solicitud).
- UI: `BeneficiosView.vue` (bandeja) + `BeneficioRevisionView.vue`.

```bash
php backend/scripts/prepare_e2e_m05_beneficios.php
# serve :8001 + Vite si se valida UI
NODE_PATH=../docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node frontend/scripts/e2e-m05-directorio-revision.mjs
```

- Playwright: `E2E_M05_DIRECTORIO_REVISION_OK folio=BEN-2026-001`.

### M09 · recibir y visar orden (M05→M09)

- Tabla **`m09_ordenes_pago`**, recepción idempotente de **`m09_entregas_beneficio`** → `CONFIRMADO_M09`, orden **$80.000** demo.
- API: `GET/POST /api/directorio/finanzas/entregas/{id}/recibir`, `GET /ordenes`, `POST /ordenes/{id}/visar` (revisión esperada + `Idempotency-Key`).
- Permisos M11: `finanzas.pago.consultar` y `finanzas.pago.visar` por separado; eventos M12 `ORDEN_RECIBIDA` / `ORDEN_VISADA`.
- UI: `FinanzasView.vue` (entregas pendientes + visación). Recibir/visar no alteran caja ni cupo salud.

```bash
php artisan test --filter=M09BeneficioFinanzasFlujoTest
cd frontend && npm run build
```

### M09→M10 · acreditar egreso y cartola ayudas

- `POST /api/directorio/finanzas/ordenes/{id}/registrar` (`finanzas.pago.registrar`): cuenta, referencia, fecha, comprobante privado, egreso `BENEFICIO_SOCIO`, `PAGADO_ACREDITADO`, M12 `PAGO_BENEFICIO_ACREDITADO`.
- Cartola socio: `GET /api/socio/cartola/movimientos?seccion=ayudas`; resumen `ayudas` en `/cartola/resumen`; UI `CartolaView.vue`.

```bash
php scripts/prepare_e2e_m09_beneficio_pago.php && php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8001   # database.sqlite del prepare
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
php scripts/verify_e2e_http_m09_beneficio.php http://127.0.0.1:8001
NODE_PATH=../docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m09-m10-beneficio-pago.mjs
```

- Playwright: `E2E_M09_M10_BENEFICIO_PAGO_OK` — aprobación → orden → visación → transferencia → cartola; aislamiento por socio.

### M06 · bonos masivos Invierno (flujo 1, desde `2cf90ef`)

- Liquidación: período, fecha de corte, respaldo privado; padrón M02 con hechos de elegibilidad (carencia / otorgamiento).
- Cálculo M14: regla `INVIERNO` 15 % sobre `BASE_INVIERNO_COMUN` 334.173 CLP → **50.126** por incluido; permisos `bonos.liquidacion.*` (M11).
- Validar → confirmar: huella SHA-256, `Idempotency-Key`, acta sintética 100, otorgamiento + M12 `LIQUIDACION_CONFIRMADA` sin movimientos de caja; `409 REVISION_CAMBIADA` / `VERSION_OBSOLETA` / `OTORGAMIENTO_DUPLICADO`.
- **Fuera de flujo 1:** despacho M09 e importación Excel (ver flujo 2).

```bash
cd backend && php artisan test --filter=M06BonosInviernoFlujoTest
cd frontend && npm run build
php scripts/prepare_e2e_m06_bonos_invierno.php && php artisan optimize:clear
DB_CONNECTION=sqlite DB_DATABASE=.../database/database.sqlite php artisan serve --host=127.0.0.1 --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
php scripts/verify_e2e_http_m06_bonos.php http://127.0.0.1:8001
NODE_PATH=../docs/evidencias-ea2/node_modules E2E_WEB_BASE=http://127.0.0.1:5173 node scripts/e2e-m06-bonos-invierno.mjs
```

- Playwright: `E2E_M06_BONOS_INVIERNO_OK` — UI crear → padrón → calcular → validar → confirmar; API idempotencia y versión obsoleta.

### M06 · despacho M09 y acreditación (flujo 2, desde `dfada09`)

- `POST .../liquidaciones/{id}/procesar` y `GET .../avance` · permiso `bonos.liquidacion.despachar` / consulta.
- Entregas M09 por partida incluida (origen `M06`, folio `M06-LIQ-*`), órdenes vinculadas a `liquidacion_partida_id`.
- Visar/registrar reutilizan M09; despacho y visación sin caja; acreditación actualiza avance (`CONFIRMADA` → `PROCESADA`).
- Escenario LIQ: 2×**50.126** CLP; recibir×2 → visar×2; acreditar 1 → avance 50.126/50.126; cartola ayudas; acreditar 2 → `PROCESADA`.
- **Próxima entrega:** importación Excel masiva.

```bash
cd backend && php artisan test --filter=M06BonosDespachoAcreditacionTest
php scripts/prepare_e2e_m06_bonos_invierno.php && php artisan optimize:clear
DB_CONNECTION=sqlite DB_DATABASE=.../database/database.sqlite php artisan serve --host=127.0.0.1 --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
NODE_PATH=../docs/evidencias-ea2/node_modules node scripts/e2e-m06-finanzas-cartola.mjs
```

### Pendientes M05 / productivos

- **PV-03** acta productiva (evidencia sintética 100 en local/testing).
- **PV-06** confirmación productiva de recepción conforme (cartola socio: solo lectura / PENDIENTE).
- **PV-09** *(mantener decisión productiva pendiente según plan maestro)*.
- **PV-10** subsanación socio tras observación.
- **BEN-04 escolaridad:** ventana de postulación municipal (decisión separada de la 1.ª quincena de abril como referencia de devengo/pago); calendario y criterio de edad 24 años / `fecha_evaluacion_edad` productivos; homologación `PERIODO_ESCOLAR` y categoría de estudio ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)).
- **BEN-06 fallecimiento:** vigencia histórica M03 en producción (fuentes distintas de `M03_SYNTH` E2E); unidad de otorgamiento `EVENTO` y parentesco acreditable.

## Matriz de cierre M04 / M09 / M10 (etapa 4 · productores)

| Módulo | Estado | Notas |
|--------|--------|-------|
| M04 cupo salud | `39183a1` | Proyección cupo + `CUPO_CONSUMIDO` M12 (`3873eeb`) |
| M09 finanzas / pago | `39183a1` | Egreso acreditado, recepción en `pagos`, bitácora M12 |
| M10 cartola salud | `773ed25` | API resumen/movimientos/detalle/recepción/colilla; `GET /cartola` compatible |
| M10 cartola aportes | `cd30e6c` | `GET /socio/cartola/aportes`, proyección M07, UI socio, 409 `revision_cartola` |
| M13 reportes socio | `a6dbc1b` | `POST/GET /socio/reportes`, XLSX salud+aportes, `revision_cartola`, M12 |

## Pendiente siguiente (independiente del bloque anterior)

- **M05 BEN-11 · PV-03 productivo:** quórum, roles colegiados y visación municipal (piloto cubierto en `50cd2db` con `M05_PV03_COLEGIADA_SYNTH` solo testing).
- **M06 flujo 3+:** importación Excel masiva, otros beneficios masivos.
- **M14 → M06 (tandas futuras):** ampliar catálogo de reglas masivas productivas (PV-04/05).
- **PV-04 / PV-05:** bases y redondeo productivos (marcados pendientes en UI y plantillas).
- **PV-06:** confirmación productiva de recepción conforme (solo lectura / PENDIENTE en esta entrega).
- Sección **ayudas/bonos** (M05/M06) en cartola.
- Cartola propia socio (`/api/socio/cartola`) sin cambio. Exportación cartola propia en producción: pendiente aprobación municipal.
- Activación productiva piloto M07 (`APORTES_PILOTO_PERMISOS_M11`) — aprobación municipal.