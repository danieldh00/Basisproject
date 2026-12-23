# ADR 0087: Daglicht in een open verdieping komt door de ramen

Status: aanvaard, 2026-12-23

## Aanleiding

Op `/huis` wordt een verdieping getoond zonder wat erboven zit. Het licht rekende daar ook mee: hemellicht en zon vielen
van boven in de kamer. Kamers waren daardoor vlak verlicht, de schaduw van bomen lag op kasten en muren, en wit was geel.

## Besluit

- De schaduw van de zon gebruikt een eigen tabel met onderdelen waarin muren, vloeren en dak altijd heel zijn
  (`Parts.stay()`). De zon komt dus alleen door de ramen binnen. In de doorsnede geldt hetzelfde.
- Elk raam is overdag een lamp, uitgerekend in de shader (`scene/windows.ts`), met de grootte, plek en richting uit het
  huisbestand. Het licht blijft in de kamer van het raam, en loopt door naar een open kamer waar geen muur tussen staat.
- Het ingebakken hemellicht (`bake.ts`) blijft voor zachte hoeken, maar telt overdag voor minder dan de helft mee.
- De witbalans is overdag binnen neutraal; 's avonds blijft het beeld warm (ADR 0085).

## Overwogen

- Licht door de ramen meebakken in `bake.ts`: preciezer, maar met 144 richtingen geeft een raam harde strepen. Meer
  richtingen maakt het laden op een telefoon trager.

## Gevolgen

- Een dichte binnendeur laat geen licht door: een kamer zonder raam is overdag donkerder dan de rest.
- Meubels houden het raamlicht niet tegen; de schaduw eronder komt uit `finish.ts`.
