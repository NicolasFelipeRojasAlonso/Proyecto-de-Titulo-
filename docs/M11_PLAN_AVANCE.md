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
| M01 ↔ M11 Sesión | *(commit 1)* | 197 passed | OK | `refrescarCapacidadesSesion`, nav por M11, test suspensión + cartola |
| M11 → M12 Bitácora | *(commit 2)* | 197 passed | — | `m12_bitacora_eventos`, unicidad operación, rollback |
| M11 → M07 Piloto | *(commit 3)* | 197 passed | OK | `APORTES_PILOTO_PERMISOS_M11`, regresión `E2E_APORTES_HISTORIAL_DESCARGA_OK` |

### Última salida PHPUnit

```
Tests:    197 passed (1195 assertions)
Duration: ~10s
```

### Comandos de verificación

```bash
cd backend && php artisan test
cd frontend && npm run build
cd frontend && node scripts/e2e-aportes-historial-descarga.mjs  # tras prepare historial
```

## Pendiente siguiente (independiente del bloque anterior)

- Vista/consulta bitácora M12 para operadores autorizados (solo lectura).
- Endurecer piloto M07 en producción tras aprobación municipal (`APORTES_PILOTO_PERMISOS_M11`).