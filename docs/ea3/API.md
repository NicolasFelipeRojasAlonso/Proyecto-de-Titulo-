# API REST — Portal Bienestar Peralillo (EA3)

**Fuente:** `backend/routes/api.php` · `php artisan route:list --path=api` · 2026-12-21.

**Prefijo:** `/api` · **Sesión:** Laravel Sanctum (`Authorization: Bearer <token>`) en rutas protegidas.

**Middleware:**
- Públicas: login, activación y recuperación (M01).
- `auth:sanctum` + rol directorio: `/api/directorio/*`.
- `auth:sanctum` + límites postulante: `/api/socio/*`.
- Permisos M11 (capacidades en `GET /api/auth/me`) en operaciones sensibles.

**Total:** 185 entradas method+path.

## Autenticación (M01)

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/auth/activaciones/confirmar` | `confirmarActivacion` |
| POST | `/api/auth/activaciones/previsualizar` | `previsualizarActivacion` |
| POST | `/api/auth/login` | `login` |
| POST | `/api/auth/logout` | `logout` |
| GET|HEAD | `/api/auth/me` | `me` |
| POST | `/api/auth/password` | `cambiarContrasena` |
| POST | `/api/auth/recuperacion-asistida/confirmar` | `confirmar` |
| POST | `/api/auth/recuperacion-asistida/previsualizar` | `previsualizar` |
| POST | `/api/auth/recuperaciones` | `solicitar` |
| POST | `/api/auth/recuperaciones/confirmar` | `confirmar` |
| POST | `/api/auth/recuperaciones/previsualizar` | `previsualizar` |
| GET|HEAD | `/api/auth/transicion/inventario-sintetico` | `inventarioSintetico` |

## Directorio — alertas

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/alertas/antiguedad` | `index` |

## Directorio — aportes

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/directorio/aportes/abonos/{id}/revertir` | `revertirAbono` |
| POST | `/api/directorio/aportes/importaciones` | `store` |
| GET|HEAD | `/api/directorio/aportes/importaciones/{id}` | `show` |
| POST | `/api/directorio/aportes/importaciones/{id}/confirmar` | `confirmar` |
| POST | `/api/directorio/aportes/importaciones/{id}/descartar` | `descartar` |
| POST | `/api/directorio/aportes/importaciones/{id}/validar` | `validar` |
| GET|HEAD | `/api/directorio/aportes/periodos` | `index` |
| GET|HEAD | `/api/directorio/aportes/periodos/{mes}` | `show` |
| POST | `/api/directorio/aportes/periodos/{mes}/abonos` | `registrarAbono` |
| POST | `/api/directorio/aportes/periodos/{mes}/bases` | `registrarBase` |
| GET|HEAD | `/api/directorio/aportes/periodos/{mes}/conciliaciones` | `historialConciliaciones` |
| POST | `/api/directorio/aportes/periodos/{mes}/conciliaciones/confirmar` | `confirmarConciliacion` |
| POST | `/api/directorio/aportes/periodos/{mes}/conciliaciones/previsualizar` | `previsualizarConciliacion` |
| GET|HEAD | `/api/directorio/aportes/periodos/{mes}/conciliaciones/{version}` | `detalleConciliacion` |
| POST | `/api/directorio/aportes/periodos/{mes}/regularizaciones` | `registrarRegularizacion` |
| POST | `/api/directorio/aportes/regularizaciones/{id}/revertir` | `revertirRegularizacion` |

## Directorio — aportes-municipales

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/aportes-municipales` | `indexAportes` |
| POST | `/api/directorio/aportes-municipales` | `storeAporte` |
| POST | `/api/directorio/aportes-municipales/calcular` | `calcular` |
| GET|HEAD | `/api/directorio/aportes-municipales/respaldos/{documentoId}/descarga` | `descargaRespaldoTransferencia` |
| GET|HEAD | `/api/directorio/aportes-municipales/{id}` | `showAporte` |
| POST | `/api/directorio/aportes-municipales/{id}/confirmar` | `confirmarAporte` |
| GET|HEAD | `/api/directorio/aportes-municipales/{id}/historial` | `historialAporte` |
| POST | `/api/directorio/aportes-municipales/{id}/transferencias` | `storeTransferencia` |

## Directorio — auditoria

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/auditoria/eventos` | `index` |
| GET|HEAD | `/api/directorio/auditoria/eventos/{id}` | `show` |

## Directorio — beneficios

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/directorio/beneficios/registros-administrativos` | `storeRegistroAdministrativo` |
| PATCH | `/api/directorio/beneficios/registros-administrativos/{id}` | `patchRegistroAdministrativo` |
| POST | `/api/directorio/beneficios/registros-administrativos/{id}/documentos` | `storeRegistroAdministrativoDocumento` |
| POST | `/api/directorio/beneficios/registros-administrativos/{id}/enviar` | `enviarRegistroAdministrativo` |
| GET|HEAD | `/api/directorio/beneficios/solicitudes` | `indexSolicitudes` |
| GET|HEAD | `/api/directorio/beneficios/solicitudes/{id}` | `showSolicitud` |
| PATCH | `/api/directorio/beneficios/solicitudes/{id}/destinatario-pago` | `patchDestinatarioPago` |
| GET|HEAD | `/api/directorio/beneficios/solicitudes/{id}/documentos/{documento}/descarga` | `descargarDocumento` |
| POST | `/api/directorio/beneficios/solicitudes/{id}/resolver` | `resolver` |
| POST | `/api/directorio/beneficios/solicitudes/{id}/tomar` | `tomar` |
| POST | `/api/directorio/beneficios/solicitudes/{id}/votar` | `votar` |
| POST | `/api/directorio/beneficios/vacaciones/actos` | `confirmarVacacionesActo` |

## Directorio — bonos-masivos

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/bonos-masivos/decretos-vacaciones/{documentoId}/metadatos` | `metadatosDecretoVacaciones` |
| GET|HEAD | `/api/directorio/bonos-masivos/liquidaciones` | `indexLiquidaciones` |
| POST | `/api/directorio/bonos-masivos/liquidaciones` | `storeLiquidacion` |
| GET|HEAD | `/api/directorio/bonos-masivos/liquidaciones/{id}` | `showLiquidacion` |
| GET|HEAD | `/api/directorio/bonos-masivos/liquidaciones/{id}/avance` | `avance` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/calcular` | `calcular` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/confirmar` | `confirmar` |
| GET|HEAD | `/api/directorio/bonos-masivos/liquidaciones/{id}/exportacion-nomina` | `exportarNomina` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/fuentes` | `cargarFuentes` |
| GET|HEAD | `/api/directorio/bonos-masivos/liquidaciones/{id}/importaciones` | `historialImportaciones` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/importaciones` | `importarLiquidacion` |
| GET|HEAD | `/api/directorio/bonos-masivos/liquidaciones/{id}/partidas` | `partidas` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/partidas/{partidaId}/cerrar-sin-pago` | `cerrarPartidaSinPago` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/procesar` | `procesar` |
| POST | `/api/directorio/bonos-masivos/liquidaciones/{id}/validar` | `validar` |

## Directorio — configuracion

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/configuracion/reglas` | `indexReglas` |
| POST | `/api/directorio/configuracion/reglas` | `storeRegla` |
| GET|HEAD | `/api/directorio/configuracion/reglas/{regla}` | `showRegla` |
| POST | `/api/directorio/configuracion/reglas/{regla}/cierres` | `storeCierre` |
| GET|HEAD | `/api/directorio/configuracion/reglas/{regla}/programaciones` | `indexProgramaciones` |
| POST | `/api/directorio/configuracion/reglas/{regla}/programaciones/{hito}/cancelar` | `cancelarProgramacion` |
| POST | `/api/directorio/configuracion/reglas/{regla}/versiones` | `storeVersion` |
| PATCH | `/api/directorio/configuracion/reglas/{regla}/versiones/{version}` | `patchVersion` |
| POST | `/api/directorio/configuracion/reglas/{regla}/versiones/{version}/descartar` | `descartarVersion` |
| POST | `/api/directorio/configuracion/reglas/{regla}/versiones/{version}/publicar` | `publicar` |
| POST | `/api/directorio/configuracion/reglas/{regla}/versiones/{version}/simular` | `simular` |

## Directorio — documentos

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/directorio/documentos` | `store` |
| GET|HEAD | `/api/directorio/documentos/{id}/descarga` | `descarga` |

## Directorio — finanzas

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/finanzas/entregas/pendientes` | `indexEntregasPendientes` |
| POST | `/api/directorio/finanzas/entregas/{entregaId}/recibir` | `recibirEntrega` |
| GET|HEAD | `/api/directorio/finanzas/movimientos` | `indexMovimientos` |
| GET|HEAD | `/api/directorio/finanzas/movimientos/{id}` | `showMovimiento` |
| POST | `/api/directorio/finanzas/movimientos/{id}/rectificaciones` | `rectificarReembolsoSalud` |
| GET|HEAD | `/api/directorio/finanzas/ordenes` | `indexOrdenes` |
| GET|HEAD | `/api/directorio/finanzas/ordenes/{ordenId}` | `showOrden` |
| POST | `/api/directorio/finanzas/ordenes/{ordenId}/invalidar-m06` | `invalidarOrdenM06` |
| GET|HEAD | `/api/directorio/finanzas/ordenes/{ordenId}/pago-tercero-sintetico` | `pagoTerceroSintetico` |
| POST | `/api/directorio/finanzas/ordenes/{ordenId}/registrar` | `registrarOrden` |
| POST | `/api/directorio/finanzas/ordenes/{ordenId}/visar` | `visarOrden` |

## Directorio — incorporaciones

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/incorporaciones` | `index` |
| GET|HEAD | `/api/directorio/incorporaciones/{folio}` | `show` |
| POST | `/api/directorio/incorporaciones/{folio}/aprobar` | `aprobar` |
| POST | `/api/directorio/incorporaciones/{folio}/rechazar` | `rechazar` |

## Directorio — notificaciones

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/notificaciones` | `index` |

## Directorio — padrones-aporte

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/directorio/padrones-aporte` | `storePadron` |
| GET|HEAD | `/api/directorio/padrones-aporte/{anio}` | `showPadronPorAnio` |
| POST | `/api/directorio/padrones-aporte/{id}/confirmar` | `confirmarPadron` |

## Directorio — reportes

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/reportes/{reporteId}` | `show` |
| GET|HEAD | `/api/directorio/reportes/{reporteId}/descarga` | `descarga` |

## Directorio — seguridad

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/directorio/seguridad/cuentas` | `store` |
| POST | `/api/directorio/seguridad/cuentas/{id}/invitaciones` | `reemitirInvitacion` |
| POST | `/api/directorio/seguridad/cuentas/{id}/recuperacion-asistida` | `abrirRecuperacionAsistida` |
| POST | `/api/directorio/seguridad/cuentas/{id}/recuperacion-asistida/{casoId}/resolver` | `resolverRecuperacionAsistida` |
| GET|HEAD | `/api/directorio/seguridad/cupos` | `index` |
| POST | `/api/directorio/seguridad/cupos/{numero}/asignar` | `asignar` |
| POST | `/api/directorio/seguridad/cupos/{numero}/habilitar` | `habilitar` |
| POST | `/api/directorio/seguridad/cupos/{numero}/revocar` | `revocar` |
| POST | `/api/directorio/seguridad/cupos/{numero}/suspender` | `suspender` |
| GET|HEAD | `/api/directorio/seguridad/delegaciones` | `index` |
| POST | `/api/directorio/seguridad/delegaciones` | `store` |
| GET|HEAD | `/api/directorio/seguridad/delegaciones/elegibles` | `elegibles` |
| POST | `/api/directorio/seguridad/delegaciones/{id}/revocar` | `revocar` |
| GET|HEAD | `/api/directorio/seguridad/politicas` | `index` |
| POST | `/api/directorio/seguridad/politicas` | `store` |
| GET|HEAD | `/api/directorio/seguridad/politicas/{id}` | `show` |
| PATCH | `/api/directorio/seguridad/politicas/{id}` | `update` |
| GET|HEAD | `/api/directorio/seguridad/politicas/{id}/previsualizar` | `previsualizar` |
| POST | `/api/directorio/seguridad/politicas/{id}/publicar` | `publicar` |
| POST | `/api/directorio/seguridad/presidencia/transferir` | `transferir` |
| GET|HEAD | `/api/directorio/seguridad/usuarios` | `index` |
| GET|HEAD | `/api/directorio/seguridad/usuarios/{id}` | `show` |
| GET|HEAD | `/api/directorio/seguridad/usuarios/{id}/historial` | `historial` |

## Directorio — socios

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/socios` | `index` |
| GET|HEAD | `/api/directorio/socios/{id}` | `show` |
| GET|HEAD | `/api/directorio/socios/{id}/afiliacion-vigencia` | `consultarAfiliacionVigencia` |
| GET|HEAD | `/api/directorio/socios/{id}/cartola/aportes` | `aportes` |
| GET|HEAD | `/api/directorio/socios/{id}/cartola/movimientos` | `movimientos` |
| GET|HEAD | `/api/directorio/socios/{id}/cartola/movimientos/{movimientoId}` | `movimientoDetalle` |
| GET|HEAD | `/api/directorio/socios/{id}/cartola/movimientos/{movimientoId}/colilla` | `colilla` |
| GET|HEAD | `/api/directorio/socios/{id}/cartola/movimientos/{movimientoId}/recepcion` | `recepcion` |
| GET|HEAD | `/api/directorio/socios/{id}/cartola/resumen` | `resumen` |
| POST | `/api/directorio/socios/{id}/entrega-rrhh` | `entregaRrhhEnviar` |
| GET|HEAD | `/api/directorio/socios/{id}/entrega-rrhh/{entregaId}` | `consultarEntregaRrhh` |
| POST | `/api/directorio/socios/{id}/entrega-rrhh/{entregaId}/confirmar` | `entregaRrhhConfirmar` |
| POST | `/api/directorio/socios/{id}/reingreso` | `reingreso` |
| POST | `/api/directorio/socios/{socioId}/cargas` | `store` |
| POST | `/api/directorio/socios/{socioId}/cargas/{cargaId}/baja` | `baja` |
| GET|HEAD | `/api/directorio/socios/{socioId}/cargas/{cargaId}/historial-vigencia` | `historial` |
| POST | `/api/directorio/socios/{socioId}/cargas/{cargaId}/reactivacion` | `reactivacion` |
| POST | `/api/directorio/socios/{socioId}/cargas/{cargaId}/rechazar-cambio` | `rechazar` |
| POST | `/api/directorio/socios/{socioId}/cargas/{cargaId}/rectificar-run` | `rectificarRun` |
| GET|HEAD | `/api/directorio/socios/{socioId}/cargas/{cargaId}/vigencia` | `consultar` |
| POST | `/api/directorio/socios/{socioId}/reportes/cartola` | `storeCartolaSocio` |

## Directorio — solicitudes

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/directorio/solicitudes` | `index` |
| GET|HEAD | `/api/directorio/solicitudes/{folio}` | `show` |
| POST | `/api/directorio/solicitudes/{folio}/aprobar` | `aprobar` |
| POST | `/api/directorio/solicitudes/{folio}/observar` | `observar` |
| POST | `/api/directorio/solicitudes/{folio}/pago` | `registrarPago` |
| POST | `/api/directorio/solicitudes/{folio}/rechazar` | `rechazar` |

## Socio — beneficios

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/beneficios/catalogo` | `catalogo` |
| GET|HEAD | `/api/socio/beneficios/politica-subsanacion` | `politicaSubsanacion` |
| GET|HEAD | `/api/socio/beneficios/solicitudes` | `indexSolicitudes` |
| POST | `/api/socio/beneficios/solicitudes` | `storeSolicitud` |
| GET|HEAD | `/api/socio/beneficios/solicitudes/{id}` | `showSolicitud` |
| PATCH | `/api/socio/beneficios/solicitudes/{id}` | `patchSolicitud` |
| POST | `/api/socio/beneficios/solicitudes/{id}/documentos` | `storeDocumento` |
| POST | `/api/socio/beneficios/solicitudes/{id}/enviar` | `enviar` |
| POST | `/api/socio/beneficios/solicitudes/{id}/previsualizar` | `previsualizar` |
| POST | `/api/socio/beneficios/solicitudes/{id}/reenviar` | `reenviar` |
| POST | `/api/socio/beneficios/solicitudes/{id}/subsanacion/documentos` | `storeDocumentoSubsanacion` |

## Socio — cargas-familiares

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/cargas-familiares` | `index` |

## Socio — cartola

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/cartola` | `index` |
| GET|HEAD | `/api/socio/cartola/aportes` | `aportes` |
| GET|HEAD | `/api/socio/cartola/movimientos` | `movimientos` |
| GET|HEAD | `/api/socio/cartola/movimientos/{movimientoId}` | `movimientoDetalle` |
| GET|HEAD | `/api/socio/cartola/movimientos/{movimientoId}/colilla` | `colilla` |
| GET|HEAD | `/api/socio/cartola/movimientos/{movimientoId}/recepcion` | `recepcion` |
| GET|HEAD | `/api/socio/cartola/resumen` | `resumen` |

## Socio — comprobantes

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/comprobantes/incorporacion/{folio}` | `comprobanteIncorporacion` |

## Socio — cupo-salud

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/cupo-salud` | `cupo` |

## Socio — ficha

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/ficha` | `ficha` |

## Socio — incorporacion

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/incorporacion` | `show` |
| POST | `/api/socio/incorporacion` | `store` |

## Socio — notificaciones

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/notificaciones` | `index` |
| POST | `/api/socio/notificaciones/lecturas` | `marcarLecturas` |
| PATCH | `/api/socio/notificaciones/{id}/lectura` | `marcarLectura` |

## Socio — reportes

| Método | Ruta | Controlador |
|--------|------|-------------|
| POST | `/api/socio/reportes` | `store` |
| GET|HEAD | `/api/socio/reportes/{reporteId}` | `show` |
| GET|HEAD | `/api/socio/reportes/{reporteId}/descarga` | `descarga` |

## Socio — solicitudes

| Método | Ruta | Controlador |
|--------|------|-------------|
| GET|HEAD | `/api/socio/solicitudes` | `index` |
| POST | `/api/socio/solicitudes/reembolso` | `store` |
| GET|HEAD | `/api/socio/solicitudes/reembolso/politica-subsanacion` | `politicaSubsanacion` |
| POST | `/api/socio/solicitudes/reembolso/previsualizar` | `previsualizar` |
| POST | `/api/socio/solicitudes/reembolso/{folio}/reenviar` | `reenviar` |
