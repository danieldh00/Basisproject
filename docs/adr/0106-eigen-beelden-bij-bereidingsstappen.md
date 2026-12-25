# ADR 0106: Eigen 3D-beelden bij apparaten en bereidingsstappen

Status: aanvaard, 2026-12-25. Vervangt de getekende stappen uit ADR 0054.

## Aanleiding

De tegels per apparaat en de tekeningen bij de stappen waren platte SVG's en zagen er nep uit. Bovendien had maar
ongeveer een op de vijf stappen een tekening, omdat Claude die per stap moest maken.

## Besluit

- De app heeft een vaste set gerenderde 3D-beelden (`frontend/src/pwa/recipes/art/`): `tile-*` per apparaat en `step-*`
  per handeling. Ze zijn zelf gemodelleerd in Blender, dus geen foto's van anderen en geen beeld-API.
- `sceneFor()` in `frontend/src/pwa/recipes/scenes.ts` kiest het beeld uit de woorden van de stap, het apparaat en de titel.
  Zo krijgen bestaande recepten, recepten van Claude en zelf ingevoerde recepten ze zonder extra werk.
- Past er geen beeld, dan toont de kookmodus de tekening uit `illustration_svg` als die er is, en anders niets. Liever geen
  beeld dan een verkeerd beeld.
- De stapbeelden zitten niet in de vooraf opgehaalde bestanden van de service worker; de tegels wel.

## Overwogen

- Per stap een nieuw beeld laten maken: duur in tokens, en zelf ingevoerde recepten krijgen dan niets.
- Een veld met de naam van het beeld per stap: preciezer, maar vraagt een migratie, een wijziging in de MCP-tools en het
  bijwerken van elk recept. Kan later alsnog als de woorden te vaak verkeerd kiezen.
- Foto's van internet per stap: licentie en stijl verschillen per beeld.

## Gevolgen

- Een nieuw gerecht of een nieuwe handeling kan een stap zonder beeld geven; dan komt er een regel of beeld bij.
- Zonder internet ontbreekt een stapbeeld dat nog niet eerder is getoond.
