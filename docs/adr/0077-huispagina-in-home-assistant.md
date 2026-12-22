# ADR 0077: Huispagina in een iframe van Home Assistant

- Status: geaccepteerd (Daniël 2026-12-22, opzet akkoord; bouw in zes stappen, dit is stap 2)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0002 (één origin), 0009 (login met 2FA), 0053 (tweede ingang), 0071 (uitgaande controle van adressen)

## Context

Er komt een live 3D-pagina van een huis, getoond in Home Assistant als webpagina (iframe). De browser mag nooit een token van Home Assistant zien,
de rest van het dashboard blijft verboden in een iframe, en de `app`-container heeft geen toegang tot internet. Stap 2 bewijst eerst de keten:
inloggen in het iframe en één live waarde.

## Besluit

- **Eigen ingang `huis.html` onder `/huis`**, zoals de telefoon-app: geen menu of header, eigen bundel. Inloggen gebruikt het bestaande scherm en
  dezelfde sessie. Alleen de eigenaar met 2FA.
- **Alleen `/huis` mag in een iframe, en alleen van het gekoppelde adres.** Dat adres staat in de app-instellingen, niet in de repo of de
  omgeving. Caddy vraagt het voor elke `/huis`-pagina op bij `GET /api/house/frame` (`forward_auth`) en zet het in `frame-ancestors`. Zonder
  koppeling is dat `'none'`; zonder antwoord van de app wordt de pagina niet geserveerd. Alle andere pagina's houden `X-Frame-Options: DENY` en
  `frame-ancestors 'none'`.
- **De sessiecookie blijft zoals hij is.** Hij is niet `SameSite=None`: `compose.yaml` zet `strict`, en Sanctum maakt er voor de SPA `lax` van.
  Beide werken in het iframe zolang Home Assistant en het dashboard onder hetzelfde hoofddomein staan en https gebruiken. Een lokaal http-adres in
  de Home Assistant-app werkt daarom niet.
- **Eén koppeling, token versleuteld** in `house_connections` (Instellingen → Koppelingen → Home Assistant, na wachtwoordbevestiging). Een nieuw
  adres vraagt altijd een nieuw token, zodat een opgeslagen token nooit naar een andere host gaat.
- **De server leest, de browser vraagt aan de server.** `house:listen` draait naast de scheduler (die heeft egress), start opnieuw als het stopt, en
  leest elke 2 seconden de ene ingestelde sensor, alleen als de pagina de laatste 30 seconden open was. De waarde staat in `house_states`; de
  pagina vraagt hem elke 2 seconden op. Na 15 seconden zonder nieuwe lezing heet een waarde niet meer live.
- **Wachten na een fout:** 10 seconden, en 5 minuten na een geweigerd token, omdat Home Assistant een adres dat blijft proberen kan blokkeren.

## Afgewezen

- **SSE of long polling:** houdt een PHP-FPM-proces per open scherm vast (er zijn er tien).
- **Rechtstreeks van browser naar Home Assistant:** dan staat het token in de browser.
- **Home Assistant-adres in `.env` voor Caddy:** vraagt een serverstap voor iets dat al in de app staat.

## Gevolgen

- Het adres van Home Assistant is zichtbaar in de header van `/huis`, ook zonder login. Dat is nodig voor `frame-ancestors`; het geeft geen toegang.
- Geen wijziging in `compose.yaml`; een gewone update van de images is genoeg.
- Voor veel apparaten (stap 4) is een websocket naar Home Assistant logischer dan lezen per sensor. Die vervangt dan alleen `HomeAssistantClient`
  en `HouseListener`.
- De repo is openbaar: tests en voorbeelden gebruiken een verzonnen huis, adres en sensor.
