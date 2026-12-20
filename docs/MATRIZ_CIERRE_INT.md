# Matriz de cierre · integración INT-01 … INT-12

Ámbito: rama `feature/roles-permisos`, datos **sintéticos** (`local`/`testing`). Entrega municipal piloto: [`ENTREGA_MUNICIPAL_PERALILLO.md`](ENTREGA_MUNICIPAL_PERALILLO.md). Corte módulos: [`ESTADO_CIERRE_MODULOS.md`](ESTADO_CIERRE_MODULOS.md) **15/15 demo**.  
Decisiones municipales: [`APROBACIONES_MUNICIPALES_PENDIENTES.md`](APROBACIONES_MUNICIPALES_PENDIENTES.md). **PV-10 productivo** sigue **Pen** (municipal).

Leyenda: **V** verificado · **P** parcial · **Pen** pendiente · **B** bloqueado (aprobación municipal).

| ID | Tramo integración | Estado | Commit / evidencia | Resultado o falta |
|----|-------------------|--------|--------------------|-------------------|
| INT-01 | M01 sesión + M11 capacidades (navegación y 403) | V | `29f0611`, `M01M11SesionCapacidadesTest`, `E2E_M11_POLITICA_OK` | Capacidades y rechazos en demo; matriz productiva **B** (PV-01) |
| INT-02 | M02 incorporación → alta socio + cargas | V | `5608a61`, `IncorporacionFlujoTest`, **`E2E_M02_INCORPORACION_OK`** | Solo aprobada crea socio; rechazo sin alta; UI directorio |
| INT-03 | M04 reembolso salud → cupo/cartola + RN-07 reserva | V | `c002441`, `M04SaludCupoReservaTest`, `ReembolsoFlujoTest`, `E2E_M04_RESERVA_CUPO_OK` | Carencia, cupo y reserva; **PV-10 productivo Pen** |
| INT-04 | M04 PV-10 subsanación post-observación (sintético) | V | **nuevo**, `M04SubsanacionReembolsoTest`, **`E2E_M04_INT04_SUBSANACION_OK`** | Observar libera; reenvío mismo folio; idempotencia; RN-07; pago único |
| INT-05 | M09 reverso reembolso + saldos M04 | V | `2d628c0`, `M09RectificacionReembolsoSaludTest`, `E2E_M09_RECTIFICACION_REEMBOLSO_OK` | Un contramovimiento; idempotencia; 403 socio |
| INT-06 | M09 P06 rectificación UI Finanzas | V | `8454b6e`, `M09FinanzasMovimientoP06Test`, `E2E_M09_P06_RECTIFICACION_OK` | Formulario; permisos; cartola REVERTIDO |
| INT-07 | M05→M09 beneficio → M10 cartola | V | `dd2b3b2`, `M09BeneficioCartolaAcreditacionTest`, `E2E_M09_M10_BENEFICIO_PAGO_OK` | Idempotencia orden; sin duplicar pago |
| INT-08 | M07 abono/conciliación/reverso CON-09 + M12 | V | `ead3a5d`, `AportesReversoTest`, `E2E_M07_M12_AUDITORIA_ABONO_OK` | Reverso único; piloto M11 **B** en producción |
| INT-09 | M06 bonos → M09 acreditación parcial | V | `d0b9db3`, `M06BonosDespachoAcreditacionTest`, `E2E_M06_FINANZAS_CARTOLA_OK` | Homologación Excel **P** (LOT productivo) |
| INT-10 | M10/M13 export cartola CON-09 + RF-18 ayudas/bono | V | `4d5525a`, `M13CartolaAyudasExportTest`, `VERIFY_DEMO_MUNICIPAL_REPORTES_OK` **`bono_filtro_ok=1`** | UI/XLSX alineados; filtro `bono_orden_id` por bono acreditado |
| INT-11 | M12 consulta bitácora multi-módulo | V | `dadd8f4`, `M12ConsultaBitacoraApiTest`, `E2E_M12_AUDITORIA_OK` | Lectura directorio; sanitización |
| INT-12 | M15 avisos + escalación antigüedad + correo simulado | V | `81cf1d3`, `M15CorreoEntregaTest`, `M15AntiguedadBandejaTest`, `E2E_M15_ESCALACION_OK` | Demo: bordes antigüedad, deduplicación, respuesta **incierta**; transporte productivo **B** |

## Controles prioritarios (permisos · duplicidad · saldos)

| Control | Evidencia | Estado |
|---------|-----------|--------|
| Permisos (socio vs directorio / finanzas) | `M04SubsanacionReembolsoTest`, `M09RectificacionReembolsoSaludTest`, E2E P06 403 | V |
| Duplicidad de pagos / un reverso | `M04SubsanacionReembolsoTest`, `M09BeneficioFinanzasFlujoTest`, `AportesReversoTest` | V |
| Consistencia saldos cupo/cartola | `M04SubsanacionReembolsoTest`, `M09RectificacionReembolsoSaludTest`, `M04SaludCupoReservaTest` | V |

**Resumen cierre demo:** **12 V**, **0 P**, **0 Pen** en flujos sintéticos. El recuento anterior (**10 V + 1 P**) no cerraba los 12 casos: faltaban **INT-04** (PV-10 subsanación) e **INT-12** en estado demo **V**.  
**Bloqueos productivos (apartados de demo):** PV-01, PV-09, piloto M07 productivo, correo/scheduler M15 institucional, **PV-10 subsanación municipal**.

## Módulos cerrables para demo (sintético)

M01/M11 (piloto), M02, M04 (incl. PV-10 sintético), M05 flujos 1–2, M06 flujos 1–2, M07 piloto, M08 sintético, M09 incl. P06, M10, M12 lectura, M13 CON-09, M14 flujo 1, M15 flujos 1–2 (correo simulado).

## Siguiente bloque concreto

1. **PV-10 productivo** — formalizar subsanación municipal (política y evidencias fuera de `local`/`testing`).  
2. **M15 productivo** — correo institucional + scheduler.  
3. **M06** — importación Excel productiva (homologación municipal).