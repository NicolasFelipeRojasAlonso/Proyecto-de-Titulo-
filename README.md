# Comité de Bienestar | Municipalidad de Peralillo

Sistema web de gestión integral (Laravel 12 + Vue 3 + TypeScript).

## Estructura

| Carpeta | Descripción |
|---------|-------------|
| `backend/` | API REST (Sanctum), reglas de negocio y pruebas PHPUnit |
| `frontend/` | SPA Vue 3 (Vite), consumo de API |
| `docs/` | Evidencias y documentación de entregas (EA2, EA3) |

El commit inicial en GitHub (`050c7ea`) correspondía a un **prototipo frontend único** en la raíz (`src/`, `package.json`). La implementación actual vive en `frontend/` y `backend/`.

## Desarrollo rápido

```bash
# Backend
cd backend
cp .env.example .env   # configurar APP_KEY con php artisan key:generate
composer install
php artisan migrate --seed
php artisan serve --port=8001

# Frontend (otra terminal)
cd frontend
cp .env.example .env.development   # opcional: VITE_DEV_API_TARGET
npm install
npm run dev
```

Credenciales demo: ver `backend/database/seeders/DemoBienestarSeeder.php` y `docs/evidencias-ea3/INCORPORACIONES.md`.

## Pruebas

```bash
cd backend && php artisan test
cd frontend && npm run build
```