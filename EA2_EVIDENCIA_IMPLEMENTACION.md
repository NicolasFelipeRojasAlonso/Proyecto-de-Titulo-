# EA2 — Evidencia de implementación (núcleo 40% RF)

Fecha de registro: 2026-11-21 (entorno local de desarrollo).

## A. Estado de los 8 RF

| RF | Estado | Backend | Frontend | Test | Evidencia |
|---|---|---|---|---|---|
| RF-01 Autenticación y acceso | IMPLEMENTADO | Sanctum token + middleware rol | Login real, guards router | `ReembolsoFlujoTest::socio_no_accede_bandeja_directorio` | Login `elena.vargas@ejemplo.cl` / `directorio@peralillo.demo` |
| RF-05 Carencia reglamentaria | IMPLEMENTADO | `ReglasReembolso::cumpleCarencia` | Validación visual + mensaje | `ReglasReembolsoTest`, `ReembolsoFlujoTest::carencia_bloquea_solicitud` | Usuario `nuevo.socio@ejemplo.cl` |
| RF-06 Solicitud reembolso | IMPLEMENTADO | `CrearSolicitudReembolsoService` | `ReembolsoView.vue` multipart | `ReembolsoFlujoTest::flujo_completo_hasta_cartola` | Folio numérico desde BD |
| RF-07 Validación documental | IMPLEMENTADO | `DocumentoRequisitoService` | Requisitos por tipo | `DocumentoRequisitoServiceTest` | Archivos en `storage/app` privado |
| RF-08 Plazo y cupo anual | IMPLEMENTADO | `ReglasReembolso`, `CupoSaludService` | Cupo en reembolso/cartola | `ReglasReembolsoTest`, `CupoSaludServiceTest` | Tope $150.000, 30 días |
| RF-09 Revisión/observaciones | IMPLEMENTADO | `SolicitudWorkflowService` | `RevisionView.vue` | Flujo feature (aprobar/observar) | Acción individual directorio |
| RF-10 Aprobación y pago | IMPLEMENTADO | Aprobar → `pago_pendiente`; pago → `pagada` | Panel pago en revisión | Pago duplicado 422 en feature | Transacción BD en workflow |
| RF-18 Cartola | IMPLEMENTADO | `SocioCartolaController` + `cupo_movimientos` | `CartolaView.vue` | Cartola en feature test | Movimiento tras pago |

**RF implementados / 20 × 100:** 8 / 20 = **40%** (solo los 8 RF priorizados del núcleo EA2).

## B. Arquitectura real

- **Frontend:** `frontend/src` — Vue 3 + TS, `src/api/*`, composable `useSession`, proxy Vite `/api` → Laravel.
- **Backend:** `backend/app` — Laravel 12, API REST JSON en `routes/api.php`.
- **Servicios:** `app/Services/Reembolso/*` (reglas, cupo, documentos, creación, workflow).
- **Controladores:** `app/Http/Controllers/Api/*` delgados.
- **Autorización:** `EnsureRolDirectorio`, `SolicitudPolicy`, `AuthorizesRequests` en `Controller`.
- **Persistencia:** SQLite en `.env` de desarrollo (`DB_CONNECTION=sqlite`). **Nota:** EA1/EA2 documentan PostgreSQL; motor real actual = SQLite (no migrado en esta pasada).
- **Archivos:** `Storage::disk('local')` en creación de solicitud.

## C. SOLID

| Principio | Aplica | Ubicación | Justificación |
|---|---|---|---|
| S | Sí | `ReglasReembolso`, `CupoSaludService`, `SolicitudWorkflowService` | Cada clase con una responsabilidad de negocio |
| O | Sí | `ReglasReembolso::documentosRequeridos` (match por tipo) | Extensible agregando tipos sin tocar controladores |
| L | No aplica | — | Sin jerarquías de sustitución relevantes |
| I | Sí | API separada socio/directorio en rutas | Clientes consumen contratos acotados por prefijo |
| D | Sí | Inyección en controladores (`CrearSolicitudReembolsoService`, etc.) | Controladores dependen de abstracciones de servicio |

## D. Tests

- **Comando:** `cd backend && php artisan test`
- **Total:** 15 tests
- **Aprobados:** 15
- **Fallidos:** 0
- **Cobertura:** No medible en este entorno — `php artisan test --coverage` responde: *Code coverage driver not available. Did you install Xdebug or PCOV?*
- **Módulo cubierto por diseño de pruebas:** `app/Services/Reembolso/*` y flujo API en `tests/Feature/ReembolsoFlujoTest.php`.

Para cobertura formal EA2: instalar PCOV (`pecl install pcov`) y re-ejecutar con `--coverage`.

## E. Git

No hay repositorio git inicializado en la ruta del proyecto (`git log` falla en el volumen actual).

**Propuesta de commits (si se versiona después):**

1. `feat(backend): núcleo API reembolso, auth Sanctum y migraciones bienestar`
2. `test(backend): reglas reembolso, cupo y flujo feature extremo a extremo`
3. `feat(frontend): conectar login, reembolso, bandeja, pago y cartola a API`

## F. Archivos nuevos/modificados (resumen)

**Nuevos (backend):** migración core, modelos, enums, servicios Reembolso, controladores API, policies, middleware, seeders, tests.

**Nuevos (frontend):** `src/api/client.ts`, `auth.ts`, `reembolso.ts`, `utils/md5.ts` (vía `js-md5`), `.env.example`.

**Modificados (frontend):** `useSession.ts`, `LoginView.vue`, `ReembolsoView.vue`, `SolicitudesSocioView.vue`, `CartolaView.vue`, `SolicitudesView.vue`, `RevisionView.vue`, `AppHeader.vue`, `main.ts`, `vite.config.ts`.

## G. Evidencia visual para informe

| # | Pantalla | Acción | Resultado esperado | RF |
|---|---|---|---|---|
| 1 | Login | Ingresar socio carencia | Mensaje credenciales o bloqueo posterior | RF-01 |
| 2 | Reembolso | Crear con `nuevo.socio@ejemplo.cl` | Error carencia 6 meses | RF-05 |
| 3 | Reembolso | Fecha >30 días | Error backend plazo | RF-08 |
| 4 | Reembolso | Adjuntar docs + enviar | Folio real #00000X | RF-06, RF-07 |
| 5 | Mis solicitudes | Listar | Solicitud pendiente | RF-06 |
| 6 | Directorio bandeja | Ver solicitud | Aparece en tabla | RF-09 |
| 7 | Revisión | Observar con texto | Estado observada + historial | RF-09 |
| 8 | Revisión | Aprobar otra | Estado pago pendiente | RF-10 |
| 9 | Revisión | Registrar transferencia | Estado pagada | RF-10 |
| 10 | Cartola socio | Abrir tras pago | Movimiento y saldo $125.000 | RF-18 |

## H. Ejecución demo local

```bash
# Terminal 1
cd backend && composer install && php artisan migrate --seed && php artisan serve

# Terminal 2
cd frontend && npm install && npm run dev
```

**Usuarios demo (seeder):**

| Perfil | Email | Clave |
|---|---|---|
| Socio OK | `elena.vargas@ejemplo.cl` | `socio123` |
| Socio carencia | `nuevo.socio@ejemplo.cl` | `socio123` |
| Directorio | `directorio@peralillo.demo` | `directorio123` |

## I. Pendiente validación cliente

- Quórum / votación colegiada del Directorio (decisión individual implementada para EA2).