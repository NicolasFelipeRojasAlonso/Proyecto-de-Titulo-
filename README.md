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