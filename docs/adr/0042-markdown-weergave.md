# ADR 0042: Markdown in meldingen en taken zonder HTML

- Status: geaccepteerd (Daniël 2026-12-10, na TAK-0009: "## Waar" en genummerde lijsten stonden letterlijk in beeld)
- Datum: 2026-12-10

## Context

Meldingen, reacties, open vragen en taakbeschrijvingen worden door Claude in markdown geschreven (koppen, lijsten, vet).
De SPA toonde ze als platte tekst.

## Besluit

- Eigen minimale parser (`frontend/src/markdown.ts`) en component `MarkdownText.vue`: tekst wordt een getypeerde boom en
  Vue zet hem om in tekstknooppunten. Er is geen `v-html` en geen HTML-pad, dus geen XSS door constructie.
- Ondersteund: koppen (`##` wordt h4), opsommingen, genummerde lijsten, codeblokken, **vet**, *cursief*, `code` en
  http(s)-links (`rel="noopener noreferrer"`). Al het andere, ook ruwe HTML en `javascript:`-links, blijft zichtbare tekst.
- Geen nieuwe dependency (beslisladder): markdown-it of DOMPurify is voor deze subset niet nodig.
- Gebruikt in ReportFacts, ReportTimeline, ReportOpenQuestion en TaskCard. Het invoerveld blijft platte tekst.
- Aanvulling 2027-01-01: ook in de app (`/pwa`) bij reacties, de open vraag en taakomschrijvingen, en bij projectbeschrijvingen
  in het dashboard en de app. Mails (vraag, tag, te testen, goedgekeurd door Claude) tonen vet, cursief, code en koppen; de
  tekst wordt eerst ge-escapet. Pushmeldingen kennen geen opmaak en laten de tekens weg (`App\Support\TextMarks`).
