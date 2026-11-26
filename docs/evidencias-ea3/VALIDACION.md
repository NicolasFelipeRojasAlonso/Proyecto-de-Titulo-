# EA3 — Validación técnica actual

Última medición en rama `feature/incorporaciones-socios` (auditoría pre-PR #1).

> Los resultados **EA2** (28 tests, núcleo reembolsos) están congelados en `EA2_EVIDENCIA_IMPLEMENTACION.md`. Este archivo solo cubre el estado **actual** con incorporaciones y socios.

## Pruebas backend

```bash
cd backend && php artisan test
```

| Métrica | Valor |
|---------|-------|
| Tests | **48** |
| Aprobados | **48** |
| Fallidos | **0** |
| Assertions | **117** |

Incluye `DemoSeederEntornoTest` (bloqueo de seeders fuera de local/testing).

## Cobertura (PCOV)

```bash
cd backend && php artisan test --coverage
```

Ámbito en `backend/phpunit.xml`: `app/Services/Reembolso/` y `app/Services/Incorporacion/`.

| Bloque | Detalle |
|--------|---------|
| **Total combinado** | **93,3%** (líneas, PHPUnit) |
| Incorporación | `ReglasIncorporacion` 100%, `AprobarIncorporacionService` 97,4%, `RechazarIncorporacionService` 94,7%, `CrearSolicitudIncorporacionService` 89,8% |
| Reembolso | Sin degradación respecto al cierre EA2 (ver desglose en informe de cobertura) |

## Build frontend

```bash
cd frontend && npm run build
```

Resultado esperado: `vue-tsc` + `vite build` sin errores.

## Seeders de demostración

`DemoBienestarSeeder` y `DatabaseSeeder` solo ejecutan datos demo en `local` y `testing`. En `production` / `staging`, `php artisan db:seed` no crea cuentas demo.