# Modelo de datos — Portal Bienestar Peralillo (EA3)

**Fuente de verdad:** migraciones en `backend/database/migrations/` (61 archivos).  
**Motor piloto:** SQLite (`demo_municipal_peralillo.sqlite`). **Producción:** mismo esquema vía `php artisan migrate`.

Este documento resume dominios y relaciones principales. El detalle de columnas está en cada migración.

---

## 1. ERD núcleo (socio, salud, pagos)

```mermaid
erDiagram
  users ||--o| socios : "user_id"
  socios ||--o{ solicitudes : "socio_id"
  solicitudes ||--o{ solicitud_documentos : "solicitud_id"
  solicitudes ||--o{ solicitud_historial : "solicitud_id"
  solicitudes ||--o| pagos : "solicitud_id"
  socios ||--o{ cupo_movimientos : "socio_id"
  solicitudes ||--o{ cupo_movimientos : "opcional"
  pagos ||--o{ cupo_movimientos : "opcional"

  users {
    bigint id PK
    string email
    string rol
  }
  socios {
    bigint id PK
    bigint user_id FK
    string run
    date fecha_ingreso
  }
  solicitudes {
    bigint id PK
    string folio UK
    string estado
    uint monto_solicitado
  }
  pagos {
    bigint id PK
    string medio
    string referencia
    uint monto
  }
```

**Migración base:** `2026_11_16_200000_create_bienestar_core_tables.php`.

---

## 2. ERD incorporación (M02)

```mermaid
erDiagram
  solicitudes_incorporacion ||--o{ incorporacion_cargas : "incorporacion_id"
  solicitudes_incorporacion ||--o{ incorporacion_historial : "incorporacion_id"
  solicitudes_incorporacion }o--|| users : "revisión"

  solicitudes_incorporacion {
    bigint id PK
    string folio UK
    string estado
  }
```

**Migración:** `2026_11_21_190000_create_incorporacion_tables.php` (+ vigencias `socio_afiliacion_vigencias`, entrega RRHH M02).

---

## 3. ERD acceso y permisos (M11)

```mermaid
erDiagram
  politicas_acceso ||--o{ roles : "politica_id"
  roles ||--o{ rol_permiso : "rol_id"
  permisos ||--o{ rol_permiso : "permiso_id"
  cupos_directivos ||--o{ ocupaciones_directivas : "cupo_id"
  users ||--o{ ocupaciones_directivas : "usuario_id"
  users ||--o{ usuario_rol : "user_id"
  roles ||--o{ usuario_rol : "rol_id"
  users ||--o{ delegaciones_permiso : "delegante/delegado"
```

**Migración:** `2026_12_01_210000_m11_acceso_esquema.php` (+ idempotencia/auditoría M11).

---

## 4. ERD beneficios y finanzas (M05 / M09 / M06)

```mermaid
erDiagram
  beneficios_solicitudes ||--o{ beneficios_solicitud_documentos : "solicitud_id"
  beneficios_solicitudes ||--o{ m09_ordenes_pago : "beneficio"
  movimientos_financieros ||--o{ finanzas_rectificaciones_reembolso : "movimiento"
  m06_liquidaciones ||--o{ m06_liquidacion_partidas : "liquidacion_id"
  m06_liquidacion_partidas ||--o{ beneficio_otorgamientos : "partida"
```

Tablas representativas:

| Tabla | Propósito |
|-------|-----------|
| `beneficios_solicitudes` | Solicitudes de beneficio del socio |
| `m09_ordenes_pago` | Órdenes y registro de pago finanzas |
| `movimientos_financieros` | Egresos/ingresos consolidados |
| `m06_liquidaciones` / `m06_liquidacion_partidas` | Bonos masivos y nómina |

---

## 5. ERD aportes y conciliación

| Tabla | Propósito |
|-------|-----------|
| `periodos_aporte` | Períodos mensuales |
| `bases_aporte_periodo` / `bases_aporte_socio` | Bases de descuento |
| `abonos_aporte` / `descuentos_socio` | Movimientos de aporte |
| `conciliaciones_aporte` | Versiones de conciliación |
| `importaciones_descuento` | Cargas desde planilla |

Migraciones: `2026_11_21_210000_*` … `2026_11_22_*`.

---

## 6. ERD cartola y reportes (M10 / M13)

| Tabla | Propósito |
|-------|-----------|
| `cupo_movimientos` | Movimientos salud en cartola |
| `m10_cartola_asignaciones` | Asignaciones sintéticas demo |
| `reporte_socio_solicitudes` | Cola de exportación Excel RF-18 |
| `m13_reporte_revision_*` (migr. ayudas) | Huellas de revisión para export coherente |

---

## 7. Catálogo de tablas por módulo

| Módulo | Tablas (principal) |
|--------|-------------------|
| **Laravel / infra** | `users`, `personal_access_tokens`, `cache`, `jobs` |
| **M01** | `m01_enlaces_acceso`, `m01_recuperacion_*`, `m01_correo_sim`, `m01_limite_contadores` |
| **M02** | `socios`, `solicitudes_incorporacion`, `socio_afiliacion_vigencias`, `m02_entrega_rrhh` |
| **M03** | `cargas_familiares`*, `carga_familiar_vigencias`, `carga_identidades` |
| **M04** | `m04_salud_cupo_reservas`, `m04_salud_cupo_candados` |
| **M05** | `beneficios_solicitudes`, `beneficios_solicitud_votos` |
| **M06** | `m06_liquidaciones`, `m06_importaciones_bonos`, `beneficio_otorgamientos` |
| **M08** | `padrones_aporte`, `aportes_municipales`, `aporte_municipal_transferencias` |
| **M09** | `m09_ordenes_pago`, `movimientos_financieros`, `finanzas_rectificaciones_*` |
| **M10** | `cupo_movimientos`, `m10_cartola_asignaciones` |
| **M11** | `roles`, `permisos`, `politicas_acceso`, `ocupaciones_directivas`, `m11_mutacion_idempotencia` |
| **M12** | `m12_bitacora_eventos` |
| **M13** | `reporte_socio_solicitudes` |
| **M14** | `reglas_configuracion`, `configuracion_versiones` |
| **M15** | `m15_notificaciones`, `m15_escalaciones_emitidas` |

\* Tabla `cargas_familiares` definida en migraciones M03 posteriores al núcleo.

**Conteo aproximado:** más de **90** tablas de dominio (incluye tablas de idempotencia, staging legado y trazas de concurrencia para pruebas).

---

## 8. Regenerar esquema local

```bash
cd backend
php artisan migrate:fresh   # solo desarrollo; destruye datos
# Demo municipal (no versionada en Git):
php scripts/prepare_demo_municipal_sqlite.php
```

Los archivos `backend/database/*.sqlite` y metadatos `.demo_*` están en `.gitignore`.