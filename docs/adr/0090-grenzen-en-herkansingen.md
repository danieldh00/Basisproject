# ADR 0090: Grenzen en herkansingen

- Status: geaccepteerd (opdracht Daniël 2026-12-23: alle punten uit de codecontrole repareren)
- Datum: 2026-12-23
- Vult aan: ADR 0005, 0009, 0019, 0045, 0071, 0073

## Context

De codecontrole vond een aantal kleine punten waar een grens ontbrak of een tweede poging iets dubbel deed. Los zijn ze klein; de keuzes
die eruit volgen staan hier bij elkaar.

## Besluit

- **Verificatiecode bij het inloggen**: naast 5 pogingen per minuut ook hooguit 20 per uur per account. Daarna is inloggen met een code tot het
  eind van dat uur geblokkeerd en krijgt het account één mail.
- **AI-koppelingen**: een client die ooit verbonden was, blijft een half jaar na zijn laatste token geregistreerd (`oauth_clients.last_token_at`),
  ook na intrekken. Opnieuw verbinden vraagt dan alleen toestemming. Een client die nooit verbond verdwijnt nog steeds na een dag. De daglimiet op
  registraties voor iedereen samen is ruimer, met een regel in het log als hij bereikt wordt.
- **Adressen**: monitor en Home Assistant verbinden met precies het adres dat gecontroleerd is (`MonitorUrl::addresses` en `pinned`). Een te groot
  antwoord wordt tijdens het binnenhalen afgebroken.
- **Mail**: een reactie per mail en het onthouden van die mail gebeuren samen of niet. Een mail die mislukt blijft ongelezen en houdt de rest niet op.
  Een herkansing van een taak die mailt stuurt geen tweede push.
- **GitHub-issues**: na een volle pagina gaat het ophalen verder vanaf de laatst gelezen wijziging in plaats van bij het volgende paginanummer.
- **Lijstjes in twee tabbladen**: elk tabblad bewaart ook wat het andere opsloeg. Wat de server weigert, meldt de app met één korte regel.
- **Migraties**: haalt een migratie vanaf 0057 iets weg of verandert die iets, dan staat in de docblock waarom de vorige image blijft werken
  (`Rollback: ...`). `MigrationRollbackTest` controleert dat.
- **Tests** roepen nooit een echte dienst aan (`Http::preventStrayRequests()` in `TestCase`).

## Gevolgen

- Migratie 0056 voegt alleen indexen en een lege kolom toe; de vorige image blijft ermee werken.
- Wie zijn verificatiecode vaak verkeerd intikt, kan tot een uur moeten wachten. Een sessie die al ingelogd is merkt er niets van.
