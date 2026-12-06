# frontend/CLAUDE.md

Vue 3 + TypeScript strict + Vite als SPA. Praat met de API via dezelfde origin (`/api`, `/sanctum`).
In development proxyt Vite die paden naar `php artisan serve` op poort 8000.

## Structuur

- `src/api/<onderwerp>.ts`: API-client per domein, met validatie van het antwoord.
- `src/views/`: schermen (één per route). `src/components/`: herbruikbare onderdelen.
- Tests naast de code in `__tests__/`.

## Regels

- Geen `any`; ESLint `strictTypeChecked` en `vue-tsc` moeten schoon zijn.
- Visueel werk: eerst een mockup met 3 opties, dan pas bouwen.
- Teksten in het Nederlands. Tijden tonen in Europe/Amsterdam.
