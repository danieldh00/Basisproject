# ADR 0096: Een verdieping gaat pas open als haar kamers klaar zijn

Status: aanvaard, 2026-12-23. Vult ADR 0095 aan en vervangt daarin dat een telefoon alleen de open verdieping vasthoudt.

## Aanleiding

Op een telefoon zag de eigenaar bij elke wissel eerst kort de gewone weergave en dan pas de fotorealistische. De telefoon
gooide een verdieping weg zodra een andere openging en bouwde haar bij terugkeer opnieuw op. Door het trapgat was de
verdieping eronder altijd de gewone weergave.

## Besluit

- Ook een telefoon houdt alle kamers vast. Raakt het geheugen van de grafische kaart op (de browser neemt de tekening dan
  af), dan valt hij terug op alleen de open verdieping.
- Kiest de gebruiker een verdieping, dan blijft het beeld staan tot de kamers en hun licht klaar zijn, hooguit 1,5 seconde.
  Daarna gaat zij hoe dan ook open.
- Op een verdieping die open- of dichtgaat laat het huis zijn eigen versie van een kamer helemaal weg. Alleen een kamer
  die later binnenkomt, gaat over in wat er al stond.
- Een kamer waarin de trap naar boven staat, blijft in beeld als de verdieping erboven open is.

## Overwogen

- Alleen langer wachten, zonder kamers vast te houden: dan wacht een telefoon bij elke wissel opnieuw.
- Een vaste grens in MB: een pagina kan niet opvragen hoeveel geheugen er is.

## Gevolgen

- Een telefoon gebruikt meer geheugen: gemeten uit de bestanden ongeveer 35 tot 65 MB per kamerbestand.
- Niet getest op een echte iPhone.
