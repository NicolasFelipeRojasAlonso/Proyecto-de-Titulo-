# Flujo — Incorporación al Comité (M02)

Postulante (usuario sin socio) envía solicitud; Directorio aprueba o rechaza. Solo la aprobación crea el registro de socio y las cargas familiares.

```mermaid
flowchart TD
  INI([Postulante: formulario incorporación])
  INI --> YA{¿Ya es socio?}
  YA -->|Sí| E0[/Fin: no puede postular/]
  YA -->|No| RUN{¿RUN válido y datos completos?}
  RUN -->|No| E1[/Fin: error validación/]
  RUN -->|Sí| D4{¿Acepta descuento 4% planilla?}
  D4 -->|No| E2[/Fin: requisito obligatorio/]
  D4 -->|Sí| DUP{¿Solicitud pendiente o ya aprobada?}
  DUP -->|Sí, pendiente| E3[/Fin: 409 — una solicitud activa/]
  DUP -->|No| CREAR[Crear solicitud + cargas declaradas]
  CREAR --> PEN[(Estado: Pendiente)]

  PEN --> DIR[Directorio: Incorporaciones]
  DIR --> DEC{Decisión directorio}
  DEC -->|Rechazar| REJ[(Rechazada)]
  REJ --> FR([Fin: sin alta de socio])
  DEC -->|Aprobar| APR[(Aprobada)]
  APR --> ALTA[Crear usuario socio, vigencia y cargas]
  ALTA --> FOK([Fin: acceso portal Socio])
```

**Referencias código:** `CrearSolicitudIncorporacionService`, `AprobarIncorporacionService`, `RechazarIncorporacionService`.