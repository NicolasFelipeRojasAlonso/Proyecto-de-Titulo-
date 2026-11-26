# Integración con `origin/main` (050c7ea)

Fecha: 2026-11-25. Rama: `feature/incorporaciones-socios`.

## Conflictos resueltos

| Archivo | Decisión |
|---------|----------|
| `.gitignore` | Se fusionaron reglas Laravel/monorepo (HEAD) con exclusiones del prototipo raíz (`node_modules`, `dist`, `.vercel`) del remoto. |
| `README.md` | Documentación del sistema actual (backend/frontend) con sección explícita del prototipo histórico en raíz. |

## Árbol conservado del remoto

Sin modificar contenido funcional local:

- `src/` (Vue mock original)
- `package.json`, `vite.config.ts`, scripts `apache/`, `deploy-apache80.sh`, etc.

## Implementación vigente

- `frontend/` — SPA conectada a API.
- `backend/` — Laravel + pruebas.