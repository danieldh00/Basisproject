# ADR 0082: Weer, licht en tijd op de huispagina

- Status: voorgesteld (stap 6 van 6; geaccepteerd zodra Daniël deze stap goedkeurt)
- Datum: 2026-12-22
- Bouwt voort op: ADR 0077, ADR 0078, ADR 0080 en ADR 0081

## Context

De pagina moet het huis tonen zoals het er nu buiten uitziet, en ook een ander uur of een andere dag. Home Assistant bewaart toestanden maar
10 dagen, en de weerbron (Met.no) levert geen metingen aan huis en geen regenkans. De pagina mag nooit iets verzinnen.

## Besluit

- **Elk moment heeft één label: Live, Gemeten of Verwachting.** Een ander moment wordt vertaald naar dezelfde vorm als de live waarden, zodat alle
  regels voor "niet beschikbaar" hetzelfde blijven. Bedienen kan alleen live; de tijdschuif stuurt nooit iets aan.
- **Een dagboek per dag in `house_readings`** (sleutel `log:DATUM`, versleuteld zoals de rest): weer en elke wisseling van een lamp. `house:listen`
  haalt vandaag elke 5 minuten op zolang iemand kijkt, en legt afgelopen dagen vast, ook als niemand kijkt. Vanaf de eerste
  opname blijven dagen dus bewaard, ook als Home Assistant ze al kwijt is. Een dag zonder opname heeft "Geen gegevens".
- **Stroom van een voorbij uur is het gemiddelde uit de meterstanden.** In één uur kan stroom twee kanten op gaan; dan staan afname en teruglevering
  allebei in het paneel. Van een uur in de toekomst is er geen stroom.
- **Zon en maan rekent de pagina zelf uit** uit tijd en plaats (`outside.location` in het huisbestand); voor live telt de zon uit Home Assistant.
  Er gaat geen locatie naar een nieuwe dienst.
- **Nat en sneeuw volgen uit de uren ervoor.** Sneeuw blijft alleen liggen als het heeft gesneeuwd en het rond het vriespunt bleef.
- **De omgeving staat in het huisbestand** (`outside`: grond, buurhuizen, bomen) en is dus net zo privé als het huis. Alleen het
  verzonnen voorbeeld staat in de repo.
- **Lichter op de telefoon:** minder bladeren en regen, kleinere schaduwen en texturen. Staat alles stil, dan tekent de pagina niets; beweegt alleen
  de wind of de stroom, dan op halve snelheid. Bij "minder beweging" staan regen, bladeren en bliksem stil.

## Afgewezen

- **Een externe dienst voor weer van vroeger:** dan gaat de locatie naar een nieuwe partij. Kan later, na toestemming.
- **Een nieuwe tabel voor het dagboek:** `house_readings` bewaart al versleutelde waarden per sleutel.
- **Vaste foto's als lucht:** die volgen de echte zon, maan en bewolking niet.

## Gevolgen

- `GET /api/house/day?date=` (alleen eigenaar). Geen migratie en geen nieuwe dependency.
- Regenkans staat niet op de pagina zolang de bron die niet levert; wel regen in millimeters.
- De flikkertest controleert nu ook de omgeving.
