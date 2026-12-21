# Índice entrega EA3 — Portal Bienestar Peralillo

**Rama publicación:** `main` · validar commit con `git rev-parse origin/main` tras el push de documentación.  
**Alcance:** piloto demo con datos ficticios · sin despliegue productivo.

---

## Entregables EA3 (documentación de usuario)

| Documento | Archivo | Notas |
|-----------|---------|--------|
| Manual de usuario (PDF, **11 páginas**) | [`Manual_Usuario_EA3_Peralillo.pdf`](Manual_Usuario_EA3_Peralillo.pdf) | Fuente: [`manual-usuario-ea3.html`](manual-usuario-ea3.html) |
| Informe ejecutivo (PDF, **2 páginas**) | [`Informe_Ejecutivo_EA3_Peralillo.pdf`](Informe_Ejecutivo_EA3_Peralillo.pdf) | Fuente: [`informe-ejecutivo-ea3.html`](informe-ejecutivo-ea3.html) |
| Validación usuario final | [`ACTA_VALIDACION_USUARIO_PENDIENTE.md`](ACTA_VALIDACION_USUARIO_PENDIENTE.md) | **PENDIENTE** — sin sesión firmada |
| Capturas manual | [`capturas/`](capturas/) | PNG 1440×900 (01–12) |

---

## Documentación técnica EA3

| Documento | Archivo |
|-----------|---------|
| Arquitectura (diagramas Mermaid) | [`ARQUITECTURA.md`](ARQUITECTURA.md) |
| Modelo de datos (ERD + catálogo tablas) | [`MODELO_DATOS.md`](MODELO_DATOS.md) |
| API REST (rutas reales) | [`API.md`](API.md) |
| Instalación / verificación demo municipal | [`../../README.md#demo-municipal-peralillo-ea3`](../../README.md#demo-municipal-peralillo-ea3) |

**Regenerar API.md** (opcional, tras cambiar rutas):

```bash
cd backend && php artisan route:list --path=api --json > /tmp/api-routes.json
# Ver script de generación en historial del repo o volver a exportar desde route:list manualmente.
```

**Regenerar PDFs** (local; requiere Playwright en `docs/ea3`, no versionar `node_modules`):

```bash
cd docs/ea3 && npm install && npx playwright install chromium
node generar-pdfs-ea3.mjs
pdfinfo Informe_Ejecutivo_EA3_Peralillo.pdf | rg Pages   # debe ser 2
pdfinfo Manual_Usuario_EA3_Peralillo.pdf | rg Pages     # debe ser 11
```

---

## Evidencias y QA (estado real)

| Documento | Enlace | Estado |
|-----------|--------|--------|
| QA final piloto | [`../QA_FINAL_PILOTO_PERALILLO.md`](../QA_FINAL_PILOTO_PERALILLO.md) | **481** tests PHPUnit; **INT 12/12 API (A)** |
| E2E Playwright orquestado | ídem + [`../MATRIZ_CIERRE_INT.md`](../MATRIZ_CIERRE_INT.md) | **Parcial (P):** INT-07 e **INT-10 A**; resto timeout/batch UI (integración cubierta por API) |
| Guion defensa | [`../GUION_DEFENSA_EA3_14m30.md`](../GUION_DEFENSA_EA3_14m30.md) | Demo municipal |
| Entrega municipal | [`../ENTREGA_MUNICIPAL_PERALILLO.md`](../ENTREGA_MUNICIPAL_PERALILLO.md) | EA1/EA2/EA3, limitaciones [T] |
| Evidencias EA3 antiguas | [`../evidencias-ea3/VALIDACION.md`](../evidencias-ea3/VALIDACION.md) | Desactualizado — usar QA final |

---

## Cruce documentación ↔ código

| Artefacto | Estado |
|-----------|--------|
| README demo municipal | **Completo** (sección dedicada) |
| Diagrama de arquitectura | **Completo** (`ARQUITECTURA.md`) |
| Modelo de datos | **Completo** (`MODELO_DATOS.md` + migraciones) |
| API | **Completo** (`API.md` desde `route:list`) |
| OpenAPI/Swagger machine-readable | **No** — listado Markdown mantenido a mano/autogenerado |

---

## Pendientes explícitos

1. **Acta validación usuario final** — [`ACTA_VALIDACION_USUARIO_PENDIENTE.md`](ACTA_VALIDACION_USUARIO_PENDIENTE.md).
2. **E2E UI batch** — completar orquestación Playwright INT (estado **P** documentado en QA).
3. **Aprobaciones municipales [T]** — [`../APROBACIONES_MUNICIPALES_PENDIENTES.md`](../APROBACIONES_MUNICIPALES_PENDIENTES.md).
4. **OpenAPI** exportable (opcional mejora posterior).

---

*Índice EA3 — TIP-INF-401 · Municipalidad de Peralillo.*