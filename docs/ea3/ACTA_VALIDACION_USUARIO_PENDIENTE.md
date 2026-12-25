# Acta de validación con usuario final — **PENDIENTE**

> **Estado:** No se registró en el repositorio una sesión de validación firmada con funcionarios del Comité de Bienestar de Peralillo. La evidencia disponible corresponde a **pruebas técnicas** (PHPUnit, `verificar-entrega-municipal.sh`, QA piloto) y capturas **sintéticas** (`docs/ea3/manual-usuario/capturas/`, `docs/evidencias-ea2/`).  
> Complete esta plantilla tras la sesión presencial o remota y guárdela como `ACTA_VALIDACION_USUARIO_COMPLETADA.md` + PDF opcional.

---

## 1. Identificación

| Campo | Completar |
|-------|-----------|
| Fecha y lugar | |
| Proyecto | Portal Comité de Bienestar — Municipalidad de Peralillo |
| Versión probada | `git_ref` del `MANIFIESTO_ENTREGA.txt` del paquete: _________________ |
| Facilitador técnico | |
| Representante Comité (usuario final) | Nombre / cargo: |
| Secretario acta | |

## 2. Objetivo de la sesión

Validar que los flujos prioritarios del **piloto demo** son comprensibles y utilizables por personal del Comité y socios de prueba, con datos ficticios.

## 3. Tareas observadas (marcar realizado / observaciones)

| # | Rol | Flujo | Botones / pantallas clave | OK | Observaciones |
|---|-----|-------|---------------------------|----|---------------|
| 1 | Socio | Login | **Ingresar** en `/login` | ☐ | |
| 2 | Socio | Nueva solicitud reembolso salud | Enviar solicitud en `/socio/reembolsos` | ☐ | |
| 3 | Socio | Mis solicitudes | Lista en `/socio/solicitudes` | ☐ | |
| 4 | Socio | Cartola | `/socio/cartola` | ☐ | |
| 5 | Directorio | Bandeja y revisión | `/directorio/solicitudes` | ☐ | |
| 6 | Directorio | Aprobar | **Aprobar solicitud** | ☐ | |
| 7 | Directorio | Registrar pago reembolso | **Registrar pago** (en revisión solicitud) | ☐ | |
| 8 | Directorio | Reportes Excel | **Consultar**, **Generar Excel** en `/directorio/reportes` | ☐ | |
| 9 | Tesorería | Consulta Finanzas | `/directorio/finanzas` (sin exportar reportes) | ☐ | |
| 10 | Finanzas / Tesorería | Bonos (si aplica) | **Registrar pago**, **Registrar pagos del lote** | ☐ | Solo piloto avanzado |

## 4. Criterios de aceptación (piloto)

- [ ] Usuario comprende estados: pendiente, observada, aprobada, pagada.
- [ ] Cartola refleja movimientos coherentes con lo registrado en la demo.
- [ ] Roles Tesorería vs Administración distinguen consulta vs exportación (según matriz M11 demo).
- [ ] Limitaciones municipales [T] explicadas (informes catálogo, correo productivo, HTTPS).

## 5. Incidentes y acuerdos

| ID | Descripción | Severidad | Acción | Responsable | Fecha |
|----|-------------|-----------|--------|-------------|-------|
| | | | | | |

## 6. Firmas

| Rol | Nombre | Firma | Fecha |
|-----|--------|-------|-------|
| Usuario final Comité | | | |
| Equipo proyecto | | | |

---

*Plantilla EA3 — TIP-INF-401. Archivo editable hasta sesión real.*