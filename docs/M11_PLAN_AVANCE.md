# M11 · Plan de avance (rama `feature/roles-permisos`)

Base rama: `dd1fb1e` (hash plan). Datos sintéticos en local/testing. Aprobaciones municipales: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

## Verificación CU (M11)

| CU | Commit | PHPUnit | Build | Playwright | Notas |
|----|--------|---------|-------|------------|-------|
| CU-06 Delegaciones | `2413702` | 182 | OK | `E2E_M11_DELEGACIONES_OK` | SEC-04–06 |
| CU-07 Matrices | `0ccf503` | 189 | OK | `E2E_M11_POLITICA_OK` | ACC-09, SEC-08 |
| CU-01 Ficha/historial | `efa4445` | 189 | OK | `E2E_M11_FICHA_OK` | Permisos independientes |

## Integraciones plan maestro

| Entrega | Commit | PHPUnit (cierre) | Build | Playwright / notas |
|---------|--------|------------------|-------|---------------------|
| M01 ↔ M11 Sesión | `29f06116d0b88251da687db33f6aa1ac8765bff3` | 197 passed | OK | `refrescarCapacidadesSesion`, nav por M11, test suspensión + cartola |
| M11 → M12 Bitácora | `c8749302fd713605ccb162908b1ff1fc842a21da` | 197 passed | — | `m12_bitacora_eventos`, unicidad operación, rollback |
| M11 → M07 Piloto | `40e235db1c3195e2940fe4fe7d080d2ed03a8705` | 197 passed | OK | `APORTES_PILOTO_PERMISOS_M11`, `E2E_APORTES_HISTORIAL_DESCARGA_OK` |
| M07 piloto verificado (E2E) | `09b6bc2` | (véase cierre) | OK | `E2E_M07_PILOTO_PERMISOS_OK`; legado: `E2E_APORTES_HISTORIAL_DESCARGA_OK` sin piloto |
| M12 consulta bitácora (lectura) | `dadd8f4` | (véase cierre) | OK | `E2E_M12_AUDITORIA_OK`, API `directorio/auditoria/eventos` |
| M07 → M12 Bitácora | `5416cc7` | 205 passed | OK | `E2E_M07_M12_AUDITORIA_ABONO_OK`, piloto `E2E_M07_PILOTO_PERMISOS_OK` |
| M04/M09 → M12 (pago reembolso) | `3873eeb` | 208 passed | — | `M12M04M09BitacoraIntegracionTest`, correlación única operación |
| M04/M09 fuente salud (cartola) | `39183a1` | 212 passed | — | egreso `REEMBOLSO_SALUD`, proyecciones cupo/pago |
| M10 cartola salud (socio) | `773ed25` | 212 passed | OK | `E2E_M10_CARTOLA_SALUD_OK`, `M10CartolaSaludTest` |
| M10 cartola aportes (socio) | `cd30e6c` | 216 passed | OK | `E2E_M10_CARTOLA_APORTES_OK`, `M10CartolaAportesTest` |
| M13 export cartola salud | `a6dbc1b` | 221 passed | OK | `E2E_M13_CARTOLA_EXPORT_SALUD_OK`, `M13CartolaSaludExportTest` |
| M13 export cartola aportes | `8df39dd` | 223 passed | OK | `M13CartolaAportesExportTest` |
| M13 export CON-09 (cierre) | *(commit M13)* | 230 passed | OK | `M13CartolaExportCon09Test`, Playwright `e2e-m13-cartola-export-con09.mjs` + `verify_e2e_m13_export_con09_xlsx.php` |
| M14 configuración (flujo 1) | *(commit M14)* | 230 passed | OK | `M14ConfiguracionFlujoTest`, UI `ConfiguracionView.vue`, Playwright `e2e-m14-configuracion.mjs` |

### Última salida PHPUnit

```
Tests:    230 passed (1457 assertions)
Duration: ~11s
```

### Playwright (entregas 2026-12-02)

| Escenario | Salida clave |
|-----------|----------------|
| Cartola salud M10 (`prepare_e2e_m10_cartola_salud.php`) | `E2E_M10_CARTOLA_SALUD_OK` |
| Cartola aportes M10 (`prepare_e2e_m10_cartola_aportes.php`, CON-09) | `E2E_M10_CARTOLA_APORTES_OK` |
| Export cartola salud M13 (`prepare_e2e_m10_cartola_salud.php`) | `E2E_M13_CARTOLA_EXPORT_SALUD_OK` |
| Export CON-09 M13 (`prepare_e2e_m13_cartola_export_con09.php`, XLSX Salud+Aportes «En revisión») | `E2E_M13_CARTOLA_EXPORT_CON09_OK` / `VERIFY_M13_EXPORT_CON09_OK` |
| Configuración M14 (`prepare_e2e_m14_configuracion.php`) | `E2E_M14_CONFIGURACION_OK` |
| Piloto M07 | `E2E_M07_PILOTO_PERMISOS_OK` |
| M07 abono + auditoría M12 | `E2E_M07_M12_AUDITORIA_ABONO_OK` |
| Auditoría M12 | `E2E_M12_AUDITORIA_OK` |

### Comandos de verificación

```bash
cd backend && php artisan test
cd frontend && npm run build
# M10 cartola salud
cd backend && php scripts/prepare_e2e_m10_cartola_salud.php
DB_DATABASE=.../m10_cartola_salud_e2e.sqlite php artisan serve --port=8001
cd frontend && npm run dev -- --port=5173
node scripts/e2e-m10-cartola-salud.mjs
# M10 cartola aportes
cd backend && php scripts/prepare_e2e_m10_cartola_aportes.php
DB_CONNECTION=sqlite DB_DATABASE=.../m10_cartola_aportes_e2e.sqlite php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
node scripts/e2e-m10-cartola-aportes.mjs
# M13 export cartola salud
cd backend && php scripts/prepare_e2e_m10_cartola_salud.php
DB_CONNECTION=sqlite DB_DATABASE=.../m10_cartola_salud_e2e.sqlite php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
node scripts/e2e-m13-cartola-export-salud.mjs
# M13 export CON-09 (S-02 · salud + aportes en revisión)
cd backend && php scripts/prepare_e2e_m13_cartola_export_con09.php
cp backend/database/m13_cartola_export_con09_e2e.sqlite backend/database/database.sqlite
cd backend && php artisan optimize:clear && php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
NODE_PATH=docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m13-cartola-export-con09.mjs
# M14 configuración
cd backend && php scripts/prepare_e2e_m14_configuracion.php
cp backend/database/m14_configuracion_e2e.sqlite backend/database/database.sqlite
cd backend && php artisan optimize:clear && php artisan serve --port=8001
cd frontend && VITE_DEV_API_TARGET=http://127.0.0.1:8001 npm run dev -- --port=5173
NODE_PATH=docs/evidencias-ea2/node_modules E2E_API_BASE=http://127.0.0.1:8001 node scripts/e2e-m14-configuracion.mjs
```

### Cierre M13 CON-09 (verificación)

- Siembra: `E2eHistorialCon09ApplicationSeeder::sembrarM13ExportCartolaCon09()` — CON-09 publicado + reverso S-02, reembolso salud propio.
- PHPUnit: hojas **Salud** y **Aportes**, último publicado 35.000 CLP, etiqueta **En revisión**, sin monto propio ni filas de terceros (40.000).
- Playwright: login API contra `E2E_API_BASE`, descarga XLSX, `verify_e2e_m13_export_con09_xlsx.php`.

### M14 · flujo implementado (pendiente M05/M06)

- API `/api/directorio/configuracion/reglas/*`: catálogo, borrador, simulación, publicación con evidencia, agenda (listar/cancelar hito futuro), idempotencia en publicar, auditoría M12 en transacción.
- Permisos M11: `configuracion.regla.consultar|editar|simular|publicar|evidencia_consultar`.
- Demo **Grado 15** (`401.004` CLP) + Navidad **12,5000 %** → 50.125,50 exacto / 50.126 redondeado; `BASE_NO_VIGENTE` si falta base publicada; PV-04/PV-05 sin valores productivos en plantillas.
- Pendiente: cerrar operaciones agenda (cierres programados), conectar resolución de reglas a M05/M06, consumidor portal socio.

## Matriz de cierre M04 / M09 / M10 (etapa 4 · productores)

| Módulo | Estado | Notas |
|--------|--------|-------|
| M04 cupo salud | `39183a1` | Proyección cupo + `CUPO_CONSUMIDO` M12 (`3873eeb`) |
| M09 finanzas / pago | `39183a1` | Egreso acreditado, recepción en `pagos`, bitácora M12 |
| M10 cartola salud | `773ed25` | API resumen/movimientos/detalle/recepción/colilla; `GET /cartola` compatible |
| M10 cartola aportes | `cd30e6c` | `GET /socio/cartola/aportes`, proyección M07, UI socio, 409 `revision_cartola` |
| M13 reportes socio | `a6dbc1b` | `POST/GET /socio/reportes`, XLSX salud+aportes, `revision_cartola`, M12 |

## Pendiente siguiente (independiente del bloque anterior)

- **M14 agenda:** `POST .../cierres`, transiciones vigente/programada en job o comando, evidencia consultar.
- **M14 → M05/M06:** resolver versión al confirmar solicitud/lote (trazabilidad p. 8 spec).
- **PV-04 / PV-05:** bases y redondeo productivos (marcados pendientes en UI y plantillas).
- **PV-06:** confirmación productiva de recepción conforme (solo lectura / PENDIENTE en esta entrega).
- Sección **ayudas/bonos** (M05/M06) en cartola.
- Cartola directiva `GET /directorio/socios/{id}/cartola` (exportación cartola propia: local/testing hasta aprobación municipal).
- Activación productiva piloto M07 (`APORTES_PILOTO_PERMISOS_M11`) — aprobación municipal.