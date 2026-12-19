# ADR 0064: Recept handmatig aanmaken in de app

- Status: geaccepteerd (Daniël 2026-12-19: optie B, wizard in vier stappen)
- Datum: 2026-12-19
- Bouwt voort op: ADR 0054 (receptentracker), ADR 0061 (verplichte foto), ADR 0062 (receptenaccount)

## Besluit

- **Nieuwe route `POST /api/recipes`** (`recipes.store`) en scherm `/pwa/recepten/nieuw`, bereikbaar via "+ Nieuw recept"
  op het tabblad Recepten. Alleen op de telefoon-app; het bureaublad krijgt geen eigen formulier.
- **Eén schrijfpad.** De route gebruikt dezelfde regels (`RecipeInput::rules(true)`) en dezelfde `RecipeWriter::create` als
  de MCP-tool `create-recipe`. Alleen de foto verschilt: `image_url` (https-link, door de queue-worker opgehaald, ADR 0061)
  of `image` (base64 van een foto die de telefoon al verkleind heeft), nooit allebei, en een van beide is verplicht.
- **Geüploade foto** gaat door `ReportImage::fromBase64` (type uit de bytes, maximale afmetingen, hercodering zonder
  metadata) en wordt direct in `recipe_images` bewaard met `source_url = upload:<uuid>`; zo geldt `has_image` zonder
  download. De telefoon verkleint eerst naar maximaal 1600 px jpeg (canvas), wat ook de EXIF-rotatie toepast.
- **Alleen de eigenaar.** `recipes.store` staat niet in `RestrictMembers::ALLOWED` of `RECIPES_ALLOWED`: leden en het
  receptenaccount krijgen 403, de knop is voor het receptenaccount verborgen en de route stuurt het terug naar Recepten.
- **Stapillustratie is niet te kiezen** bij handmatig aanmaken; de app toont dan het standaardicoon. Claude kan later
  tekeningen toevoegen met `update-recipe`.
- Niet gedaan: handmatig bewerken of verwijderen van een recept (blijft `update-recipe` via MCP en archiveren in de app),
  geen migratie.
