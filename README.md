# Basisproject

Persoonlijk dashboard voor lopende projecten en ideeën.

- `backend/`: Laravel 13 JSON-API
- `frontend/`: Vue 3 + TypeScript SPA

Start hier: `CLAUDE.md`, daarna `docs/ARCHITECTUUR.md` en `docs/STAND.md`.

## Lokaal draaien

```sh
# PostgreSQL met rol 'app' en databases 'app' en 'app_test'
cd backend && cp .env.example .env && composer install && php artisan key:generate && php artisan migrate
php artisan serve            # http://localhost:8000

cd frontend && npm ci && npm run dev   # http://localhost:5173, proxyt /api naar 8000
```
