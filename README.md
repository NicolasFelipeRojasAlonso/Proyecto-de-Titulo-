# Comité de Bienestar | Municipalidad de Peralillo

Sistema web de gestión integral (Laravel 12 + Vue 3 + TypeScript).

## Estructura

| Carpeta | Descripción |
|---------|-------------|
| `backend/` | API REST (Sanctum), reglas de negocio y pruebas PHPUnit |
| `frontend/` | SPA Vue 3 (Vite), consumo de API |
| `docs/` | Evidencias y documentación de entregas (EA2, EA3) |

El commit inicial en GitHub (`050c7ea`, integrado en esta rama) correspondía a un **prototipo frontend único** en la raíz del repositorio (`src/`, `package.json`, scripts Apache). Ese árbol se conserva como referencia histórica; la implementación operativa vive en `frontend/` y `backend/`.

### Prototipo en raíz (solo referencia)

```bash
npm install
npm run dev
```

Ese prototipo usaba datos ficticios y permitía alternar Socio/Directorio sin backend. No sustituye al sistema actual.

## Instalación desde clonación limpia

```bash
# 1) Backend
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # si DB_CONNECTION=sqlite (por defecto en .env.example)
php artisan migrate --seed       # seeders demo solo en entorno local/testing
php artisan serve --port=8001

# 2) Frontend (otra terminal)
cd frontend
npm install
cp .env.example .env.development
npm run dev
```

| Variable | Uso |
|----------|-----|
| `backend/.env` | No versionado; copiar desde `.env.example` |
| `VITE_DEV_API_TARGET` | Debe coincidir con el puerto de `artisan serve` (por defecto **8001** en `.env.example`) |
| Proxy Vite | Peticiones a `/api` → backend |

**Producción:** `APP_ENV=production` — `php artisan db:seed` **no** crea usuarios demo (`DatabaseSeeder` / `DemoBienestarSeeder`).

Credenciales **solo demostración** (desarrollo): ver `backend/database/seeders/DemoBienestarSeeder.php` (correos `@ejemplo.cl` / `@peralillo.demo`).

## Pruebas

```bash
cd backend && php artisan test
cd frontend && npm run build
```

## Demo municipal Peralillo (EA3)

Piloto con **datos ficticios** para defensa y verificación de entrega. No sustituye instalación productiva.

### Desarrollo local (guion 14:30)

```bash
# 1) Regenerar SQLite demo aislada
cd backend
php scripts/prepare_demo_municipal_sqlite.php

# 2) API sobre esa base (puerto 8010 recomendado en guion)
php scripts/serve_e2e_sqlite.php database/demo_municipal_peralillo.sqlite 8010

# 3) Frontend (otra terminal) — el proxy debe apuntar al mismo puerto API
cd frontend
VITE_DEV_API_TARGET=http://127.0.0.1:8010 npm run dev -- --port 5173
```

| Ítem | Valor demo |
|------|------------|
| Clave usuarios demo | `Peralillo2026` |
| Socia | `maria.venegas@peralillo.demo` |
| Directorio | `administracion@peralillo.demo` |
| Tesorería | `tesoreria@peralillo.demo` |

Guion y pasos de pantalla: [`docs/GUION_DEFENSA_EA3_14m30.md`](docs/GUION_DEFENSA_EA3_14m30.md).

**Documentación EVA (EA3):** [`docs/ea3/INDICE_EA3.md`](docs/ea3/INDICE_EA3.md) · diagramas [`docs/ea3/diagramas-flujo/`](docs/ea3/diagramas-flujo/) · informe [`docs/ea3/informe/Informe_Ejecutivo_EA3_Peralillo.pdf`](docs/ea3/informe/Informe_Ejecutivo_EA3_Peralillo.pdf) · manual [`docs/ea3/manual-usuario/Manual_Usuario_EA3_Peralillo.pdf`](docs/ea3/manual-usuario/Manual_Usuario_EA3_Peralillo.pdf) · validación [`docs/evidencias-ea3/VALIDACION.md`](docs/evidencias-ea3/VALIDACION.md).

### Paquete `.tar.gz` e integridad

```bash
cd deploy/paquete-municipal
./generar-paquete-correo.sh   # genera dist/*.tar.gz (no versionar el .tar.gz en Git)
sha256sum -c dist/peralillo-bienestar-entrega-*.tar.gz.sha256
tar -xOf dist/peralillo-bienestar-entrega-*.tar.gz peralillo-bienestar/MANIFIESTO_ENTREGA.txt | rg '^git_ref='
```

La referencia canónica de versión es **`git_ref`** en `MANIFIESTO_ENTREGA.txt` (coincide con el prefijo del nombre del archivo).

### Verificar instalación limpia

Tras extraer el paquete en una carpeta (ej. `/tmp/peralillo-bienestar`):

```bash
./deploy/paquete-municipal/verificar-entrega-municipal.sh /tmp/peralillo-bienestar
```

Esperado: regeneración demo, `verify_demo_municipal_reportes.php` OK y build frontend. Variable opcional: `VERIFY_ENTREGA_API_PORT` (por defecto **8015**).

Documentación técnica EA3: [`docs/ea3/INDICE_EA3.md`](docs/ea3/INDICE_EA3.md).