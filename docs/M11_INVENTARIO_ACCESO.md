# M11 · Inventario de acceso (Etapa 1)

Base: rama `feature/roles-permisos` @ `7a2a974`. Transición EA2: autenticación **Sanctum**, columna **`users.rol`** (`socio` | `directorio`), middleware **`EnsureRolDirectorio`**, **Policies** de Laravel y guardas **`meta.rol`** en Vue. El rol legado `directorio` **no** genera ocupaciones M11 ni permisos efectivos en esta entrega.

Referencias: M11 p. 15–16 (inventario y migración aditiva), M07 p. 18 (átomos), M11 p. 5–7 (catálogo).

---

## Autenticación y sesión

| Ruta / acción | Control actual | Permiso atómico M11 (futuro) |
|---------------|----------------|------------------------------|
| `POST /api/auth/login` | Público; credenciales M01 | — |
| `POST /api/auth/logout` | `auth:sanctum` | — |
| `GET /api/auth/me` | `auth:sanctum` | — |

---

## Portal socio (`auth:sanctum`, sin `EnsureRolDirectorio`)

| Ruta | Control actual | Permiso atómico |
|------|----------------|-----------------|
| `GET /socio/incorporacion` | Sesión; ownership en servicios | Contexto socio M01/M04 |
| `POST /socio/incorporacion` | Idem | Idem |
| `GET /socio/cargas-familiares` | Sesión socio | Propios M02 |
| `GET /socio/cupo-salud` | Sesión socio | Propios M04 |
| `GET /socio/solicitudes` | `SocioPolicy` / ownership | `reembolsos.solicitud.consultar` (propio) |
| `POST /socio/solicitudes/reembolso` | Sesión socio | Alta solicitud propia |
| `GET /socio/cartola` | Sesión socio | Cartola propia M10 |

### Vue (`meta.rol === 'socio'`)

Rutas bajo `/socio/*` en `frontend/src/router/index.ts`: `beforeEach` redirige si `rol` distinto de `meta.rol`.

---

## Directorio (`auth:sanctum` + `EnsureRolDirectorio` → `users.rol === 'directorio'`)

### Reembolsos y finanzas operativa

| Ruta | Control actual | Permiso atómico |
|------|----------------|-----------------|
| `GET /directorio/solicitudes` | Solo middleware directorio | `reembolsos.solicitud.consultar` |
| `GET /directorio/solicitudes/{folio}` | `SolicitudPolicy::view` | `reembolsos.solicitud.consultar` |
| `POST .../observar`, `/rechazar`, `/aprobar`, `/pago` | `SolicitudPolicy::updateDirectorio` | `reembolsos.solicitud.resolver` (+ M09 en pago) |

### Incorporaciones

| Ruta | Control actual | Permiso atómico |
|------|----------------|-----------------|
| `GET /directorio/incorporaciones` | Middleware directorio | `incorporaciones.solicitud.consultar` |
| `GET /directorio/incorporaciones/{folio}` | `IncorporacionPolicy::view` | `incorporaciones.solicitud.consultar` |
| `POST .../aprobar`, `/rechazar` | `IncorporacionPolicy::resolver` | `incorporaciones.solicitud.resolver` |

### Socios

| Ruta | Control actual | Permiso atómico |
|------|----------------|-----------------|
| `GET /directorio/socios` | `SocioPolicy::viewAny` → `esDirectorio()` | `socios.ficha.consultar` |
| `GET /directorio/socios/{id}` | `SocioPolicy::view` | `socios.ficha.consultar` |

### Vue directorio

Todas las rutas `directorio/*` exigen `meta.rol === 'directorio'`. Placeholders (`usuarios`, `auditoria`, etc.) visibles con el mismo guard; API M11 `/directorio/seguridad` aún no expuesta.

---

## M07 · Aportes y conciliación (consultas, mutaciones, descargas)

Todas bajo prefijo `/api/directorio/...` con **`AportesOperativo::disponible()`** (flag entorno) además de políticas.

| Ruta | Policy / control | Permiso atómico (M07 p. 18) |
|------|------------------|----------------------------|
| `GET /aportes/periodos` | `PeriodoAportePolicy::viewAny` | `aportes.periodo.consultar` |
| `GET /aportes/periodos/{mes}` | `PeriodoAportePolicy::view` | `aportes.periodo.consultar` |
| `POST /aportes/periodos/{mes}/bases` | `registrarBase` | `aportes.base.registrar` |
| `POST /aportes/periodos/{mes}/abonos` | `registrarAbono` | `aportes.abono.registrar` |
| `POST /aportes/periodos/{mes}/regularizaciones` | `registrarRegularizacion` | `aportes.regularizacion.registrar` |
| `GET .../conciliaciones` | `historialConciliacion` | `aportes.historial.consultar` |
| `GET .../conciliaciones/{version}` | `historialConciliacion` | `aportes.historial.consultar` |
| `POST .../conciliaciones/previsualizar` | `previsualizarConciliacion` | `aportes.conciliacion.previsualizar` |
| `POST .../conciliaciones/confirmar` | `confirmarConciliacion` | `aportes.conciliacion.confirmar` |
| `POST /aportes/importaciones` | `ImportacionDescuentoPolicy::crear` | `aportes.importacion.cargar` |
| `POST .../{id}/validar` | `validar` (+ titular `cargado_por`) | `aportes.importacion.validar` |
| `POST .../{id}/confirmar` | `confirmar` | `aportes.importacion.confirmar` |
| `POST .../{id}/descartar` | `descartar` | `aportes.importacion.descartar` |
| `GET .../{id}` | `view` | `aportes.importacion.validar` / consulta |
| `POST /aportes/abonos/{id}/revertir` | `AbonoAportePolicy::revertir` | `aportes.abono.revertir` |
| `POST /aportes/regularizaciones/{id}/revertir` | `RegularizacionAportePolicy::revertir` | `aportes.regularizacion.revertir` |
| `POST /documentos` | `esDirectorio()` + `authorize view` período | `aportes.base.registrar` / carga M07 |
| `GET /documentos/{id}/descarga` | `esDirectorio()` + `PeriodoAportePolicy::view` + servicio autorización documento | **`aportes.documento.descargar`** |

Notas:

- Importación: titularidad del lote (`cargado_por === user.id`) sustituye granularidad hasta M11.
- `sustituir`: comentario `PENDIENTE_M11` → `aportes.importacion.sustituir`.
- Descarga: `AutorizarDescargaDocumentoAporteService` preparado para permiso atómico.

### Vue M07

`directorio/aportes` (`AportesView.vue`) accesible con `meta.rol: directorio`; sin comprobación de permisos granulares en cliente.

---

## Resumen de capas

| Capa | Comportamiento hoy |
|------|-------------------|
| Sanctum | Token en rutas `/api/*` excepto login |
| `users.rol` | Binario socio/directorio en login y `AuthController::me` |
| `EnsureRolDirectorio` | 403 si no `esDirectorio()` en grupo `/directorio` |
| Policies | Mayormente `esDirectorio()` + reglas M07 (`AportesOperativo`, titular lote) |
| Vue `meta.rol` | Separación de layouts socio/directorio |

---

## Fuera de alcance en esta entrega

- Resolución de capacidades efectivas M11.
- Ciclo de ocupación de cupos 1–7.
- Sustitución de middleware/policy por códigos del catálogo.
- API `/directorio/seguridad` (M11 p. 13).