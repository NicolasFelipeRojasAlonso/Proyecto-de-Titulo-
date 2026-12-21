# Arquitectura — Portal Comité de Bienestar Peralillo (EA3)

**Versión:** implementación Laravel 12 + Vue 3 · piloto municipal SQLite.  
**Alcance:** vista lógica para defensa EA3; el despliegue productivo municipal queda fuera de este piloto.

---

## 1. Contexto

| Actor | Interacción |
|-------|-------------|
| **Socio** | SPA: reembolsos, cartola, beneficios, incorporación. |
| **Directorio / Finanzas** | SPA: bandeja, pagos, reportes, finanzas, seguridad (M11). |
| **API REST** | Reglas de negocio, permisos, persistencia, archivos. |
| **SQLite (demo)** | Base aislada `demo_municipal_peralillo.sqlite` para defensa. |

---

## 2. Diagrama de componentes (piloto local)

```mermaid
flowchart TB
  subgraph cliente["Navegador"]
    SPA["Vue 3 SPA\n(Vite dev o build estático)"]
  end

  subgraph servidor["Equipo demo / paquete municipal"]
    Vite["Vite proxy\n/api → backend"]
    API["Laravel 12 API\nSanctum + middleware rol"]
    FS["storage/app\n(documentos, reportes XLSX)"]
    DB[("SQLite\ndemo_municipal_peralillo")]
  end

  SPA -->|"HTTPS local\n/login, /socio/*, /directorio/*"| Vite
  Vite -->|"/api/* JSON"| API
  API --> DB
  API --> FS
```

---

## 3. Diagrama de despliegue (entrega `.tar.gz` municipal)

```mermaid
flowchart LR
  PKG["peralillo-bienestar-entrega-*.tar.gz\nMANIFIESTO_ENTREGA.txt"]
  INST["Carpeta instalada\nbackend + frontend/dist"]
  SCR["verificar-entrega-municipal.sh"]
  PREP["prepare_demo_municipal_sqlite.php"]
  SRV["serve_e2e_sqlite.php :puerto"]
  VER["verify_demo_municipal_reportes.php"]

  PKG --> INST
  INST --> SCR
  SCR --> PREP --> SRV --> VER
```

La identidad de la versión entregada es el campo **`git_ref`** del manifiesto (no solo el nombre del archivo).

---

## 4. Seguridad y permisos (M11)

```mermaid
sequenceDiagram
  participant U as Usuario
  participant SPA as Vue SPA
  participant API as Laravel API
  participant M11 as Política M11

  U->>SPA: Ingresar (login)
  SPA->>API: POST /api/auth/login
  API-->>SPA: token Sanctum
  SPA->>API: GET /api/auth/me
  API->>M11: capacidades + ocupación
  API-->>SPA: rol + capacidades_m11
  SPA->>API: POST /api/directorio/... (acción)
  API->>M11: autorizar permiso
  API-->>SPA: 200 / 403
```

- **Autenticación:** token Bearer (`personal_access_tokens`).
- **Autorización:** roles (`socio` / `directorio`) + matriz de permisos versionada (M11).
- **Tesorería (demo):** consulta cartola/reportes; exportación restringida (verificado en QA INT-10).

---

## 5. Módulos funcionales (trazabilidad EA)

| Módulo | Backend (dominio) | Frontend (vistas) |
|--------|-------------------|-------------------|
| M01 | Auth, sesión, recuperación | `/login`, recuperación |
| M02 | Incorporaciones, socios, vigencias | `/socio/incorporacion`, `/directorio/socios` |
| M04 | Reembolsos salud, cupo | `/socio/reembolsos`, `/directorio/solicitudes` |
| M05–M06 | Beneficios, bonos masivos | `/socio/beneficios`, `/directorio/beneficios`, Finanzas |
| M08–M10 | Aportes, cartola | `/socio/cartola`, `/directorio/reportes` |
| M09 | Finanzas, órdenes de pago | `/directorio/finanzas` |
| M12 | Auditoría | `/directorio/auditoria` |
| M13 | Reportes Excel | `/directorio/reportes` |
| M14 | Configuración | `/directorio/configuracion` |
| M15 | Notificaciones, escalación | vistas notificaciones |

---

## 6. Referencias

- Instalación demo: [`../../README.md`](../../README.md#demo-municipal-peralillo-ea3).
- API: [`API.md`](API.md).
- Modelo de datos: [`MODELO_DATOS.md`](MODELO_DATOS.md).
- QA piloto: [`../QA_FINAL_PILOTO_PERALILLO.md`](../QA_FINAL_PILOTO_PERALILLO.md).