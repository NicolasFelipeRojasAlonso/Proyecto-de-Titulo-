# Estado de cierre por módulo (M01–M15)

**Corte de auditoría:** ref. implementación **`4a71b48`** (post-`a5a7afd` M06 LIQ-08/10/11); verificación E2E HTTP/UI registrada en cierre local 2026-12-03 (`feature/roles-permisos`).  
**Fuentes:** especificaciones en `modulos/M{01–15}_*_Especificacion_Integral.pdf`, evidencia en repositorio ([`M11_PLAN_AVANCE.md`](M11_PLAN_AVANCE.md), [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md), [`M02_ESTADO_SOC.md`](M02_ESTADO_SOC.md), [`M03_ESTADO_CAR_VIG.md`](M03_ESTADO_CAR_VIG.md)), PHPUnit **473 OK** / 3591 assertions en la corrida de cierre). Las 6 advertencias de esa corrida eran `unlink` de un SQLite de carrera que todavía no existía (`M01CarreraSesionCpTest` ×2, `M02IncorporacionInc10DualTest`, `M05BeneficioNacimientoEnvioDualTest`, `M14ConfiguracionPublicacionDualTest` ×2). Repetidas tras no borrar el archivo si no existe: **6 OK**, sin advertencias.

**Ámbito demo:** `local` / `testing`, datos sintéticos y flags `*_SYNTH` documentados en `config/bienestar.php`. **Productivo** ≠ bloqueo del piloto demo salvo casos sin evidencia aplicable al alcance demo.

**Integración INT-01 … INT-12** se documenta aparte (no suman al conteo de 15 módulos). Resumen al cierre: **12 V** en sintético ([`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md)).

---

## M01 · Autenticación y acceso

| Casos demo (spec CP) | Evidencia | Commit ref. | Resultado |
|----------------------|-----------|-------------|-----------|
| CP01–CP07 sesión web | `M01SesionWebCpTest` | `35c4a69` | OK |
| CP01–CP07 UI cookie | `E2E_M01_SESION_WEB_OK` | `ab7a75b` (CP19) | OK |
| CP08 cambio contraseña | `M01CambioContrasenaCpTest`, `E2E_M01_CAMBIO_CONTRASENA_OK` | `183586e` / `ab7a75b` | OK |
| CP09–CP10 invitación | `M01InvitacionActivacionCpTest`, `E2E_M01_INVITACION_OK` | `90dc85b` | OK |
| CP11–CP13 recuperación | `M01RecuperacionCpTest`, `E2E_M01_RECUPERACION_OK` | `4b5bd96` | OK |
| CP14 carrera login↔recuperación | `M01CarreraSesionCpTest::cp14_*` | `99cc4c2` | OK |
| **CP12 barrera doble confirmación** | `M01CarreraSesionCpTest::cp12_dos_confirmaciones_con_barrera_un_solo_exito` | commit M01-CP12 | **OK** · 5/5 aisladas + **2× suite 466** (véase § CP12) |
| CP15 correo sim | `M01CorreoEntregaCpTest` | `df86665` | OK |
| CP16 recuperación asistida | `M01RecuperacionAsistidaCpTest` | `35f0bc3` | OK |
| CP17 privacidad | `M01PrivacidadNavegadorCpTest`, `E2E_M01_PRIVACIDAD_NAVEGADOR_OK` | `ce8712f` | OK (HTTPS municipal pendiente) |
| CP18 límites compartidos | `M01LimitesCompartidosCpTest` + worker | `a575634` | OK |
| CP19 transición cookies | `M01TransicionCookiesCpTest` | `ab7a75b` | OK |

| Estado demo | **Completo** — alcance demo CP01–CP19 acreditado en sintético (CP12 estable desde commit CP12 fix). |
| Pendiente **municipal** | Activación sesión web, recuperación/correo productivos, PV-08, PV-13 almacén compartido productivo, PV-14 corte cookies, HTTPS CP17 ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Validación limitador multi-instancia (Redis/PV-13) fuera de SQLite archivo; motor institucional para réplica CP12. |
| Siguiente acción | Calibrar `m01_limite_contadores` en almacén compartido (PV-13). |

### CP12 · causa raíz y corrección (corte `d98750e` → barrera pre-HTTP)

| Síntoma | Diagnóstico por worker (`ultima_fase` / `error`) | Corrección |
|---------|--------------------------------------------------|------------|
| **503** `confirm_bootstrap_barrier_timeout` | Un worker no alcanzó `bootstrap_w{1,2}` (arranque PHP lento bajo carga suite). | Plazo unificado `M01_BARRIER_SEG` (45 s) en bootstrap y `M01ConcurrenciaBarrera::sincronizar`. |
| **503** `confirm_prehttp_barrier_timeout` | Un worker registró `confirm_prehttp` y el otro aún no — **solapamiento pre-HTTP insuficiente**. | Espera explícita `traza_w{1,2}_confirm_prehttp` **antes** de llamar a `/recuperaciones/confirmar`. |
| **503** `barrera_m01_expirada` | `antes_lock_usuario` dentro del servicio — el par no llegó a `at_recurso_w{1,2}` a tiempo. | Misma ventana `M01_BARRIER_SEG`; captura `ultima_fase` hasta `confirmar_enlace`. |
| **500** sin 204 | Excepción no controlada en worker (p. ej. terminate sin respuesta). | `try/catch` en `m01_carrera_worker.php`; salida JSON con `excepcion` + `ultima_fase`. |
| Verificación 2026-12-03 | Funcional: **1×204** + contraseña ganadora; solapamiento `confirm_prehttp` y `antes_lock_usuario`. | **5× CP12 aislado OK** + **2× suite 466 OK** (3410 assertions). |

---

## M02 · Incorporación y socios

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| INC-01…11 (núcleo) | `IncorporacionFlujoTest`, `M02IncorporacionInc0506Test`, `M02IncorporacionInc1011Test`, `M02Inc09RechazoAvisoTest` | `cb42fd4`, `95e45b9`, `8f428e1` | OK |
| **INC-10 solapamiento dual** | `M02IncorporacionInc10DualTest::inc10_dos_procesos…` + worker `m02_inc10_worker.php` + `M02IncorporacionResolucionBarrera` (`traza_*_antes_lock`) | *(este corte)* | **OK** · 1×2xx + 1×422; mantiene `verify_m02_incorporacion_resolucion_concurrente.php` |
| SOC-01…06 | `M02SocVigenciaCarenciaTest` | `e9cdcb6` | OK |
| SOC-05 reingreso | `M02ReingresoRrhhTest` | `851820a` | OK |
| SOC-07 RR.HH. | `M02EntregaRrhhTest` | `9af14ed` | OK (canal sintético) |
| SOC-08/10 | `M02SocPermisosConsultaTest` | `63517a3` | OK |
| SOC-09 backfill | `M02Soc09BackfillLegadoTest` | `3f963ce` | OK (sintético) |
| SOC-11 / INC UI | `E2E_M02_SOC11_INCORPORACION_RECHAZO_OK`, `E2E_M02_INCORPORACION_OK` | `8d8c2c9` | OK |
| M02→M03 | `IncorporacionM03CargaTest`, `E2E_M02_M03_INCORPORACION_UI_OK` | `2e750f8` | OK |

| Estado demo | **Completo** — INC/SOC acreditados en sintético (incl. INC-10 dual proceso). |
| Pendiente **municipal / producción** | PV-02 período ordinario, FV-02 histórico certificado, FV-04 correo rechazo, FV-05/PV-12 RR.HH., reingreso SOC-05 productivo, backfill SOC-09 motor real ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Homologar `m02:backfill-socios-legado` en motor institucional; matriz consulta productiva SOC-08/10. |
| Siguiente acción | Formalizar PV-02/FV-04 en despliegue municipal; E2E FV-04 con transporte institucional. |

---

## M03 · Cargas familiares

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| CAR-01…11 | Matriz en [`M03_ESTADO_CAR_VIG.md`](M03_ESTADO_CAR_VIG.md) | varios | OK (CAR-01: `IncorporacionM03CargaTest::car01_aprobacion_sin_filas…`) |
| VIG-01…06, 10, 11 | PHPUnit + E2E vigencia/rectificación/backfill | `224cfdf`, `5f6831c` | OK |
| **VIG-09 alcance/permisos** | `M03VigenciaAccesoAlcanceTest` (rutas carga ajena, export ASIGNADO, consultor sin resolver) | *(este corte)* | **OK** API |
| **VIG-07 rechazo UI** | `SocioFichaCargasPanel` + `POST …/rechazar-cambio`; **`E2E_M03_VIGENCIA_UI_OK`** (`vig07=rechazo`) | *(este corte)* | **OK** |

| Estado demo | **Completo** — CAR/VIG demo acreditados (VIG-07 UI + API). |
| Pendiente **municipal / producción** | PV-M03-01, PV-M03-02, PV-M03-06, PV-M03-10/11/13 ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Backfill en motor municipal validado. |
| Siguiente acción | Corrida backfill staging institucional; homologación PV-M03 productivas. |

---

## M04 · Reembolsos de salud

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Flujo reembolso / workflow | `ReembolsoFlujoTest`, `ReembolsoSeguridadYWorkflowTest` | histórico | OK |
| RN-07 reserva cupo | `M04SaludCupoReservaTest`, `E2E_M04_RESERVA_CUPO_OK` | `fc02dd9` | OK |
| PV-10 subsanación sintética | `M04SubsanacionReembolsoTest`, `E2E_M04_INT04_SUBSANACION_OK` | INT-04 | OK |

| Estado demo | **Completo** (alcance demo acordado: flujo, cupo, reserva, subsanación sintética). |
| Pendiente **municipal** | PV-10 subsanación / reenvío productivo municipal. |
| Pendiente **técnico** | — |
| Siguiente acción | Acta PV-10 y activación flags productivos de subsanación M04/M05. |

---

## M05 · Beneficios sociales

| Caso PDF | Evidencia | Resultado |
|----------|-----------|-----------|
| **BEN-01** catálogo cerrado vs vigente | `M05MatrizCasosDemoPdfTest::ben_01_*`, `prepare_e2e_m05_ben01_catalogo.php`, `e2e-m05-ben01-catalogo-portal.mjs` | OK — PHPUnit + **`E2E_M05_BEN01_CATALOGO_PORTAL_OK navidad=cerrada_sin_postular nacimiento=postulable`** (API `8015`, Vite `VITE_DEV_API_TARGET`) |
| **BEN-02** carencia día N−1 / día habilitación | `M05MatrizCasosDemoPdfTest::ben_02_*` | OK |
| **BEN-03** vacaciones 9 vs 10 días | `M05M06VacacionesOtorgamientoTest`, E2E vacaciones | OK |
| **BEN-04** escolaridad | `M05BeneficioEscolaridadFlujoTest`, E2E | OK (sintético) |
| **BEN-05** nacimiento + cert + M03 incompleto | `M05MatrizCasosDemoPdfTest::ben_05_*`, `M05ElegibilidadService` / bloqueo aprobación sin M09 | OK |
| **BEN-06** fallecimiento familiar M03 histórico | `M05BeneficioFallecimientoFlujoTest`, E2E | OK |
| **BEN-07** fallecimiento afiliado | `M05BeneficioFallecimientoAfiliadoFlujoTest`, E2E cierre | OK |
| **BEN-08** enfermedad catastrófica | `M05BeneficioEnfermedadCatastroficaFlujoTest`, E2E | OK |
| **BEN-09** catástrofe/siniestro | `M05BeneficioCatastrofeFlujoTest`, E2E | OK |
| **BEN-10** subsanación PV-10 synth | `M05BeneficioSubsanacionFlujoTest`, E2E | OK |
| **BEN-11** votación PV-03 synth | `M05BeneficioVotacionColegiadaTest`, E2E | OK |
| **INT-01** cálculo 400k / 20 % | `M05BeneficioNacimientoFlujoTest::flujo_nacimiento_400k_*` | OK |
| **INT-02** base sin cobertura | `M05BeneficioNacimientoFlujoTest::base_no_vigente_*` (postulación bloqueada si beneficio inactivo) | OK |
| **INT-03** regla cambiada al enviar | `M05BeneficioNacimientoFlujoTest::regla_cambiada_*` | OK |
| **INT-04** base tras confirmación | `M05BeneficioNacimientoFlujoTest::expediente_confirmado_*` | OK |
| **INT-05** envío simultáneo misma unidad | `M05BeneficioNacimientoEnvioDualTest`, `m05_envio_worker.php` | OK (SQLite aislada) |
| **INT-06** vacaciones M05/M06 duplicado | `M05M06VacacionesOtorgamientoTest` | OK |
| **INT-07** rollback autorización/entrega | `M05BeneficioDirectorioFlujoTest::rollback_si_falla_m12_*` | OK |
| **INT-08** reintento entrega M09 | `M09BeneficioFinanzasFlujoTest` | OK |
| **INT-09** cartola + cupo salud | `M09BeneficioCartolaAcreditacionTest`, E2E M05→M09→M10 | OK |
| **INT-10** descarga doc. otro expediente | `M05BeneficioDirectorioFlujoTest::int_10_*` | OK |
| **INT-11** antigüedad + estado resolución | `M15AntiguedadBandejaTest::beneficios_en_revision_*` | OK |
| Directorio / E2E piloto | `M05BeneficioDirectorioFlujoTest`, prepare + scripts E2E BEN-06…11 | OK |

| Estado demo | **Completo** — BEN-01…11 e INT-01…11 del PDF M05 acreditados en sintético (PHPUnit + E2E reutilizados). |
| Pendiente **municipal** | BEN-04 ventana/edad/calendario productivos; BEN-06…11 fuentes y PV-03/10 reales ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Congelar reglas M14 productivas alineadas a acto municipal (post-aprobación). |
| Siguiente acción | Cerrar acta M14 beneficios + habilitar `M05_PV10_SUBSANACION_SYNTH=0` en productivo cuando PV-10 apruebe. |

---

## M06 · Bonos masivos

| Caso PDF | Evidencia | Resultado |
|----------|-----------|-----------|
| **LOT-01** padrón Invierno a corte | `M06MatrizCasosDemoPdfTest::lot_01_*`, `M06BonosInviernoFlujoTest`, `E2E_M06_BONOS_INVIERNO_OK` | OK (padrón sintético) |
| **LOT-02** carencia N−1 | `M06MatrizCasosDemoPdfTest::lot_02_*`, `M06BonosInviernoFlujoTest` | OK |
| **LOT-03** importación XLSX válida | `M06BonosNavidadImportacionTest::lot_03_*` | OK (Excel synth) |
| **LOT-04** incidencias por fila | `M06BonosNavidadImportacionTest::lot_04_*` | OK |
| **LOT-05** encabezado / fórmula inválida | `M06BonosNavidadImportacionTest` (hash repetido + errores) | OK |
| **LOT-06** decreto ajeno | `M05M06VacacionesOtorgamientoTest::lot_06_*` | OK |
| **LOT-07** 9 vs 10 días hábiles | `M05M06VacacionesOtorgamientoTest::lot_07_*` | OK |
| **LOT-08** tasa Navidad vigente | `M06BonosNavidadImportacionTest::lot_05_*` (401.004 × 12,5 %) | OK |
| **LOT-09** base no vigente | `M06BonosInviernoFlujoTest` + cálculo `BASE_NO_VIGENTE` en servicio | OK (borrador) |
| **LOT-10** duplicado M05/M06 | `M05M06VacacionesOtorgamientoTest::lot_10_*` | OK |
| **LOT-11** decreto fuera de alcance | `M06MatrizCasosDemoPdfTest::lot_11_*` | OK |
| **LIQ-01** total 100.252 Navidad | `M06BonosNavidadImportacionTest::lot_05_*` | OK |
| **LIQ-02** regla cambiada pre-confirmar | `M06BonosInviernoFlujoTest::configuracion_cambiada_*` | OK |
| **LIQ-03** histórico congelado | `M06BonosInviernoFlujoTest::montos_historicos_*` | OK |
| **LIQ-04** clave otorgamiento única | `M06BonosInviernoFlujoTest::otorgamiento_duplicado_*`, `lot_10_*` | OK |
| **LIQ-05** rollback M12 confirmar | `M06BonosInviernoFlujoTest::fallo_m12_*` | OK |
| **LIQ-06** reintento despacho | `M06BonosDespachoAcreditacionTest::liq_06_*` | OK |
| **LIQ-07** avance parcial 2 partidas | `M06BonosDespachoAcreditacionTest::liq_07_*` | OK |
| **LIQ-08** cierre sin pago vs orden M09 | `M06MatrizCasosDemoPdfTest::liq_08_*`, `verify_e2e_http_m06_liq081011.php` | OK — **`E2E_M06_LIQ08_OK block=409_ORDEN_M09_HABILITADA invalidar=ANULADA close=200 partida_id=1`** |
| **LIQ-09** cartola M10 | `M06BonosDespachoAcreditacionTest::liq_09_*`, `E2E_M06_FINANZAS_CARTOLA_OK` | OK |
| **LIQ-10** dedupe acreditación + rectificación | `M06MatrizCasosDemoPdfTest::liq_10_*`, `verify_e2e_http_m06_liq081011.php` | OK — **`E2E_M06_LIQ10_OK acreditado_clp=50126 dup_ok=1 rectificacion_id=1 partida_id=4 movimiento_id=1`** |
| **LIQ-11** export PRELIMINAR/DEFINITIVA sin caja | `M06MatrizCasosDemoPdfTest::liq_11_*`, `verify_e2e_http_m06_liq081011.php` | OK — **`E2E_M06_LIQ11_OK rotulo_pre=PRELIMINAR rotulo_def=DEFINITIVA importe_acreditado_clp=0 version_estable=2`**; **`VERIFY_M06_LIQ081011_HTTP_OK`** |

| Estado demo | **Completo** — LOT-01…11 y LIQ-01…11 acreditados en sintético (Invierno padrón, Navidad/Vacaciones Excel synth, M09/M10/M13 reutilizados). |
| Pendiente **municipal** | Homologación planillas y decretos oficiales; decisiones municipales ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Fixtures Excel productivos firmados + verify hash en CI institucional (no bloquea demo). |
| Siguiente acción | Recibir plantilla municipal y registrar hash oficial en verify (sin mezclar con fixtures dev del working tree). |

---

## M07 · Aportes y conciliación

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Piloto M11 | `M07AportesPilotoM11Test`, `APORTES_PILOTO_PERMISOS_M11` | `40e235d` | OK |
| Abono / reverso / M12 | `AportesReversoTest`, `E2E_M07_M12_AUDITORIA_ABONO_OK`, `E2E_M07_PILOTO_PERMISOS_OK` | `5416cc7` | OK |
| Legado aportes (suite) | `Aportes*` Feature tests | histórico | OK |

| Estado demo | **Completo** (piloto sintético y E2E acordados). |
| Pendiente **municipal** | Piloto M07 en producción. |
| Pendiente **técnico** | Quitar flag piloto y validar permisos M11 en staging productivo. |
| Siguiente acción | Checklist despliegue con `APORTES_PILOTO_PERMISOS_M11=0` en preproducción. |

---

## M08 · Aporte municipal

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| CP01–CP10 padrón/cálculo | `M08PadronAporteTest`, `M08CalculoAporteMunicipalTest` | `ff0abb7` | OK |
| Confirmación / transferencias | `M08ConfirmacionAporteTest`, `M08TransferenciaAporteTest` | local / `9db6586` | OK |
| E2E circuito | `E2E_M08_APORTE_MUNICIPAL_OK` | `ff0abb7` | OK |

| Estado demo | **Completo** (CU demo cerrados en plan). |
| Pendiente **municipal** | Cuota, UTM y actos PV-M08 en [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md). |
| Pendiente **técnico** | — |
| Siguiente acción | Publicar parámetros municipales en M14 y rehearse confirmación con datos reales (sin commit automático). |

---

## M09 · Finanzas y pagos

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Beneficio → finanzas → cartola | `M09BeneficioFinanzasFlujoTest`, `M09BeneficioCartolaAcreditacionTest`, `E2E_M09_M10_BENEFICIO_PAGO_OK` | `b3c57ef`, `dd2b3b2` | OK |
| **CU-06 registro pago UI (individual + lote bonos)** | `FinanzasView.vue`, `FinanzasRegistrarPagoModal.vue`, `FinanzasRegistrarLoteModal.vue`; **`E2E_M06_FINANZAS_CARTOLA_OK`** (Playwright: recibir/visar/registrar/cartola, lote con repetida y reintento) | *(este corte)* | **OK** |
| **Quién registra** | Cupo 1 `ADMIN_COMITE` (`directorio@` / `administracion@`): `finanzas.pago.consultar`, `visar` y `registrar`. Cupo 2 Tesorería `DIRECTIVO_REF`: solo `finanzas.pago.consultar`. `POST …/ordenes/1/registrar` con Tesorería → **403** | *(este corte)* | **OK** |
| Rectificación reembolso | `M09RectificacionReembolsoSaludTest`, `E2E_M09_RECTIFICACION_REEMBOLSO_OK` | `2d628c0` | OK |
| P06 UI Finanzas | `M09FinanzasMovimientoP06Test`, `E2E_M09_P06_RECTIFICACION_OK` | `8454b6e` | OK |
| Pago tercero BEN-07 | `M09PagoTerceroBloqueoTest`, `M09PagoTerceroCircuitoSynthTest`, `E2E_M09_BEN07_PAGO_OK` | `27d010f`, `20a3eb2` | OK |

| Estado demo | **Completo** |
| Pendiente **municipal** | BEN-07 pago a terceros productivo; roles/visación PV-03. |
| Pendiente **técnico** | — |
| Siguiente acción | Activar `M09_PAGO_TERCERO_SYNTH=0` tras acta municipal y smoke con orden real en staging. |

---

## M10 · Cartola individual

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Socio salud/aportes | `M10CartolaSaludTest`, `M10CartolaAportesTest`, E2E cartolas | `773ed25`, `cd30e6c` | OK |
| Directorio ficha | `M10DirectorioCartolaTest`, `E2E_M10_M13_DIRECTORIO_CARTOLA_OK` | `55ccd66` | OK |

| Estado demo | **Completo** |
| Pendiente **municipal** | — |
| Pendiente **técnico** | — |
| Siguiente acción | Mantener regresión en INT-07/INT-10 al tocar M04/M09. |

---

## M11 · Usuarios, roles y permisos

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| CU-01, CU-06, CU-07 | `M11UsuarioFichaHistorialTest`, `M11DelegacionApiTest`, `M11PoliticaMatrizTest`, E2E delegaciones/política/ficha | `2413702`…`0ccf503` | OK |
| Capacidades / cupos | `M11CapacidadesEfectivasTest`, `M11CupoCicloApiTest`, `M01M11SesionCapacidadesTest` | `29f0611` | OK |

| Estado demo | **Completo** (piloto sintético INT-01). |
| Pendiente **municipal** | Publicación matriz producción PV-01; delegaciones/cupos PV. |
| Pendiente **técnico** | — |
| Siguiente acción | Exportar matriz published desde demo y firmar acto municipal PV-01. |

---

## M12 · Auditoría

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Consulta bitácora | `M12ConsultaBitacoraApiTest`, `E2E_M12_AUDITORIA_OK` | `dadd8f4` | OK |
| **Alcance comité** | API en `m12_e2e_auditoria.sqlite`; auditor `DIRECTIVO_REF` con `auditoria.evento.consultar` en **COMITE**. Listado de `MOVIMIENTO_FUERA_ALCANCE` vacío y detalle **404**. `E2E_M12_AUDITORIA_OK` | *(este corte)* | **OK** |
| Integraciones M04/M07/M11 | `M12M04M09BitacoraIntegracionTest`, `M12M07BitacoraIntegracionTest`, `M12M11BitacoraIntegracionTest` | varios | OK |

| Estado demo | **Completo** (lectura y correlación sintética). |
| Pendiente **municipal** | Retención/archivo institucional fuera de piloto. |
| Pendiente **técnico** | — |
| Siguiente acción | Validar export/long-term archive con TI municipal (fuera código). |

---

## M13 · Reportes y exportaciones

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Export cartolas socio | `M13CartolaSaludExportTest`, `M13CartolaAportesExportTest`, E2E exports | `a6dbc1b`, `8df39dd` | OK |
| CON-09 | `M13CartolaExportCon09Test`, `E2E_M13_CARTOLA_EXPORT_CON09_OK` | `4d5525a` | OK |
| Directorio `CARTOLA_SOCIO` | `M13DirectorioCartolaExportTest`, E2E M10/M13 directorio | `be63253` | OK |
| **PB-16 centro Reportes** | `ReportesDirectorioView.vue`; filtros socio/período/mes/sección (salud·ayudas·aportes); vista previa M10 + XLSX `CARTOLA_SOCIO`; permisos `cartola.*` / `reportes.reporte.exportar`; E2E `e2e-m13-reportes-directorio.mjs` + `prepare_e2e_m10_m13` incl. `socios.ficha.consultar`. **`E2E_M13_REPORTES_DIRECTORIO_OK socio=1 export_revocado_ui=1`** (API `8001` sync, Vite `5173`) | `5bad868` | **OK** |
| **RF-18 filtro bono/ayudas + Excel** | Selector **`bono_orden_id`** (M10/M09/M13); demo **NACIMIENTO + ESCOLARIDAD** mismo mes; vista previa = XLSX por bono. `M13CartolaAyudasExportTest::export_ayudas_filtra_bono_orden_mismo_mes`; verify **`bono_filtro_ok=1`**; E2E **`bono_filtro_ok=1`**. **BONOS_NOMINA** [T] nómina masiva pendiente. | `037c6e8` | **OK** (cartola individual) |
| **Paquete demo municipal** | `generar-paquete-correo.sh`, `instalar-demo-limpia.sh`, `verificar-entrega-municipal.sh`, `docs/ENTREGA_MUNICIPAL_PERALILLO.md` | *(entrega)* | **OK** piloto |

| Estado demo | **Completo** en RF-18/PB-16 para **CARTOLA_SOCIO** (salud, **ayudas/bonos**, aportes) en consulta + Excel alineado a filtros de pantalla. |
| Pendiente **municipal** | Catálogo [T] **SOCIOS_VIGENCIA**, **SOLICITUDES**, **BONOS_NOMINA** y export **BITACORA** (M13 p.3). Plantillas Excel institucionales finales (decisión reunión 23-10-2026). |
| Pendiente **técnico** | — |
| Siguiente acción | Regresión XLSX en releases que toquen cartola (INT-10). Tras acta municipal, implementar informes [T] reutilizando el mismo patrón consulta→exportación. |

---

## M14 · Configuración

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| CFG-01…07 simulación, borrador, publicación, M12, cancelación | `M14ConfiguracionFlujoTest` | `ddcb517` | OK |
| **CFG-08** un hito por código/día | `M14ConfiguracionPublicacionTest::cfg_08_*`, `M14ConfiguracionPublicacionDualTest` (201+409 / idem 201+201) | commit 1 | OK |
| **CFG-09** idempotencia reintento idéntico | `M14ConfiguracionPublicacionTest::cfg_09_*` | `f20a74c` | OK |
| **CFG-11** conflicto clave / rollback M12 | `M14ConfiguracionPublicacionTest::cfg_11_*` | `f20a74c` | OK |
| CFG-10 consumo M05/M06 | `M05BeneficioNacimientoFlujoTest`, `M06BonosInviernoFlujoTest::montos_historicos_*` | histórico | OK (reuso) |
| VER-01 fecha civil Santiago | `M14ConfiguracionVerIntegracionTest::ver_01_*`, `M14ConfiguracionAgendaVerTest` | `f20a74c` | OK |
| VER-02 vigente hoy | `M14ConfiguracionAgendaVerTest::ver_02_*` | `b08c9bc` | OK |
| VER-03 cierre → catálogo sin beneficio | `M14ConfiguracionAgendaVerTest`, `M14ConfiguracionVerIntegracionTest::ver_03_*` | `f20a74c` | OK |
| **VER-08** congelamiento expediente/lote | `M14ConfiguracionVerIntegracionTest::ver_08_*` (+ `M05BeneficioSubsanacionFlujoTest`, `M06BonosInviernoFlujoTest`) | `f20a74c` | OK |
| UI agenda | `E2E_M14_CONFIGURACION_OK` | `f20a74c` | OK |

| Estado demo | **Completo** — CFG/VER demo del PDF acreditados en sintético (publicación, agenda, idempotencia, integración M05/M06). |
| Pendiente **municipal / producción** | Bases, vigencias y alertas con acto municipal; valores productivos M04/M05 vía M14 ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Homologar contención CFG-08 en motor institucional (PostgreSQL); piloto SQLite acotado a contención reproducida. |
| Siguiente acción | Publicar parámetros municipales firmados y repetir smoke VER-03 en staging productivo. |

---

## M15 · Notificaciones y alertas

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Avisos portal flujo 1 | `M15NotificacionFlujoTest`, `E2E_M15_NOTIFICACIONES_OK` | `8c612ab` | OK |
| **Cola y portal** | `queue:work` sobre la misma base del pago; **`E2E_M15_NOTIFICACIONES_OK avisos=2`** en `/socio/notificaciones` | *(este corte)* | **OK** |
| Bandeja antigüedad | `M15AntiguedadBandejaTest`, `E2E_M15_ANTIGUEDAD_OK` | `ed80b24` | OK |
| Escalación | `M15EscalacionAntiguedadTest`, `E2E_M15_ESCALACION_OK` | `81cf1d3` | OK (INT-12) |
| Correo simulado | `M15CorreoEntregaTest` | `f1a5064` | OK |
| **CP09** diferencia global aportes | `M15Cp09Cp17Cp18Test::cp09_*` | commit 2 | OK — aviso **solo directorio**, sin inferir socios |
| **CP17** export / recuperación M01 | `M15Cp09Cp17Cp18Test::cp17_*` | commit 2 | OK — enlace portal, sin adjunto ni token M01 en M15 |
| **CP18** teclado y viewports | `M15Cp09Cp17Cp18Test` (API), `VERIFY_M15_ANTIGUEDAD_HTTP_OK`, `E2E_M15_CP18_OK viewports=360,768,1920` (`18190`/`5188`) | commit M15-CP18 | OK — Tab en filtros; contador en encabezado; nivel `SEGUIMIENTO` en `SAL-E2E-ANTIG` |

| Estado demo | **Completo** — flujos 1–2, CP09/17/18, correo sim y matriz demo CP local acreditados (CP18 era último hueco local). |
| Pendiente **municipal** | Correo/scheduler productivo INT-12; escalaciones productivas. |
| Pendiente **técnico** | Conectar transporte SMTP/API real y cron `m15:evaluar-escalaciones` en hosting. |
| Siguiente acción | Configurar cola/cron en staging municipal con `M15_CORREO_SIM` deshabilitado. |

---

## Integración INT-01 … INT-12 (aparte)

| Métrica | Valor |
|---------|-------|
| Casos | **12** |
| Estado demo sintético | **12 V**, 0 P, 0 Pen |
| Evidencia | [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md) (actualizar HEAD de revisión aparte si se desea) |

No se incluyen en el conteo **por módulo** (15).

---

## Resumen por estado demo (15 módulos)

| Estado demo | Cantidad | Módulos |
|-------------|----------|---------|
| **Completo** | **15** | M01, M02, M03, M04, M05, **M06**, M07, M08, M09, M10, M11, M12, M13, M14, M15 |
| **Parcial** | **0** | — |
| **Sin evidencia suficiente** | **0** | — |
| **Total** | **15** | |

---

## Tres pendientes técnicos prioritarios (orden)

1. **M01 CP18 / PV-13** — Validar `m01_limite_contadores` en almacén compartido real (Redis u otro) con dos instancias HTTP, no solo SQLite + worker PHPUnit.
2. **M06 LOT Excel productivo** — Homologación de plantillas Navidad/Vacaciones municipales (fixtures oficiales + hashes en verify); demo synth ya cerrado.
3. **M15 productivo** — Cola/cron `m15:evaluar-escalaciones` + correo institucional (sin bloquear demo CP09/17/18).

---

## Entrega municipal Peralillo (piloto correo)

| Ítem | Documento / script |
|------|-------------------|
| Resumen entrega | [`ENTREGA_MUNICIPAL_PERALILLO.md`](ENTREGA_MUNICIPAL_PERALILLO.md) |
| Informes M13 [T] sin acta | [`PREGUNTAS_ALCANCE_M13_REPORTES.md`](PREGUNTAS_ALCANCE_M13_REPORTES.md) |
| `.tar.gz` | `deploy/paquete-municipal/dist/peralillo-bienestar-entrega-*.tar.gz` |

**Cierre alcance:** M01–M15 demo sintético **completo**; producción municipal y catálogo Reportes [T] fuera de este paquete.

## Referencia PDF por módulo

| Módulo | PDF |
|--------|-----|
| M01–M15 | `/run/media/gps/PROYECTOS/proyecto_titulo/modulos/M{nn}_*_Especificacion_Integral.pdf` |

Revisión documental cruzada con evidencia ejecutada al corte **`ab7a75b`**; sin cambios de código en esta tanda.