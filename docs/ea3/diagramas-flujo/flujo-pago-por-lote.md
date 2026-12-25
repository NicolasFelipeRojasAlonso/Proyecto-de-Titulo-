# Flujo — Pago por lote (nómina bonos M06 → Finanzas M09)

Tras la liquidación de bonos, Finanzas recibe entregas, visa órdenes y registra pagos en lote desde **Registrar pagos del lote**.

```mermaid
flowchart TD
  M06([Directorio M06: liquidación / nómina bono])
  M06 --> ENT[(Entregas M09: PENDIENTE_M09 por socio)]
  ENT --> FIN[Finanzas: entregas por recibir]
  FIN --> REC{Recibir entrega}
  REC -->|Idempotente / ya existe| ORD1[(Orden existente)]
  REC -->|OK| ORD2[(Orden: PENDIENTE_VISACION)]
  ORD1 --> VIS
  ORD2 --> VIS[Visar orden]
  VIS --> REV{¿Revisión coincide?}
  REV -->|No| EV[/Conflicto versión/]
  REV -->|Sí| LISTA[(Estado: LISTA_PAGO)]

  LISTA --> LOTE[Modal: Registrar pagos del lote]
  LOTE --> SEL{Por cada orden seleccionada}
  SEL --> CMP{¿Comprobante y referencia válidos?}
  CMP -->|No| FLL[/Línea fallida/]
  CMP -->|Sí| REG[Registrar transferencia]
  REG --> IDEM{¿Ya pagada / misma clave?}
  IDEM -->|Sí| REP[/Línea repetida — idempotente/]
  IDEM -->|No| OK[(PAGADO_ACREDITADO + cartola)]
  FLL --> MAS{¿Quedan líneas?}
  REP --> MAS
  OK --> MAS
  MAS -->|Sí| SEL
  MAS -->|No| RES[Resumen: registradas / repetidas / fallidas]
  RES --> RET{¿Reintentar fallidas?}
  RET -->|Sí| LOTE
  RET -->|No| FOK([Fin lote])
```

**Referencias código:** `M09OrdenPagoBeneficioService` (`recibirEntrega`, `visarOrden`, `registrarTransferencia`), UI `FinanzasRegistrarLoteModal.vue`.