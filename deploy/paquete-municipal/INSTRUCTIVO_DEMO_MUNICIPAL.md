# Paquete demo municipal — Portal de Bienestar Peralillo

Base de datos **aislada** (`database/demo_municipal_peralillo.sqlite`). **No** usar ni sobrescribir `database/database.sqlite` del entorno de desarrollo.

**Entrega por correo:** generar `deploy/paquete-municipal/dist/*.tar.gz` con `./deploy/paquete-municipal/generar-paquete-correo.sh`. Resumen: `docs/ENTREGA_MUNICIPAL_PERALILLO.md`. Configuración ejemplo: `deploy/paquete-municipal/configuracion-demo.env.example`.

## Requisitos

- PHP 8.2+, Composer, Node.js 20+, npm
- Google Chrome (opcional; E2E Playwright puede usar canal `chrome`)

## 1. Instalación en carpeta limpia

**Hash probado (sin push):** `c1049dd2dda947c44996bd87ff19bf30e9b8de96` (rama `feature/roles-permisos`, padre `5563f51`). Evidencia: `php artisan test --filter=M13`, `npm run build`, `VERIFY_DEMO_MUNICIPAL_REPORTES_OK` (salud+ayudas 80000 CLP), `E2E_MUNICIPAL_DEMO_REPORTES_OK ayudas_export_ok=1`, carpeta limpia `/tmp/peralillo-demo-rf18-clean`.

Desde la raíz del repositorio (el campo `git_ref` en `database/.demo_municipal_peralillo_meta.json` se rellena al ejecutar el prepare o el instalador):

```bash
DESTINO="/ruta/carpeta-limpia/peralillo-demo"
./deploy/paquete-municipal/instalar-demo-limpia.sh "$DESTINO"
cd "$DESTINO"
```

El script copia el código (sin `vendor`, `node_modules`, ni SQLite locales), instala dependencias y genera la SQLite municipal.

## 2. Generar o regenerar la base demo

```bash
cd backend
php scripts/prepare_demo_municipal_sqlite.php
```

Salida esperada: `PREPARE_DEMO_MUNICIPAL_SQLITE_OK`

Metadatos: `backend/database/.demo_municipal_peralillo_meta.json` (ruta absoluta de la SQLite, socio de prueba, revisiones).

## 3. Levantar servicios (SQLite aislada)

Terminal API (puerto 8010 por defecto):

```bash
cd backend
php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite 8010
```

Terminal frontend:

```bash
cd frontend
VITE_DEV_API_TARGET=http://127.0.0.1:8010 npm run dev -- --host 127.0.0.1 --port 5173
```

## 4. Cuentas demo

| Correo | Rol M11 | Reportes / cartola |
|--------|---------|-------------------|
| `administracion@peralillo.demo` | Cupo 1 · ADMIN_COMITE | Consulta cartola + **exportar Excel** (`reportes.reporte.exportar`) |
| `tesoreria@peralillo.demo` | Cupo 2 · DIRECTIVO_REF | **Consulta** cartola y finanzas; **sin** exportación de reportes |
| `maria.venegas@peralillo.demo` | Socio | Cartola salud con reembolso demo |

Clave única: **`Peralillo2026`**

## 5. Verificación automática

Con la API en `8010`:

```bash
cd backend
VERIFY_API_BASE=http://127.0.0.1:8010 php scripts/verify_demo_municipal_reportes.php
```

Navegador (Playwright; dependencias en `docs/evidencias-ea2`):

```bash
cd frontend
NODE_PATH=../docs/evidencias-ea2/node_modules \
  E2E_API_BASE=http://127.0.0.1:8010 E2E_WEB_BASE=http://127.0.0.1:5173 \
  node scripts/e2e-municipal-demo-reportes.mjs
```

## 6. RF-18 — filtro por bono / ayudas y Excel

En **Reportes**, sección **Ayudas y bonos acreditados**: misma consulta M10/M09 en vista previa y Excel (`bono_orden_id` opcional). La demo carga **NACIMIENTO + ESCOLARIDAD** en el mismo mes para **María Venegas**; use mes vigente, consulte y elija un bono en el selector. **BONOS_NOMINA** [T] (nómina por lote) sigue sujeto a acta.

## 7. Flujo manual sugerido

1. Ingresar como **Administración** → **Reportes**.
2. Socio **María Venegas**, año vigente, sección **Salud** → **Consultar** → **Generar Excel**.
3. Comparar filas y consumo con la vista previa.
4. Cambiar a **Ayudas y bonos**: consultar; **Generar Excel** (mismas filas y suma que la vista previa; opcional filtrar por mes).
5. Cerrar sesión; ingresar como **Tesorería** → **Reportes**: consulta permitida, export deshabilitado; abrir **Finanzas** para consulta de pagos.