# ADR 0093: Claude plaatst een kamerbestand zelf, met een korte uploadcode

Status: aanvaard, 2026-12-23

## Aanleiding

Een fotorealistische kamer (ADR 0092) kwam alleen in het dashboard als de eigenaar zelf een bestand koos. De eigenaar wil
geen bestanden kiezen: huiswijzigingen zet zijn eigen Claude, via de MCP-koppeling (ADR 0081). Een kamerbestand is een paar
MB en past niet in een MCP-aanroep.

## Besluit

- De MCP-tool `prepare-house-room-upload` (alleen eigenaar) geeft een uploadcode. Daarmee gaan de drie delen los naar
  `POST /api/house/room-upload/{part}`, in de header `X-House-Room-Ticket`.
- De code geldt 15 minuten, voor één eigenaar en één versie (SHA-256 van het bestand), en vervalt zodra het bestand compleet
  is. De server bewaart alleen een hash ervan. Bij elk deel wordt opnieuw gekeken of het account eigenaar is en niet
  geblokkeerd.
- De code geeft alleen recht op dit plaatsen. Lezen en verwijderen kan er niet mee, en het antwoord zegt alleen of het
  bestand compleet is. Het bestand krijgt dezelfde controle als bij een upload in Instellingen.
- Uitgeven en plaatsen staan in het logboek. Zelf kiezen in Instellingen blijft bestaan.

## Overwogen

- Het bestand in stukken als tekst in MCP-aanroepen: miljoenen tekens, traag en foutgevoelig.
- Het OAuth-token van de koppeling toestaan op `/api`: dan opent één token veel meer dan nodig is.
- Laravels ondertekende URL: die is niet in te trekken na gebruik en staat met geheim in toegangslogs.

## Gevolgen

- Een route zonder sessie erbij. Zonder geldige code is het antwoord 403, met een limiet van 20 per minuut per adres.
- De omgeving waarin Claude draait moet het dashboard kunnen bereiken.
