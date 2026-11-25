# Evidencias visuales EA2 — Comité de Bienestar Peralillo

Capturas generadas desde la aplicación **Vue 3** en `http://localhost:5173` con API **Laravel** en `http://127.0.0.1:8001` (viewport **1440×900**).

Datos de prueba: `php artisan migrate:fresh --seed` (seeder `DemoBienestarSeeder`).

## Índice

| Nº | Archivo | Evidencia | RF |
|---|---|---|---|
| 01 | `01_login.png` | Login real | RF-01 |
| 02 | `02_carencia_6_meses.png` | Bloqueo por carencia | RF-05 |
| 03 | `03_plazo_30_dias.png` | Bloqueo por plazo | RF-08 |
| 04 | `04_solicitud_folio_real.png` | Solicitud persistida con folio | RF-06 |
| 05 | `05_mis_solicitudes.png` | Solicitud visible para socio | RF-06 |
| 06 | `06_bandeja_directorio.png` | Solicitud en bandeja | RF-09 |
| 07 | `07_solicitud_observada.png` | Observación registrada | RF-09 |
| 08 | `08_pago_pendiente.png` | Aprobación / pago pendiente | RF-10 |
| 09 | `09_pago_registrado.png` | Pago registrado | RF-10 |
| 10 | `10_cartola_actualizada.png` | Movimiento y saldo actualizado | RF-18 |

## Continuidad del recorrido (generación 2026-11-21)

| Solicitud | Folio | Monto | Notas |
|---|---|---:|---|
| Observada (medicamentos) | **000001** | $25.000 | Devuelta con observación de demostración |
| Pagada (consulta médica) | **000002** | $25.000 | Pago transferencia **TRF-EA2-001** |

**Saldo cartola tras el pago:** **$125.000** disponibles (tope $150.000 − $25.000).

## Regenerar capturas

Requisitos: backend en **8001**, frontend `npm run dev`, datos frescos solo **antes** del recorrido:

```bash
cd backend && php artisan migrate:fresh --seed && php artisan serve --host=127.0.0.1 --port=8001
cd frontend && npm run dev
cd docs/evidencias-ea2 && node capturar-ea2.mjs
```