# Seguridad y versionado (auditoría rama `feature/incorporaciones-socios`)

## Qué NO debe subirse a Git

- `.env`, `.env.local`, claves `APP_KEY` reales
- SQLite con datos reales (`database/database.sqlite`)
- `vendor/`, `node_modules/`, logs
- ZIP/RAR/DOCX del cliente, carpetas `PERALILLO GENTE DE CAMPO/`, `prototipo-peralillo/`
- Capturas con datos personales reales (las de `docs/evidencias-ea2/` son flujos demo)

Reglas en `.gitignore` raíz y `backend/.gitignore` / `frontend/.gitignore`.

## Qué sí se versiona

- `backend/.env.example`, `frontend/.env.example` (sin secretos)
- Documentación técnica en `docs/`, evidencias EA2/EA3 (PNG/PDF de prueba)
- Código fuente backend/frontend

## Auditoría de historial (resumen)

- **266** rutas rastreadas; **ningún** `.env` real en el historial (solo `backend/.env.example`).
- Sin tokens GitHub, AWS ni claves privadas detectados en `git grep` sobre revisiones.
- Contraseñas en repositorio: únicamente **literales de demo** en seeders, vistas de login y documentación (no credenciales productivas).

## Seeders

`DemoBienestarSeeder` lanza excepción fuera de `local`/`testing`. `DatabaseSeeder` omite la demo en otros entornos.