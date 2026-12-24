# ADR 0101: Eén regel met een paneel voor wat aanstaat en aandacht vraagt

Status: aanvaard, 2026-12-24.

## Aanleiding

De eigenaar wil op de huispagina in één oogopslag zien wat er aanstaat en waar hij op moet letten. De regel onder de
titel noemde een paar losse feiten (hoogstens twee waarschuwingen, de grootste verbruiker, het aantal lampen). De rest
bleef onzichtbaar, en op een telefoon werden het twee regels.

## Besluit

- Onder de titel staat één regel: het aantal aandachtspunten en het aantal dingen dat aanstaat. Rook en koolmonoxide
  staan er in woorden, nooit als aantal.
- De regel opent het paneel "Nu in huis" (`panels/OverviewPanel.vue`), met "Let op", "Staat aan" en "Geen contact".
  Lampen en stekkers die direct mogen schakelen hebben daar een schakelaar. Op een telefoon zijn de lampen ingeklapt.
- "Staat aan" telt lampen, apparaten vanaf 50 W en geschakelde apparaten zonder meter. Koelkast, vriezer en server staan
  altijd aan en vallen onder "Overig verbruik".
- Een lamp zonder contact is geen aandachtspunt: een slimme lamp achter een gewone schakelaar is weg zodra die uit staat.
  Hij staat wel in het paneel.
- Van een moment in het verleden worden geen aandachtspunten getoond, want batterijen en storingen worden niet bewaard.

## Overwogen

- Een kaart die altijd in beeld staat: dekt op een telefoon een groot deel van het huis af.
- Namen bij de apparaten in de doorsnede: alleen bruikbaar in de doorsnede, en onrustig bij veel lampen.
- Alles melden wat onbereikbaar is: veel apparaten zijn dat gewoon als ze uit staan, dus dan is er altijd iets te melden.

## Gevolgen

- De regels staan in `model/overview.ts`, los van het scherm, en vervangen `model/summary.ts`.
- Zonder 3D is er geen regel: daar staat de volledige apparatenlijst met dezelfde waarschuwingen al op de pagina.
