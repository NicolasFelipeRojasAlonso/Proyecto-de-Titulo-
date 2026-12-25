# Índice entrega EA3 / EVA — Portal Bienestar Peralillo

**Rama:** `main` · Documentación en `docs/ea3/` (se entrega aparte del `.tar.gz` de la aplicación).

---

## Estructura EVA (tres carpetas)

| Carpeta | Contenido |
|---------|-----------|
| [`diagramas-flujo/`](diagramas-flujo/README.md) | Flujos Mermaid: reembolso, incorporación, pago por lote |
| [`informe/`](informe/) | Informe ejecutivo **2 páginas** (problema y solución) |
| [`manual-usuario/`](manual-usuario/) | Manual PDF, HTML fuente y `capturas/` |

| Documento | PDF | Fuente |
|-----------|-----|--------|
| Manual de usuario | [`manual-usuario/Manual_Usuario_EA3_Peralillo.pdf`](manual-usuario/Manual_Usuario_EA3_Peralillo.pdf) | [`manual-usuario/manual-usuario-ea3.html`](manual-usuario/manual-usuario-ea3.html) |
| Informe ejecutivo | [`informe/Informe_Ejecutivo_EA3_Peralillo.pdf`](informe/Informe_Ejecutivo_EA3_Peralillo.pdf) | [`informe/informe-ejecutivo-ea3.html`](informe/informe-ejecutivo-ea3.html) |

**Validación técnica:** [`../evidencias-ea3/VALIDACION.md`](../evidencias-ea3/VALIDACION.md)  
**Acta usuario final:** [`ACTA_VALIDACION_USUARIO_PENDIENTE.md`](ACTA_VALIDACION_USUARIO_PENDIENTE.md) (**PENDIENTE**)

### Regenerar PDFs y capturas

```bash
cd docs/ea3
# Capturas 01–23 (demo :8010 / Vite :5174)
cd manual-usuario
E2E_WEB_BASE=http://127.0.0.1:5174 node capturar-manual-ea3.mjs
cd ..
node generar-pdfs-ea3.mjs
pdfinfo informe/Informe_Ejecutivo_EA3_Peralillo.pdf | rg Pages      # → 2
pdfinfo manual-usuario/Manual_Usuario_EA3_Peralillo.pdf | rg Pages  # → 27
```

Capturas **24–37** (lote y aportes; modifican datos demo):

```bash
php docs/ea3/manual-usuario/sembrar-datos-manual-ea3.php /tmp/copia/backend
cd docs/ea3/manual-usuario && node capturar-lote-aportes-ea3.mjs
```

---

## Documentación técnica

| Tema | Archivo |
|------|---------|
| Arquitectura | [`ARQUITECTURA.md`](ARQUITECTURA.md) |
| Modelo de datos | [`MODELO_DATOS.md`](MODELO_DATOS.md) |
| API REST | [`API.md`](API.md) |
| Demo municipal | [`../../README.md#demo-municipal-peralillo-ea3`](../../README.md#demo-municipal-peralillo-ea3) |
| QA piloto | [`../QA_FINAL_PILOTO_PERALILLO.md`](../QA_FINAL_PILOTO_PERALILLO.md) |
| Guion defensa | [`../GUION_DEFENSA_EA3_14m30.md`](../GUION_DEFENSA_EA3_14m30.md) |

---

## Pendientes documentados

1. Acta de validación con usuario real — plantilla en `ACTA_VALIDACION_USUARIO_PENDIENTE.md`.
2. E2E Playwright batch INT — parcial; ver `VALIDACION.md` y QA.
3. Aprobaciones municipales productivas — [`../APROBACIONES_MUNICIPALES_PENDIENTES.md`](../APROBACIONES_MUNICIPALES_PENDIENTES.md).

---

*Índice EA3 · TIP-INF-401 · Municipalidad de Peralillo.*