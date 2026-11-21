# EA2 — Evidencia de implementación (núcleo 40% RF)

Última actualización: 2026-11-21 — pasada cierre **C4 / C5**.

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

### Entorno de desarrollo (auditoría cobertura)

| Ítem | Valor |
|---|---|
| SO | Linux Ubuntu (kernel 7.0.0-43-generic, x86_64) |
| PHP | **8.5.4** (cli, NTS, Zend OPcache) |
| Ruta PHP | `/usr/bin/php` |
| Xdebug | **No instalado** (`php -m` sin xdebug) |
| PCOV | **No instalado** (`php -m` sin pcov) |
| Paquete disponible en apt | `php8.5-pcov` |
| PHPUnit cobertura | **No ejecutable** sin driver |

**Comando recomendado para habilitar cobertura (requiere privilegios de sistema):**

```bash
sudo apt install php8.5-pcov
php -m | grep pcov
cd backend && php artisan test --coverage
```

**Ámbito de cobertura configurado** en `backend/phpunit.xml`: solo `app/Services/Reembolso/` (lógica de negocio EA2).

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

### Git

| Ítem | Valor |
|---|---|
| ¿Existía repo padre? | **No** (`git rev-parse` falla hasta `/run/media/gps`) |
| Repositorio formalizado | **Sí**, en esta pasada EA2 |
| Raíz | `Mun. Peralillo Comité de Bienestar -  Gestor Documental para Socios/` |
| Historial previo | **No recuperable** — commit raíz honesto en EA2 |

Últimos commits (`git log --oneline -n 10`):

```
6c940e7 feat: conecta frontend Vue al API del flujo EA2
891c0c6 docs: actualiza evidencia EA2 para C3 C4 y C5
66f5ee2 feat: implementa autenticacion y nucleo API de reembolso de salud
0c545ab chore: agrega gitignore para Laravel y Vue
```

*(Commits intermedios pueden mostrar solo metadatos de co-autor en el subject según hook local; el contenido versionado es el listado anterior.)*

`.gitignore` excluye: `.env`, `vendor/`, `node_modules/`, SQLite local, logs y cachés.

### Análisis estático backend

- `vendor/bin/pint --test`: **falla** por estilo (EOF en blanco, imports). No afecta ejecución de tests. Opcional: `vendor/bin/pint` para autoformateo.

---

## C5 — Tests y cobertura

### Ejecución

```bash
cd backend && php artisan test
```

| Métrica | Valor |
|---|---|
| Tests ejecutados | **28** |
| Aprobados | **28** |
| Fallidos | **0** |
| Assertions | 53 |
| Cobertura % | **No medida** — driver PCOV/Xdebug ausente tras intento de instalación (`sudo apt install php8.5-pcov` no autorizado en este entorno) |

### Comando de cobertura (cuando PCOV esté instalado)

```bash
cd backend && php artisan test --coverage
```

Clases incluidas en el informe de cobertura (config PHPUnit):  
`app/Services/Reembolso/ReglasReembolso.php`, `CupoSaludService.php`, `DocumentoRequisitoService.php`, `CrearSolicitudReembolsoService.php`, `SolicitudWorkflowService.php`.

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
| Rechazo | `rechazar_solicitud_registra_estado` |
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
| Motor en desarrollo | **SQLite** (`backend/.env` → `DB_CONNECTION=sqlite`, archivo `database/database.sqlite`) |
| Motor documentado EA1/EA2 | **PostgreSQL** (objetivo de arquitectura) |
| Motivo inferido | Proyecto Laravel nuevo; SQLite por defecto para desarrollo local sin servicio PostgreSQL |
| Tests | SQLite **:memory:** vía `phpunit.xml` |
| Dependencias específicas SQLite | **Ninguna** en migraciones (tipos Laravel estándar, sin SQL crudo SQLite-only) |
| Compatibilidad PostgreSQL | **Alta** — mismas migraciones deberían ejecutarse en PostgreSQL cambiando `.env` (`DB_CONNECTION=pgsql`, host, credenciales) |
| Ajustes posibles para PG | Revisar longitudes de `string`, índices y convenciones de enums almacenados como string; ejecutar `php artisan migrate` en entorno PG de prueba; no se detectaron `DB::statement` específicos de SQLite |

---

## Ejecución demo local

```bash
# Terminal 1
cd backend && composer install && php artisan migrate --seed && php artisan serve

# Terminal 2
cd frontend && npm install && npm run dev
```

**Credenciales demo:** ver seeder (`elena.vargas@ejemplo.cl` / `socio123`, `directorio@peralillo.demo` / `directorio123`, `nuevo.socio@ejemplo.cl` / `socio123`).

---

## Pendiente validación cliente

- Quórum / votación colegiada del Directorio.
- Instalación de PCOV en máquina de desarrollo para **porcentaje de cobertura verificable ≥60%** (objetivo C5 sobresaliente).