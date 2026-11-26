# EA2 — Evidencia de implementación (núcleo 40% RF)

**Documento histórico al cierre EA2** (2026-11-21, pasada C4/C5).  
No incluye incorporaciones ni socios (EA3). Estado actual: `docs/evidencias-ea3/VALIDACION.md`.

---

## C3 — Requerimientos funcionales (40%)

| Métrica | Valor |
|---|---|
| RF implementados (núcleo EA2) | 8 de 20 |
| Porcentaje | **40%** |
| Flujo probado E2E | login → solicitud → revisión → aprobación → pago → cartola |

**Tests asociados al flujo:** `ReembolsoFlujoTest::flujo_completo_hasta_cartola`, más validaciones en `ReembolsoSeguridadYWorkflowTest`.

| RF | Estado | Tests principales |
|---|---|---|
| RF-01 | IMPLEMENTADO | `usuario_no_autenticado_recibe_401`, `socio_no_accede_bandeja_directorio`, `directorio_accede_bandeja` |
| RF-05 | IMPLEMENTADO | `ReglasReembolsoTest`, `carencia_bloquea_solicitud` |
| RF-06 | IMPLEMENTADO | `flujo_completo_hasta_cartola`, `documentos_faltantes_rechaza_solicitud` |
| RF-07 | IMPLEMENTADO | `DocumentoRequisitoServiceTest`, `documentos_faltantes_rechaza_solicitud` |
| RF-08 | IMPLEMENTADO | `plazo_bloquea_prestacion_antigua`, `CupoSaludServiceTest`, cupo en feature |
| RF-09 | IMPLEMENTADO | `observar_requiere_causal_y_actualiza_estado`, `rechazar_solicitud_registra_estado` |
| RF-10 | IMPLEMENTADO | `aprobacion_deja_pago_pendiente`, `pago_en_solicitud_no_aprobada_falla`, pago duplicado en flujo |
| RF-18 | IMPLEMENTADO | `flujo_completo_hasta_cartola` (cartola) |

---

## C4 — Arquitectura, calidad y Git

### Entorno de cobertura (medición EA2)

| Ítem | Valor al cierre EA2 |
|---|---|
| Driver | **PCOV** (`php8.5-pcov` o equivalente) |
| Comando | `cd backend && php artisan test --coverage` |
| Ámbito `phpunit.xml` (EA2) | Solo `app/Services/Reembolso/` |

En el cierre EA2, PCOV estaba disponible en el entorno de medición y permitió reportar porcentaje de líneas sobre servicios de Reembolso.

### Arquitectura real

- **Frontend:** Vue 3 + TypeScript (`frontend/src`), capa `src/api/*`, `useSession.ts`, Vite proxy `/api`.
- **Backend:** Laravel 12, API REST, servicios en `app/Services/Reembolso/`.
- **Controladores:** delgados en `app/Http/Controllers/Api/`.
- **Autorización:** Sanctum + `EnsureRolDirectorio` + `SolicitudPolicy`.
- **Persistencia:** ver sección Base de datos.
- **Archivos:** `Storage::disk('local')`.

### SOLID (referencia archivos)

| P | Evidencia |
|---|---|
| S | `ReglasReembolso`, `CupoSaludService`, `DocumentoRequisitoService`, `CrearSolicitudReembolsoService`, `SolicitudWorkflowService` |
| O | `ReglasReembolso::documentosRequeridos` (match por tipo de prestación) |
| L | No aplica |
| I | Rutas `/api/socio/*` vs `/api/directorio/*` |
| D | Inyección de servicios en controladores API |

### Git (instantánea EA2)

| Ítem | Valor |
|---|---|
| Repositorio formalizado | En carpeta del proyecto (integración GitHub posterior en EA3) |
| `.gitignore` | Excluye `.env`, `vendor/`, `node_modules/`, SQLite local, logs y cachés |

---

## C5 — Tests y cobertura (cierre EA2)

### Ejecución

```bash
cd backend && php artisan test
```

| Métrica | Valor **al cierre EA2** |
|---|---|
| Tests ejecutados | **28** |
| Aprobados | **28** |
| Fallidos | **0** |
| Assertions | **53** |
| Cobertura % | **93,1%** (líneas, solo `app/Services/Reembolso/`, vía PCOV) |

### Comando de cobertura

```bash
cd backend && php artisan test --coverage
```

Clases incluidas en el informe de cobertura EA2:  
`ReglasReembolso.php`, `CupoSaludService.php`, `DocumentoRequisitoService.php`, `CrearSolicitudReembolsoService.php`, `SolicitudWorkflowService.php`.

### Matriz de casos requeridos (rúbrica)

| Caso | Cubierto por |
|---|---|
| Carencia &lt;6 meses | `ReglasReembolsoTest`, `carencia_bloquea_solicitud` |
| Carencia ≥6 meses | `ReglasReembolsoTest`, flujo Elena |
| Prestación &gt;30 días | `ReglasReembolsoTest`, `plazo_bloquea_prestacion_antigua` |
| Prestación válida | `flujo_completo_hasta_cartola` |
| Cupo suficiente | flujo completo |
| Solicitud &gt; saldo | `monto_solicitud_mayor_al_saldo_disponible_bloquea` |
| Saldo agotado | `saldo_agotado_bloquea_nueva_solicitud`, `CupoSaludServiceTest` |
| Documentos faltantes | `DocumentoRequisitoServiceTest`, `documentos_faltantes_rechaza_solicitud` |
| Documentos válidos | `documentacion_completa_es_valida`, creación en flujo |
| Observar | `observar_requiere_causal_y_actualiza_estado` |
| Rechazar | `rechazar_solicitud_registra_estado` |
| Aprobación | `aprobacion_deja_pago_pendiente`, flujo completo |
| No aprobada → no pago | `pago_en_solicitud_no_aprobada_falla`, `SolicitudWorkflowServiceTest` |
| Pago correcto | `flujo_completo_hasta_cartola` |
| Segundo pago bloqueado | `flujo_completo_hasta_cartola` |
| Cartola actualizada | `flujo_completo_hasta_cartola` |
| Socio sin autorización admin | `socio_no_accede_bandeja_directorio`, `socio_no_accede_detalle_directorio` |
| Directorio autorizado | `directorio_accede_bandeja` |
| No autenticado | `usuario_no_autenticado_recibe_401` |

---

## Base de datos

| Ítem | Detalle |
|---|---|
| Motor en desarrollo | **SQLite** (`DB_CONNECTION=sqlite`, archivo `database/database.sqlite`) |
| Motor documentado EA1/EA2 | **PostgreSQL** (objetivo de arquitectura) |
| Tests | SQLite **:memory:** vía `phpunit.xml` |
| Compatibilidad PostgreSQL | Alta — migraciones estándar Laravel |

---

## Ejecución demo local (EA2)

Ver `README.md` actualizado para clonación limpia. Credenciales **solo demostración** (dominios `@ejemplo.cl` / `@peralillo.demo`): ver `DemoBienestarSeeder`.

---

## Pendiente validación cliente

- Quórum / votación colegiada del Directorio (EA3 documenta resolución individual).