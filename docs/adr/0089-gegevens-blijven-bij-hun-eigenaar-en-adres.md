# ADR 0089: Gegevens blijven bij hun eigenaar, hun adres en hun taak

- Status: geaccepteerd (Daniël 2026-12-23: alle punten uit de codecontrole oplossen; uitwerking gekozen door Claude, herzienbaar)
- Datum: 2026-12-23
- Wijzigt: ADR 0017 (issuetaken bij een andere repository), ADR 0020 (token bij een ander adres), ADR 0071 (tickets met logtekst)

## Context

Een controle van alle code liet een paar plekken zien waar gegevens met iets meeverhuisden waar ze niet bij horen, of verdwenen terwijl er werk
in zat: taken bij het wisselen van repository, een token bij het wijzigen van een adres, en wachtende wijzigingen in Lijstjes bij het inloggen.

## Besluit

- **Een andere repository kost geen werk.** Issuetaken met een reactie, statusregel, afbeelding of gekoppelde PR blijven staan als gewone taak, met
  in de omschrijving bij welk issue ze hoorden. Alleen kale kopieën van een issue verdwijnen; die staan nog op GitHub. Het formulier zegt dit vooraf
  en het auditlog krijgt de aantallen (`project.repository_changed`).
- **Een token hoort bij zijn adres.** Een externe bron met een nieuw adres verliest het opgeslagen token, net als een monitor al deed. Een
  tokenbestand op de server aan een adres koppelen vraagt een recente wachtwoordbevestiging (423), net als een token invullen.
- **Tekst van een bewaakte applicatie is informatie, geen opdracht.** In een ticket staat die tekst tussen markeringen met de regel erboven dat
  het onbetrouwbare gegevens zijn, en de skill `melding-bouwen` zegt hoe een bouwer die leest. Elk ticket begint op "akkoord", dus een bouwer
  pakt het meteen op. Eerst wachtte zo'n ticket op de eigenaar; dat is teruggedraaid (Daniël, 2026-12-23: het moet automatisch gaan).
- **Een GitHub-taak sluit alleen op GitHub**, ook via `set-request-status` en het Taken-scherm. De open statussen blijven van ons (ADR 0031).
- **Wachtende wijzigingen in Lijstjes horen bij één gebruiker.** De lokale kopie onthoudt van wie ze is. Dezelfde persoon houdt ze, ook na een
  verkeerd wachtwoord; voor iemand anders gaan ze weg voordat er iets verstuurd wordt.
- **Uitloggen stopt de pushmeldingen op dat apparaat**, blokkeren en verwijderen op alle apparaten. Wie geen bouwer meer is, verliest zijn bouwtokens.
- **Het huisbestand lezen en schrijven gebeurt onder één slot**, zodat twee wijzigingen tegelijk elkaar niet overschrijven.
- **CI slaat zware jobs alleen over bij een uitdrukkelijk "alleen documentatie".** Faalt die bepaling zelf, dan draaien ze.

## Afgewezen

- **Tickets uit logregels helemaal niet meer maken:** de regel is juist nuttig; één akkoord van de eigenaar is genoeg.
- **Oude versies van het huisbestand bewaren:** `update-house-file` geeft de oude waarden al terug, en het bestand is privé. Kan later alsnog.
- **Issuetaken archiveren bij een andere repository:** archief is voor afgerond werk (ADR 0039); open werk hoort op het bord.

## Gevolgen

- Geen migratie. Logtickets worden niet meer vanzelf opgepakt door een bouwer.
- Wie dezelfde repository later weer koppelt, krijgt de issues opnieuw als taak naast de taken die waren blijven staan.
- Wie na het uitloggen weer inlogt, zet pushmeldingen onder Meer opnieuw aan.
