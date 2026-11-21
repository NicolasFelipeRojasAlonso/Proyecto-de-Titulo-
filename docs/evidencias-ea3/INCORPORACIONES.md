# EA3 — Módulo incorporaciones

## RF implementados

- **RF-02** Solicitud digital de incorporación (socio sin perfil activo).
- **RF-03** Cargas familiares en solicitud (0..n).
- **RF-04** Revisión, aprobación y rechazo por Directorio.
- **RF-05** Integración carencia: `fecha_habilitacion_beneficios = fecha_ingreso + 6 meses` vía `ReglasReembolso::fechaHabilitacionBeneficios` / `cumpleCarencia`.

## API (endpoints reales)

| Método | Ruta | Rol |
|--------|------|-----|
| GET | `/api/socio/incorporacion` | Autenticado (postulante/socio) |
| POST | `/api/socio/incorporacion` | Autenticado sin socio activo |
| GET | `/api/socio/cargas-familiares` | Socio activo |
| GET | `/api/directorio/incorporaciones` | Directorio |
| GET | `/api/directorio/incorporaciones/{folio}` | Directorio |
| POST | `/api/directorio/incorporaciones/{folio}/aprobar` | Directorio |
| POST | `/api/directorio/incorporaciones/{folio}/rechazar` | Directorio |
| GET | `/api/directorio/socios` | Directorio |
| GET | `/api/directorio/socios/{id}` | Directorio |

`GET /api/auth/me` incluye `tiene_socio`, `fecha_ingreso`, `fecha_habilitacion_beneficios`.

## Modelo / tablas

- `solicitudes_incorporacion`
- `incorporacion_cargas`
- `incorporacion_historial`
- `cargas_familiares`
- Columnas nuevas en `socios`: `grado`, `calidad_contractual`, `fecha_habilitacion_beneficios`

No existe entidad `Persona` separada: identidad en solicitud + vínculo `users` / `socios` (diferencia respecto a algunos documentos).

## Archivos principales

### Backend

- `config/bienestar.php`
- `app/Enums/EstadoIncorporacion.php`
- `app/Support/RunChileno.php`
- `app/Models/SolicitudIncorporacion.php`, `IncorporacionCarga.php`, `IncorporacionHistorial.php`, `CargaFamiliar.php`
- `app/Services/Incorporacion/*`
- `app/Http/Controllers/Api/SocioIncorporacionController.php`, `DirectorioIncorporacionController.php`, `DirectorioSocioController.php`, `SocioCargaFamiliarController.php`
- `app/Http/Resources/IncorporacionResource.php`, `SocioDirectorioResource.php`
- `app/Policies/IncorporacionPolicy.php`, `SocioPolicy.php`
- `database/migrations/2026_11_21_190000_create_incorporacion_tables.php`
- `database/seeders/DemoBienestarSeeder.php` (postulantes demo)
- `tests/Feature/IncorporacionFlujoTest.php`, `SociosDirectorioTest.php`
- `tests/Unit/ReglasIncorporacionTest.php`
- `routes/api.php`, `phpunit.xml` (cobertura Incorporación + Reembolso)

### Frontend

- `src/api/incorporacion.ts`, `src/api/socios.ts`
- `src/views/socio/IncorporacionView.vue`
- `src/views/socio/CargasView.vue` (API real)
- `src/views/directorio/IncorporacionesView.vue`
- `src/views/directorio/RevisionIncorporacionView.vue`
- `src/views/directorio/SociosView.vue`, `SocioFichaView.vue`
- `src/router/index.ts`, `src/mocks/navegacion.ts`

## Tests y cobertura (PCOV)

Comando: `php artisan test --coverage` (directorios `app/Services/Incorporacion` y `app/Services/Reembolso`).

| Métrica | Valor |
|---------|-------|
| Total suite | **47** |
| Aprobados | **47** |
| Fallidos | **0** |

### Cobertura servicios Incorporación

| Clase | Líneas |
|-------|--------|
| `ReglasIncorporacion` | **100.0%** |
| `AprobarIncorporacionService` | **97.4%** |
| `RechazarIncorporacionService` | **94.7%** |
| `CrearSolicitudIncorporacionService` | **89.8%** |

Todas ≥ 60%. Promedio ponderado del módulo Incorporación: **~95%**.

### Cobertura servicios Reembolso (sin degradación)

| Clase | Líneas |
|-------|--------|
| `CupoSaludService` | 100.0% |
| `DocumentoRequisitoService` | 100.0% |
| `CrearSolicitudReembolsoService` | 93.2% |
| `SolicitudWorkflowService` | 90.8% |
| `ReglasReembolso` | 88.2% |

Total combinado reportado por PHPUnit: **93.3%**.

## Cierre Socios (Directorio)

- Bandeja **Socios** consume `GET /api/directorio/socios` (búsqueda nombre/RUN, filtro Activos/Todos).
- Ficha en `/directorio/socios/{id}` con cargas, carencia, vínculo a incorporación aprobada.
- Flujo QA: incorporación con 2 cargas → aprobación → socio visible → ficha con 2 cargas y carencia vigente; rechazo no crea socio.

Suite EA2 (reembolsos) permanece en verde.

Build frontend: `npm run build` OK.

## Pendientes de cliente

- **PV-02** Período enero–junio: `periodo_incorporacion_bloqueante = false`; solo advertencia (`PENDIENTE_VALIDACION_CLIENTE_PV02`).
- **PV-03** Aprobación colegiada no implementada (`PENDIENTE_VALIDACION_CLIENTE_APROBACION_COLEGIADA`).
- **PV-08** Creación/activación definitiva de cuentas de socio: pendiente; postulante = usuario `Socio` sin registro `socios`.

## Credenciales demo QA

| Usuario | Contraseña | Uso |
|---------|------------|-----|
| `pedro.postulante@ejemplo.cl` | `socio123` | Enviar incorporación (aprobación) |
| `maria.rechazo@ejemplo.cl` | `socio123` | Segunda solicitud (rechazo) |
| `directorio@peralillo.demo` | `directorio123` | Bandeja y resolución |

## Capturas sugeridas

1. Formulario solicitud con checkbox 4% y cargas.
2. Comprobante folio estado Pendiente (socio).
3. Advertencia período enero–junio (si aplica mes actual).
4. Bandeja Directorio con filtros.
5. Detalle incorporación con cargas.
6. Aprobación: fechas ingreso y habilitación +6 meses.
7. Rechazo con causal.
8. `Cargas familiares` del socio aprobado.
9. Reembolso bloqueado por carencia (cupo `carencia_cumplida: false`).

## Auditoría documentación vs código

| Documentado | Código real |
|-------------|-------------|
| Entidad Persona | No modelada; datos en `solicitudes_incorporacion` + `users` |
| Uploads obligatorios | No exigidos |
| Bloqueo enero–junio | Parametrizable; hoy no bloqueante |
| Cuenta automática al aprobar | No implementada (PV-08) |