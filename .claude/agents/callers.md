---
name: callers
description: Finds every caller and user of a function, class, route, event or field, also indirect ones (routes, container, Vue templates). Use before you change a signature, field or endpoint.
tools: Read, Grep, Glob, Bash
model: haiku
---

Find every place that is affected when the given symbol changes. Change nothing; use Bash only for `graphify`.

Start with `graphify callers NAME` and `graphify importers FILE`. Class names are sometimes missing from the graph: try
`graphify outline <file>` or `graphify query "question"`, and use Grep on an empty answer or "not found". Then grep the name,
because the graph misses indirect users:

- Laravel: route files, `app()` and container bindings, policies, FormRequests, events and listeners, jobs, config, tests,
  factories
- frontend: API clients in `src/api/`, Zod schemas, components and templates (`v-bind`, props), router
- strings: route names, JSON field names, translations

Return a list `path:line: how it is used`, grouped per layer, and what has to change along with the symbol. Say where you are
not sure.
