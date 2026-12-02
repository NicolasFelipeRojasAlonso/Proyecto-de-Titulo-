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
| M04/M09 fuente salud (cartola) | `39183a1` | 212 passed | — | egreso `REEMBOLSO_SALUD`, proyecciones cupo/pago |
| M10 cartola salud (socio) | *(commit 2)* | 212 passed | OK | `E2E_M10_CARTOLA_SALUD_OK`, `M10CartolaSaludTest` |

### Última salida PHPUnit

```
Tests:    212 passed (1266 assertions)
Duration: ~10s
```

### Playwright (entregas 2026-12-02)

| Escenario | Salida clave |
|-----------|----------------|
| Cartola salud M10 (`prepare_e2e_m10_cartola_salud.php`) | `E2E_M10_CARTOLA_SALUD_OK` |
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
```

## Matriz de cierre M04 / M09 / M10 (etapa 4 · productores)

| Módulo | Estado | Notas |
|--------|--------|-------|
| M04 cupo salud | `39183a1` | Proyección cupo + `CUPO_CONSUMIDO` M12 (`3873eeb`) |
| M09 finanzas / pago | `39183a1` | Egreso acreditado, recepción en `pagos`, bitácora M12 |
| M10 cartola salud | *(entrega 2)* | API resumen/movimientos/detalle/recepción/colilla; `GET /cartola` compatible |

## Pendiente siguiente (independiente del bloque anterior)

- **PV-06:** confirmación productiva de recepción conforme (solo lectura / PENDIENTE en esta entrega).
- Sección **aportes** en cartola (contrato M07) y **ayudas/bonos** (M05/M06).
- Cartola directiva `GET /directorio/socios/{id}/cartola` y exportación M13.
- Activación productiva piloto M07 (`APORTES_PILOTO_PERMISOS_M11`) — aprobación municipal.