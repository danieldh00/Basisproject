# ADR 0045: Microsoft 365-koppeling in de app en antwoorden per mail

- Status: geaccepteerd (Daniël 2026-12-10: antwoorden moeten in het meldingen-portaal komen; de Entra-app en het gedeelde postvak laat hij door het dashboard zelf maken met één inlog; alleen het ingestelde inlogadres mag antwoorden)
- Datum: 2026-12-10
- Bouwt op: ADR 0012 (mail via Graph), ADR 0021 (GitHub-koppeling als model), ADR 0033 en 0035 (open vraag, mail aan de melder)

## Context

Mails bij een open vraag gingen één kant op. Een antwoord moest in het dashboard worden getypt. De Graph-gegevens
stonden als omgevingsvariabelen op de server (`GRAPH_*`), wat een handmatige Entra-registratie en servertaak vroeg.
De eigenaar wil geen servercommando's: alles zichtbaar en bedienbaar in de app.

## Besluit

- **Eenmalig inloggen met een code (device code flow) en de rest doet het dashboard.** In Instellingen → Koppelingen →
  Microsoft 365 vult de eigenaar het adres van het gedeelde postvak in. De queue vraagt Microsoft om een code, de
  eigenaar typt die op de Microsoft-inlogpagina en logt in als Global admin. De beheerderstoken leeft alleen in het
  geheugen van één job en wordt nergens opgeslagen. Het apparaatcode ligt maximaal 25 minuten versleuteld in de cache.
- **Twee inlogstappen.** Graph kan geen gedeeld postvak maken. Dat gaat via de Exchange Online admin-API
  (`/adminapi/beta/<tenant>/InvokeCommand`, dezelfde REST-route als de Exchange PowerShell-module). Die vraagt een token voor een
  andere resource en een andere publieke Microsoft-client, dus een tweede code. Stap 1: Entra-app "Dashboard mail" met
  identiteit en clientgeheim (24 maanden, geen enkele Graph-machtiging). Stap 2: gedeeld postvak maken (of het bestaande
  hergebruiken), de app in Exchange registreren (`New-ServicePrincipal`), een beheerbereik op alleen dat postvak
  (`New-ManagementScope`) en de rollen "Application Mail.Send" en "Application Mail.ReadWrite" met dat bereik
  (RBAC for Applications). Elke stap mag twee keer lopen. Een app met dezelfde naam zonder onze tag wordt nooit aangeraakt.
- **De beperking wordt bewezen, niet aangenomen.** Pas na een controle krijgt de koppeling stand "actief": de app
  moet het gedeelde postvak kunnen lezen en het postvak van de beheerder moet geweigerd worden. Kan de app dat andere
  postvak ook lezen, dan wordt de koppeling nooit actief (`scope_too_wide`). Exchange kan een half uur nodig hebben om
  rollen toe te passen: de controle probeert 12 keer, elke 2 minuten, en kan met een knop opnieuw.
- **Opslag.** Tabel `microsoft_connections` (één rij, geheim versleuteld met APP_KEY, zoals `github_apps`). De
  token-provider en de zender lezen de verbonden koppeling per token/mail; zonder actieve koppeling gelden de `GRAPH_*`-variabelen
  en `MAIL_FROM_ADDRESS` nog (terugval, geen breuk voor bestaande stacks). Het postvakadres staat in de database, nooit in de repo.
- **Antwoorden per mail** (`mail:poll`, elke minuut in de scheduler, die als enige internet heeft). Het onderwerp van onze
  mails bevat de code (`TAK-0007`), een antwoord behoudt die. Een mail wordt een reactie bij de melding (`via = mail`) als
  ALLES klopt: geen automatisch bericht (`Auto-Submitted`, `Precedence`, `X-Auto-Response-Suppress`); de afzender is het
  inlogadres van een actieve eigenaar of lid (geen bouwer, niet geblokkeerd); afzender en auteur zijn gelijk (geen "namens");
  Microsoft bevestigt de afzender; precies één meldingcode in het onderwerp; de afzender mag die melding zien; er blijft tekst over.
  "Microsoft bevestigt" is `dmarc=pass` voor het From-domein in de bovenste `Authentication-Results`, of intern verkeer
  (`X-MS-Exchange-Organization-AuthAs: Internal`) van het domein van het postvak.
- **Waarom die strengheid.** Bouwers (eigen Claude's) lezen reacties. Een vervalste mail is dus een instructie aan een
  AI met schrijfrechten. Alles wat niet klopt wordt stil genegeerd: er komt nooit een automatisch antwoord (geen lussen,
  geen bevestiging aan vreemden). Geciteerde tekst, handtekening en bijlagen worden weggelaten en een reactie is hoogstens 4000 tekens.
  Het antwoord werkt als elke reactie: op een open vraag zet het de melding terug naar akkoord (ADR 0041).
- **Wat wordt bewaard.** Tabel `inbound_mails`: alleen Message-ID, uitkomst, melding en tijd, 90 dagen. Nooit inhoud of afzender
  van een genegeerde mail. Het Message-ID voorkomt dat een mail twee keer een reactie wordt; verwerkte mail wordt als gelezen gemarkeerd.

## Gevolgen

- Geen nieuwe dependency; migratie 0026.
- De Exchange admin-API is volgens Microsoft niet officieel ondersteund voor eigen code (preview/beta-eindpunt). Mislukt
  een stap, dan staat de oorzaak in het scherm en kan de eigenaar het postvak met de hand maken en de stap herhalen
  (een bestaand postvak wordt hergebruikt). Er is geen terugval als Microsoft het eindpunt afsluit.
- Plus-adressering (token in het adres) is bewust niet gebruikt: dat vraagt een tenantinstelling. De sleutel is de combinatie
  afzender + bevestiging door Microsoft + meldingcode, niet een geheim in het adres.
- Het clientgeheim verloopt na 24 maanden. Het scherm waarschuwt 60 dagen vooraf; vernieuwen is ontkoppelen en opnieuw verbinden.
  Ontkoppelen verwijdert de app en het postvak niet bij Microsoft; het scherm linkt naar de app in Entra.
- Niet gedaan: een antwoord via een ander adres dan het inlogadres, bijlagen, mail van bouwers, meerdere postvakken.
