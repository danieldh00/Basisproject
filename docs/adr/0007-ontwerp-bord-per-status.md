# ADR 0007: Visueel ontwerp "Bord per status"

- Status: geaccepteerd
- Datum: 2026-12-06

## Context

De standaard vraagt bij visueel werk eerst een mockup met drie opties en dan akkoord. Voor het dashboard
lagen drie richtingen voor (ontwerpcanvas in Claude, niet in de repo):

| Optie | Kenmerken |
|---|---|
| A · Rustig licht | Licht, zijbalkmenu, kerncijfers bovenaan, projectlijst met voortgangsbalk. |
| B · Compact donker | Donker, menu en zoekveld bovenin, projecten als tabel met status en prioriteit. |
| C · Bord per status | Warm licht, kolommen per status, snel-vastleggen-veld voor ideeën, pill-menu bovenin. |

## Besluit

Daniël koos optie **C · Bord per status**.

- Kleuren en maten staan als design tokens (CSS custom properties) in `frontend/src/assets/main.css`.
- Lettertype IBM Plex Sans, zelf gehost via `@fontsource/ibm-plex-sans` (strikte CSP, geen IP-lek naar derden).
- Klikdoelen minimaal 44 px; layout- en axe-tests op 1440 en 375 px bewaken het ontwerp.

## Gevolgen

- Het dashboard (P3) wordt een bord met kolommen per projectstatus. Op 375 px scrollen de kolommen
  horizontaal of stapelen ze; de layoutcontrole moet daarvoor scrollcontainers ondersteunen (open punt P3).
- Ideeën krijgen een snelle invoer zonder aparte pagina (minimaal aantal handelingen).
- Nieuwe schermen gebruiken de tokens en voegen geen losse kleuren toe.
