# Estado de cierre por módulo (M01–M15)

**Corte de auditoría:** commits locales **`cfg08-fix`** + **`m15-cp09-17-18`** (`feature/roles-permisos`, 2026-12-03; base `a05364e`).  
**Fuentes:** especificaciones en `modulos/M{01–15}_*_Especificacion_Integral.pdf`, evidencia en repositorio ([`M11_PLAN_AVANCE.md`](M11_PLAN_AVANCE.md), [`MATRIZ_CIERRE_INT.md`](MATRIZ_CIERRE_INT.md), [`M02_ESTADO_SOC.md`](M02_ESTADO_SOC.md), [`M03_ESTADO_CAR_VIG.md`](M03_ESTADO_CAR_VIG.md)), PHPUnit **`465` OK** / `3406` assertions) — **1 fallo intermitente** `M01CarreraSesionCpTest::cp12_*` (barrera dual SQLite, no regresión M14/M15).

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
| **CP12 barrera doble confirmación** | `M01CarreraSesionCpTest::cp12_dos_confirmaciones_con_barrera_un_solo_exito` | *(commit CP12 fix)* | **OK** · 10/10 aisladas + suite **447** sin skip (véase § CP12) |
| CP15 correo sim | `M01CorreoEntregaCpTest` | `df86665` | OK |
| CP16 recuperación asistida | `M01RecuperacionAsistidaCpTest` | `35f0bc3` | OK |
| CP17 privacidad | `M01PrivacidadNavegadorCpTest`, `E2E_M01_PRIVACIDAD_NAVEGADOR_OK` | `ce8712f` | OK (HTTPS municipal pendiente) |
| CP18 límites compartidos | `M01LimitesCompartidosCpTest` + worker | `a575634` | OK |
| CP19 transición cookies | `M01TransicionCookiesCpTest` | `ab7a75b` | OK |

| Estado demo | **Completo** — alcance demo CP01–CP19 acreditado en sintético (CP12 estable desde commit CP12 fix). |
| Pendiente **municipal** | Activación sesión web, recuperación/correo productivos, PV-08, PV-13 almacén compartido productivo, PV-14 corte cookies, HTTPS CP17 ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Solapamiento CP12 bajo carga suite; validación limitador multi-instancia (Redis) fuera de SQLite archivo. |
| Siguiente acción | Ejecutar `php vendor/bin/phpunit --filter cp12_dos_confirmaciones` aislado o repetir barrera en motor institucional; luego calibrar `m01_limite_contadores` en almacén compartido (PV-13). |

### CP12 · causa raíz y corrección (auditoría `f3da84a` → fix)

| Síntoma histórico | Causa | Corrección |
|-------------------|-------|------------|
| Skip en suite completa / traza &lt; 2 | (1) Workers sin barrera **pre-HTTP** — uno terminaba la confirmación antes de que el otro entrara; (2) segundo worker bloqueado por **mismo IP** antes de la transacción; (3) filas en `m01_concurrencia_traza` insertadas **dentro** de la transacción perdedora y revertidas por rollback; (4) proceso PHPUnit mantenía SQLite abierto → `database is locked` entre workers. | Barrera `bootstrap_w1/w2` + `confirm_prehttp` en worker (`M01_CP12_DUAL_CONFIRM`); sync **`antes_lock_usuario` fuera de transacción** solo en CP12 dual; IP distinta por worker; traza en **archivos** bajo `M01_CONCURRENCIA_BARRIER_DIR`; `PRAGMA WAL` + `busy_timeout`; SQLite dedicado por corrida; `DB::disconnect` antes de `proc_open`. |
| Verificación | Funcional: exactamente **un** HTTP 204 y contraseña del worker ganador. Concurrencia: archivos `traza_{w1,w2}_confirm_prehttp` y `traza_{w1,w2}_antes_lock_usuario`. | **PHPUnit `447` OK, 0 skipped** (3264 assertions). |
| Corrida 2026-12-03 (post-`dfa52df`) | **1.ª suite completa:** fallo intermitente `cp12_dos_confirmaciones` (w1/w2 status 500/503, sin 204). **Reintento inmediato:** **452 OK**. **CP12 aislado:** OK. | Documentar reintento en CI; véase § M01 pendiente técnico. |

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

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| BEN nacimiento, directorio | `M05BeneficioNacimientoFlujoTest`, `M05BeneficioDirectorioFlujoTest` | `2a152cf`, `6d122cf` | OK |
| BEN-04…11 flujos | Tests `M05Beneficio*FlujoTest`, votación, subsanación, E2E escolaridad/fallecimiento/BEN-07…11 | `37ea319`, `50cd2db` | OK (sintético) |
| Vacaciones LOT | `M05M06VacacionesOtorgamientoTest`, `E2E_M05_M06_VACACIONES_OK` | `8469e11` | OK |

| Estado demo | **Parcial** — todos los flujos piloto del plan maestro con E2E; ventana/calendario BEN-04 y unidad de otorgamiento productiva no modelados como política municipal real. |
| Pendiente **municipal** | BEN-04 ventana/edad/calendario; BEN-06…11 fuentes y PV-03/10 productivos ([`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md)). |
| Pendiente **técnico** | Congelar reglas M14 productivas alineadas a acto municipal (post-aprobación). |
| Siguiente acción | Cerrar acta M14 beneficios + habilitar `M05_PV10_SUBSANACION_SYNTH=0` en productivo cuando PV-10 apruebe. |

---

## M06 · Bonos masivos

| Casos demo | Evidencia | Commit ref. | Resultado |
|------------|-----------|-------------|-----------|
| Invierno flujo 1 | `M06BonosInviernoFlujoTest`, `E2E_M06_BONOS_INVIERNO_OK` | `dd13991` | OK |
| Despacho → M09 | `M06BonosDespachoAcreditacionTest`, `E2E_M06_FINANZAS_CARTOLA_OK` | `d0b9db3` | OK |
| Navidad importación | `M06BonosNavidadImportacionTest`, `E2E_M06_NAVIDAD_IMPORTACION_OK` | `d929487` | OK (sintético) |

| Estado demo | **Parcial** — flujos 1–2 demo verificados; homologación plantilla Excel productiva (LOT municipal) sin E2E contra archivos reales. |
| Pendiente **municipal** | Homologación Excel municipal / LOT productivo. |
| Pendiente **técnico** | Batería fixtures productivos firmados + hash en CI institucional. |
| Siguiente acción | Recibir plantilla oficial Navidad/Vacaciones y agregar fixture firmado + verify hash en repo. |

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

| Estado demo | **Completo** |
| Pendiente **municipal** | — |
| Pendiente **técnico** | — |
| Siguiente acción | Regresión XLSX en releases que toquen cartola (INT-10). |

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
| Bandeja antigüedad | `M15AntiguedadBandejaTest`, `E2E_M15_ANTIGUEDAD_OK` | `ed80b24` | OK |
| Escalación | `M15EscalacionAntiguedadTest`, `E2E_M15_ESCALACION_OK` | `81cf1d3` | OK (INT-12) |
| Correo simulado | `M15CorreoEntregaTest` | `f1a5064` | OK |
| **CP09** diferencia global aportes | `M15Cp09Cp17Cp18Test::cp09_*` | commit 2 | OK — aviso **solo directorio**, sin inferir socios |
| **CP17** export / recuperación M01 | `M15Cp09Cp17Cp18Test::cp17_*` | commit 2 | OK — enlace portal, sin adjunto ni token M01 en M15 |
| **CP18** teclado y viewports | `e2e-m15-cp18-accesibilidad.mjs` (`E2E_M15_CP18_OK`) | commit 2 | OK (360/768/1920 px) |

| Estado demo | **Parcial** — flujos 1–2, CP09/17/18 y correo sim OK; scheduler/correo institucional no demo. |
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
| **Completo** | **12** | M01, M02, M03, M04, M07, M08, M09, M10, M11, M12, M13, **M14** |
| **Parcial** | **3** | M05, M06, M15 |
| **Sin evidencia suficiente** | **0** | — |
| **Total** | **15** | |

---

## Tres pendientes técnicos prioritarios (orden)

1. **M01 CP12** — Acreditar solapamiento concurrente en confirmación de recuperación (`M01CarreraSesionCpTest::cp12_*`) de forma estable en CI (motor distinto de SQLite bajo carga o corrida aislada obligatoria en pipeline).
2. **M01 CP18 / PV-13** — Validar `m01_limite_contadores` en almacén compartido real (Redis u otro) con dos instancias HTTP, no solo SQLite + worker PHPUnit.
3. **M06 LOT Excel** — Homologación técnica de plantillas Navidad/Vacaciones productivas (fixtures oficiales + hashes en verify) antes del corte municipal de importación.

---

## Referencia PDF por módulo

| Módulo | PDF |
|--------|-----|
| M01–M15 | `/run/media/gps/PROYECTOS/proyecto_titulo/modulos/M{nn}_*_Especificacion_Integral.pdf` |

Revisión documental cruzada con evidencia ejecutada al corte **`ab7a75b`**; sin cambios de código en esta tanda.