# M11 · Plan de avance (rama `feature/roles-permisos`)

Base: `efa444582e3a31ea9d66f413a8eb2a3b267f2d9d`. Datos sintéticos en local/testing. Aprobaciones municipales: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md).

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

### Última salida PHPUnit

```
Tests:    208 passed (1229 assertions)
Duration: ~16s
```

### Playwright (entregas 2026-12-01)

| Escenario | Salida clave |
|-----------|----------------|
| Piloto M07 (`prepare_e2e_m07_piloto_m11.php`, `APORTES_PILOTO_PERMISOS_M11=true`) | `E2E_M07_PILOTO_PERMISOS_OK`, `E2E_M07_REVOKE_DESCARGA_OK` |
| M07 abono + auditoría M12 (`prepare_e2e_m07_m12_auditoria_abono.php`) | `E2E_M07_M12_AUDITORIA_ABONO_OK` |
| Legado descarga (sin piloto, `aportes_e2e_historial_descarga.sqlite`) | `E2E_APORTES_HISTORIAL_DESCARGA_OK` |
| Auditoría M12 (`prepare_e2e_m12_auditoria.php`) | `E2E_M12_AUDITORIA_OK` |

### Comandos de verificación

```bash
cd backend && php artisan test
cd frontend && npm run build
# Piloto M07
cd backend && php scripts/prepare_e2e_m07_piloto_m11.php
DB_DATABASE=.../m07_piloto_m11_e2e.sqlite APORTES_PILOTO_PERMISOS_M11=true php artisan serve --port=8001
cd frontend && node scripts/e2e-m07-piloto-permisos.mjs
# Legado (regresión aparte)
cd backend && php scripts/prepare_e2e_historial_descarga.php
cd frontend && node scripts/e2e-aportes-historial-descarga.mjs
# M12 auditoría
cd backend && php scripts/prepare_e2e_m12_auditoria.php
cd frontend && node scripts/e2e-m12-auditoria.mjs
# M07 → M12 (abono/reverso en auditoría)
cd backend && php scripts/prepare_e2e_m07_m12_auditoria_abono.php
DB_DATABASE=.../m07_m12_auditoria_abono.sqlite APORTES_PILOTO_PERMISOS_M11=true php artisan serve --port=8001
cd frontend && M11_E2E_SKIP_PREPARE=1 node scripts/e2e-m07-m12-auditoria-abono.mjs
```

## Matriz de cierre M04 / M09 / M10 (etapa 4 · productores)

| Módulo | Estado | Notas |
|--------|--------|-------|
| M04 cupo salud | `3873eeb` | `CUPO_CONSUMIDO` al registrar pago de reembolso |
| M09 finanzas / pago | `3873eeb` | `PAGO_ACREDITADO` secuencia 1, misma `operacion_id` que M04 |
| M10 cartola | pendiente | consulta propia; eventos de exportación/descarga según M12 p.5 |

## Pendiente siguiente (independiente del bloque anterior)

- Activación productiva del piloto M07 (`APORTES_PILOTO_PERMISOS_M11`) sujeta a aprobación municipal.
- Consulta identidad enmascarada / ampliaciones M12 según especificación PDF (fuera de esta entrega de solo lectura).