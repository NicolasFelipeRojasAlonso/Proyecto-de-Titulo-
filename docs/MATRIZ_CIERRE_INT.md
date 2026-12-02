# Matriz de cierre · integración INT-01 … INT-12

Ámbito: rama `feature/roles-permisos`, datos **sintéticos** (`local`/`testing`). HEAD referencia: **`8454b6e`** (M09 P06 UI).  
Decisiones municipales: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md). **PV-10** (reenvío M04) sin cambio.

Leyenda: **V** verificado · **P** parcial · **Pen** pendiente · **B** bloqueado (aprobación municipal).

| ID | Tramo integración | Estado | Commit / evidencia | Resultado o falta |
|----|-------------------|--------|--------------------|-------------------|
| INT-01 | M01 sesión + M11 capacidades (navegación y 403) | V | `29f0611`, `M01M11SesionCapacidadesTest`, `E2E_M11_POLITICA_OK` | Capacidades y rechazos en demo; matriz productiva **B** (PV-01) |
| INT-02 | M02 incorporación → alta socio + cargas | V | `IncorporacionFlujoTest`, **`E2E_M02_INCORPORACION_OK folio=000001 socio=3 cargas=2`** | Solo aprobada crea socio; rechazo sin alta; UI directorio |
| INT-03 | M04 reembolso salud → cupo/cartola | V | `773ed25`, `ReembolsoFlujoTest`, `E2E_M10_CARTOLA_SALUD_OK` | Carencia y cupo; **PV-10** reenvío productivo **Pen** |
| INT-04 | M04 RN-07 reserva real pre-pago | V | `c002441`, `M04SaludCupoReservaTest`, `E2E_M04_RESERVA_CUPO_OK` | Reserva 0 tras pago; demo OK |
| INT-05 | M09 reverso reembolso + saldos M04 | V | `2d628c0`, `M09RectificacionReembolsoSaludTest`, `E2E_M09_RECTIFICACION_REEMBOLSO_OK` | Un contramovimiento; idempotencia; 403 socio |
| INT-06 | M09 P06 rectificación UI Finanzas | V | **`8454b6e`**, `M09FinanzasMovimientoP06Test`, **`E2E_M09_P06_RECTIFICACION_OK consumo=120000 disponible=30000 contramovimiento=2`** | Formulario; permisos; cartola REVERTIDO |
| INT-07 | M05→M09 beneficio → M10 cartola | V | `dd2b3b2`, `M09BeneficioCartolaAcreditacionTest`, `E2E_M09_M10_BENEFICIO_PAGO_OK` | Idempotencia orden; sin duplicar pago |
| INT-08 | M07 abono/conciliación/reverso CON-09 + M12 | V | `ead3a5d`, `AportesReversoTest`, `E2E_M07_M12_AUDITORIA_ABONO_OK` | Reverso único; piloto M11 **B** en producción |
| INT-09 | M06 bonos → M09 acreditación parcial | V | `d0b9db3`, `M06BonosDespachoAcreditacionTest`, `E2E_M06_FINANZAS_CARTOLA_OK` | Homologación Excel **P** (LOT productivo) |
| INT-10 | M10/M13 export cartola CON-09 | V | `4d5525a`, `M13CartolaExportCon09Test`, `E2E_M13_CARTOLA_EXPORT_CON09_OK` | Consumo neto vs historial en XLSX |
| INT-11 | M12 consulta bitácora multi-módulo | V | `dadd8f4`, `M12ConsultaBitacoraApiTest`, `E2E_M12_AUDITORIA_OK` | Lectura directorio; sanitización |
| INT-12 | M15 avisos + escalación antigüedad | P | `81cf1d3`, `M15EscalacionAntiguedadTest`, `E2E_M15_ESCALACION_OK` | **P**: correo/scheduler productivo **B** |

## Controles prioritarios (permisos · duplicidad · saldos)

| Control | Evidencia | Estado |
|---------|-----------|--------|
| Permisos (socio vs directorio / finanzas) | `M09RectificacionReembolsoSaludTest`, `M09FinanzasMovimientoP06Test`, `seguridad rutas socios directorio`, E2E P06 403 | V |
| Duplicidad de pagos / un reverso | `M09BeneficioFinanzasFlujoTest`, `M09RectificacionReembolsoSaludTest`, `AportesReversoTest` | V |
| Consistencia saldos cupo/cartola | `M09RectificacionReembolsoSaludTest`, `E2E_M09_P06_RECTIFICACION_OK`, `M04SaludCupoReservaTest` | V |

**Resumen cierre demo:** **10 V**, **1 P** (INT-12), **0 Pen** en flujos sintéticos; **bloqueos** = PV-01, PV-09, piloto M07 productivo, correo M15, **PV-10**.

## Módulos cerrables para demo (sintético)

M01/M11 (piloto), M02, M04 (sin PV-10 productivo), M05 flujos 1–2, M06 flujos 1–2, M07 piloto, M08 sintético, M09 incl. P06, M10, M12 lectura, M13 CON-09, M14 flujo 1, M15 flujos 1–2 parciales.

## Siguiente bloque concreto

1. **PV-10** — reenvío socio post-observación (decisión productiva aparte).  
2. **INT-12** — cerrar entrega productiva M15 (correo institucional + scheduler).  
3. **M06** — importación Excel productiva (homologación municipal).