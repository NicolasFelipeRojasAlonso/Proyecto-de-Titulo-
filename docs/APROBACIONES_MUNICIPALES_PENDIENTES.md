# Aprobaciones municipales pendientes (registro separado)

No bloquean el piloto local con matriz sintética.

| Tema | Estado | Notas |
|------|--------|-------|
| **M01 · activación sesión web productiva (cookie/CSRF)** | Pendiente | Piloto `M01_SESION_WEB` + `M01SesionWebCpTest` CP01–CP07; dominios Sanctum y HTTPS institucional fuera de local/testing |
| **M01 · recuperación de cuenta productiva** | Pendiente | `recuperacion_productiva_pendiente` en `config/bienestar.php`; flujo fuera del sintético |
| **M01 · corte de sesión productivo (inactividad/absoluta)** | Pendiente | Límites 30 min / 8 h verificados con reloj de prueba; política operativa municipal pendiente |
| **M01 · CP08 cambio de contraseña productivo** | Pendiente | Piloto `M01CambioContrasenaCpTest` + E2E `E2E_M01_CAMBIO_CONTRASENA_OK`; revocación masiva de sesiones/tokens fuera de comunicación institucional acordada |
| **M01 · PV-08 alta/invitación productiva** | Pendiente | Piloto CP09–CP10 + E2E `E2E_M01_INVITACION_OK`; fuente de identidad, contacto y evidencia municipal fuera del sintético |
| **M01 · recuperación productiva (canal PV-08)** | Pendiente | Piloto CP11–CP13 + correo simulado; activación de canal institucional (`recuperacion_productiva_pendiente`) |
| **M01 · correo remitente/proveedor productivo (CP15)** | Pendiente | Cola `m01_correo_sim` + transporte simulado; `correo_remitente_productivo_pendiente` en config (`M01_CORREO_SIM_MODO` sintético) |
| **M01 · CP17 HTTPS y cabeceras en hosting municipal** | Pendiente | Local: `artisan serve` sin TLS (`https_local=no_tls` en E2E CP17); terminación HTTPS, HSTS y política de caché en reverse proxy institucional pendiente de validación PV-08 |
| **M01 · CP18 almacén compartido límites (PV-13)** | Pendiente | Piloto SQLite/archivo `m01_limite_contadores` + PHPUnit workers; validación Redis/almacén municipal compartido y calibración en red institucional pendiente |
| **M01 · CP19 corte cookies / transición productiva (PV-14)** | Pendiente | Piloto local/testing con inventario sintético y cliente legado Bearer; corte Sanctum cookie+CSRF y hosting municipal pendiente de aprobación |
| **M13 · catálogo Reportes [T]** (`SOCIOS_VIGENCIA`, `SOLICITUDES`, `BONOS_NOMINA`, exportación masiva `BITACORA`) | Pendiente | M13 p.3 y p.22-23: informes de implementación sujetos a disponibilidad y alcance aprobado. La pantalla `/directorio/reportes` los lista como pendientes; solo **CARTOLA_SOCIO** (RF-18) está operativa en demo. |
| **M13 · Excel ayudas acreditadas en cartola** | Pendiente | Vista previa de bonos en centro Reportes (M10/M09); hoja XLSX alineada a filtros de ayudas queda para acuerdo **BONOS_NOMINA** o ampliación de `CARTOLA_SOCIO`. |
| Publicación matriz de acceso producción | Pendiente | Evidencia acto real fuera del ID sintético 91004 |
| Delegaciones / cupos en PV | Pendiente | Respaldo documental municipal |
| Piloto M07 en producción | Pendiente | `APORTES_PILOTO_PERMISOS_M11` solo local/testing hasta validación |
| M05 BEN-04 · ventana postulación escolaridad | Pendiente | Piloto usa regla M14 sintética; apertura/cierre de postulación no implementados como política municipal |
| M05 BEN-04 · edad máxima y fecha de corte | Pendiente | Límite 24 años inclusivo y `fecha_evaluacion_edad` en regla de prueba; validación productiva fuera del sintético |
| M05 BEN-04 · calendario devengo/pago | Pendiente | 1.ª quincena de abril referenciada en especificación; sin fijar ventana de postulación en código |
| **PV-M03-01 · resolución vigencia carga (baja/reactivación)** | Pendiente | Piloto `M03_PV01_VIGENCIA_SYNTH` + E2E `E2E_M03_VIGENCIA_OK` y API directorio; acto/resolución municipal, evidencia institucional y fuentes distintas de sintético |
| **PV-M03-02 · alta posterior y cruce RUN** | Pendiente | Piloto `M03_PV02_RUN_CRUCE_SYNTH` + pruebas VIG-04/VIG-05; política municipal de cruce y revisión autorizada fuera del sintético |
| **PV-M03-06 · rectificación RUN con evidencia** | Pendiente | Piloto `M03_PV06_RECTIFICACION_RUN_SYNTH` + VIG-06 (API/UI/E2E); acto y archivo privado institucional fuera del sintético |
| **PV-M03-10 / PV-11 · datos históricos legados** | Pendiente | Backfill VIG-10 solo con `M03_PV10_BACKFILL_SYNTH` y fixtures sintéticos; inventario/cruce contra fuentes municipales reales pendiente |
| **PV-M03-13 · motor despliegue backfill** | Pendiente | Verificación SQLite local; homologación en motor institucional validado (M03 p. 15 impresa) |
| M05 BEN-06 · vigencia histórica M03 al evento | Pendiente | Consulta a `carga_familiar_vigencias` / resoluciones; E2E con `M03_SYNTH` no sustituye fuentes municipales |
| M05 BEN-04/BEN-06 · unidad productiva de otorgamiento | Pendiente | `PERIODO_ESCOLAR` vs `EVENTO` en política M14 productiva; duplicados según unidad acordada |
| M05 BEN-08 · clasificación clínica productiva | Pendiente | Piloto conserva `clasificacion_operativa` sintética; evidencia clínica solo en almacenamiento privado |
| M05 BEN-09 · fuentes de informe (Bomberos/DIDECO/etc.) | Pendiente | Lista `fuentes_informe_admitidas` en M14 sintética; homologación municipal de certificados |
| M05 BEN-07 · pago a terceros productivo | Pendiente | Piloto sintético (`M09_PAGO_TERCERO_SYNTH`, bloqueo PAG-05 y circuito E2E `E2E_M09_BEN07_PAGO_OK`); activación municipal, roles Administrador/Secretario y visación PV-03 fuera del sintético |
| M05 BEN-10 · subsanación PV-10 productiva | Pendiente | Flujo socio/API habilitado solo con `M05_PV10_SUBSANACION_SYNTH`; activación municipal pendiente |
| M05 BEN-11 · votación colegiada PV-03 productiva | Pendiente | Caso de prueba BEN-11 cerrado en piloto (`M05_PV03_COLEGIADA_SYNTH`); quórum/roles/visación y acta municipal fuera del sintético (M05 p.1448) |
| M05 BEN-07 · consulta M02 productiva | Pendiente | `M05ConsultaAfiliacionM02Service` usa fechas de ficha demo; evidencia certificada M02 fuera del sintético |
| M02 · vigencia histórica y carencia (RF-05) | Pendiente | `M02_PV_VIGENCIA_AFILIACION_SYNTH` + SOC-01…04/06 PHPUnit; FV-02 y certificación histórica municipal pendientes |
| M02 · reingreso SOC-05 productivo | Pendiente | Piloto `M02_PV_REINGRESO_SYNTH` + `M02ReingresoRrhhTest`; política municipal de continuidad y resolución fuera del sintético |
| **M02 · FV-05 canal entrega alta RR.HH.** | Pendiente | Piloto `M02_PV_ENTREGA_RRHH_SYNTH` + `M02EntregaRrhhTest`; sin destinatarios reales |
| **M02 · PV-12 formato/responsable/período RR.HH.** | Pendiente | Acuse trazable local; homologación municipal de plantilla y calendario de envío |
| M02 · backfill socios históricos SOC-09 | Pendiente | `m02:backfill-socios-legado` + staging sintético; homologación en motor institucional y fuentes municipales |
| M02 · matriz consulta productiva SOC-08/10 | Pendiente | `M02_PV_CONSULTA_PERMISOS_SYNTH`; roles RR.HH./revisor fuera del piloto local |
| **M02 · FV-04 aviso correo rechazo incorporación** | Pendiente | Piloto `M15_CORREO_PRUEBA` + `M02Inc09RechazoAvisoTest`; correo institucional productivo fuera del sintético |
| **M02 · PV-02 período ordinario incorporación** | Pendiente | Piloto `periodo_incorporacion_bloqueante` + `M02IncorporacionInc0506Test`; ventana municipal enero–junio fuera del sintético |