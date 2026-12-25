# Flujo — Reembolso de salud (M04)

Socio envía solicitud; Directorio revisa; Finanzas registra el pago. Estados: `Pendiente` → `Observada` / `Rechazada` / `PagoPendiente` → `Pagada`.

```mermaid
flowchart TD
  INI([Socio: Nueva solicitud])
  INI --> C6{¿Antigüedad ≥ 6 meses?}
  C6 -->|No| E1[/Fin: rechazo carencia/]
  C6 -->|Sí| P30{¿Prestación dentro de 30 días?}
  P30 -->|No| E2[/Fin: rechazo plazo/]
  P30 -->|Sí| CUPO{¿Cupo anual disponible?}
  CUPO -->|No| E3[/Fin: sin cupo/]
  CUPO -->|Sí| DOC{¿Documentos obligatorios según tipo y previsión?}
  DOC -->|No| E4[/Fin: faltan respaldos/]
  DOC -->|Sí| CREAR[Crear solicitud + reserva cupo]
  CREAR --> PEN[(Estado: Pendiente)]

  PEN --> DIR[Directorio: bandeja de solicitudes]
  DIR --> DEC{Decisión directorio}
  DEC -->|Rechazar| REJ[(Rechazada — libera reserva)]
  REJ --> FR1([Fin])
  DEC -->|Observar| OBS[(Observada — libera reserva)]
  OBS --> SUB{Socio subsana y reenvía}
  SUB -->|Docs/cupo OK| PEN
  SUB -->|No| FOBS([Expediente permanece observado])
  DEC -->|Aprobar| PP[(Pago pendiente)]
  PP --> FINZ[Finanzas: registrar pago + comprobante]
  FINZ --> PAG[(Pagada — movimiento en cartola)]
  PAG --> FOK([Fin: socio ve cartola actualizada])
```

**Referencias código:** `CrearSolicitudReembolsoService`, `SolicitudWorkflowService`, `ReenviarSolicitudReembolsoSaludService`.