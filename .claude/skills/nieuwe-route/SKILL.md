---
name: nieuwe-route
description: Add an API route in a domain folder with auth, rate limit, FormRequest, explicit fields and tests on 401/403/404/422. Use for every new endpoint.
---

# New API route

1. Decision ladder: must the endpoint exist, is there one already, can Laravel already do it? `graphify outline <file>` in the
   domain folder and `graphify callers NAME` show what you reuse or touch (empty: Grep).
2. Domain folder `backend/app/Domains/<Topic>/`. For a new domain create `<topic>-routes.php`; `routes/api.php` loads it.
3. Route: `auth:sanctum` (a deliberately public route is explained in the PR) and a `throttle:` limit.
4. Input: one FormRequest per action (`<Action><Topic>Request.php`) for body, query and route parameters. Authorization via a
   Policy, called in `authorize()` or the controller.
5. Controller: one small invokable controller per action. `select([...])` on the needed columns, relations with `with()`.
6. Response: explicitly chosen fields (API Resource or array), never a whole model. Times as ISO 8601 in UTC.
7. Tests in `backend/tests/Feature/Domains/<Topic>/`: 401 without login, 403 without the right, 404 for an unknown id, 422 for
   bad input, and the success case.
8. Run `php artisan test`, `vendor/bin/phpstan analyse` and `vendor/bin/pint --test`.
9. The frontend calls it via `frontend/src/api/<topic>.ts`, with Zod validation of the response.
