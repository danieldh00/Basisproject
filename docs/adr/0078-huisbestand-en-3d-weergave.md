# ADR 0078: Huisbestand en 3D-weergave van de huispagina

- Status: voorgesteld (stap 3 van 6; geaccepteerd zodra Daniël deze stap goedkeurt)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0077 (huispagina in Home Assistant)

## Context

De huispagina toont het huis van de eigenaar in 3D. De repo is openbaar, dus maten, plattegrond en foto's mogen er niet in staan. De eigenaar moet
maten later kunnen verbeteren zonder nieuwe versie van het dashboard. De pagina staat de hele dag open op een laptop, tablet en telefoon.

## Besluit

- **Een huisbestand met alleen maten** (JSON, `frontend/src/huis/model/schema.ts`): verdiepingen, muren met openingen, kamers, trappen, dak, tuin,
  kleuren en een lijst met wat geschat is. De code tekent elk huis dat aan dit formaat voldoet. De plek van apparaten (stap 4) komt apart.
- **Privé opgeslagen**: één rij in `house_models`, versleuteld met `APP_KEY`. De eigenaar kiest het bestand in Instellingen → Koppelingen → Home
  Assistant. Lezen kan alleen de ingelogde eigenaar met 2FA, met `Cache-Control: no-store`; vervangen vraagt het wachtwoord.
- **Controle op twee plekken**: Zod controleert elk veld in de browser, bij het kiezen en vóór het tekenen. De server controleert de hoofdvorm en dat
  de rest alleen uit korte teksten, booleans en begrensde getallen bestaat.
- **Three.js in de bundel** (`three`, geen CDN), pas geladen op de huispagina. De scène is gewone Three.js buiten de reactiviteit van Vue.
- **Zacht daglicht wordt bij het openen één keer berekend** op de grafische chip van het toestel (`scene/bake.ts`) en daarna alleen nog gelezen.
- **Muren die in de weg staan zakken**, het dak en hogere verdiepingen gaan weg. Alle bewegende delen staan in één tabel in de shader, zodat het
  huis uit een paar tekenopdrachten bestaat.
- **Tekenen alleen als er iets verandert.** De resolutie zakt als het toestel het niet bijhoudt. Zonder WebGL toont de pagina een lijst met kamers.
- **Materialen worden in code getekend**, dus zonder afbeeldingen, `blob:`-adressen of een ruimere Content-Security-Policy.

## Afgewezen

- **Model en licht uit Blender (GLB met lightmaps):** mooier licht, maar elke gewijzigde maat vraagt opnieuw exporteren, en het bestand wordt groot.
- **Huisbestand in de omgeving of op de server zetten:** vraagt een serverstap; instellingen horen in de app.
- **Een Vue-laag over Three.js:** extra dependency zonder nut voor één scène.

## Gevolgen

- Nieuwe dependency: `three` (en `@types/three` voor de ontwikkeling).
- Nieuwe installatie toont eerst een verwijzing naar de instellingen; `/huis/voorbeeld` toont een verzonnen huis.
- Zon, weer en avondlicht zijn nog vast; die volgen in stap 4 en 6.
