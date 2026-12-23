# Stand van zaken

Bijwerken na elke gemergde PR.

- Claude mag goedkeuren (ADR 0094, migratie 0059, MCP-server 1.25.0): MCP-tool `approve-request` keurt een melding op "te testen" goed die Claude zelf heeft getest, met een verplicht testverslag. Alleen voor de eigenaar en bouwers, en alleen in projecten waar de eigenaar "Claude mag goedkeuren via MCP" heeft aangezet (project, Bewerken, "Goedkeuren door Claude"; standaard uit, voor PRJ-0002 aan door de migratie). De taak toont "Goedgekeurd door Claude namens …" met het verslag; de eigenaar en testers kunnen elk akkoord intrekken tot de taak klaar is. `approval` heeft extra velden, de bestaande zijn gelijk. Niet getest: een echte melding via een echte MCP-verbinding, push en mail op een echt apparaat.
- Huispagina, kamerbestand zonder bestand kiezen (ADR 0093, geen migratie, MCP-server 1.24.0): de eigen Claude van de eigenaar vraagt met `prepare-house-room-upload` een uploadcode (15 minuten, één versie) en stuurt de drie delen naar `POST /api/house/room-upload/{part}`. Kiezen in Instellingen kan ook nog.
- Huispagina, fotorealistische kamer (ADR 0092, migratie 0058): `/huis` tekent een kamer uit een privé kamerbestand (`.kamer`) met echte materialen en vooraf berekend licht per lamp, voor de hemel en per zonnestand (`scene/lifelike.ts`, `model/lifelike.ts`). De eigenaar kiest het bestand in Instellingen → Koppelingen → Home Assistant; de server bewaart het in drie delen (`house_room_files`, `/api/house/room`). Zonder bestand, bij tekenen zonder grafische kaart of bij een fout blijft de kamer zoals hij was. Niet getest: echte iPhone en iPad, Safari, snelheid op een echte videokaart.
- Huispagina, eigen icoon (geen migratie): `/huis` heeft een eigen favicon en een eigen manifest (`frontend/public/house-app`), en staat als aparte app "Huis" op het beginscherm van een telefoon, zonder adresbalk. Insluiten in Home Assistant verandert niet. Niet getest: echte iPhone.
- Meldingen gebundeld (ADR 0091, migratie 0057): push en mail over open vragen en "te testen" komen per persoon hooguit één keer per twee uur. De eerste komt meteen, de rest als één bericht met een link per taak. Tags, storingen, kooktimers en beveiligingsmails blijven direct. Niet getest: push op een echte telefoon.
- Bericht "te testen" (aanvulling ADR 0076, geen migratie): heeft een project een actieve tester, dan krijgt de eigenaar geen push of mail meer over "te testen", ook niet bij een eigen melding. Zonder tester verandert er niets, en goedkeuren kan de eigenaar altijd.
- Codecontrole, deel 3 (geen migratie): drie te grote bestanden opgesplitst, zonder verandering in wat het dashboard doet. `Reports.php` verdeelt het werk nu over `ReportReader`, `ReportStatusChanges` en `ReportThread`; de scène van `/huis` staat in `scene/{HouseScene,viewer,hands,contents,skin,clearing}.ts` en de pagina in `HouseStage.vue`, `HouseHead.vue`, `HouseFoot.vue`, `useVisit.ts`, `useWords.ts` en `labels.ts`. Vergeleken met de oude versie op het voorbeeldhuis: gelijke beelden op zes schermmaten. Niet getest: echte iPhone en iPad.
- Taken in de telefoon-app (geen migratie): het takenbord en de lijst Taken tonen dezelfde statuslabels als de pc, ook "goedgekeurd · wacht op release", plus op wie een taak wacht, sectie, issue, PR en aantal reacties. Een tik op een taak opent meteen het gesprek met antwoordbalk; de eigenaar verplaatst de taak daar ook naar een andere kolom. Terug komt uit bij dezelfde kolom en plek. Het blad met alleen de tekst blijft voor wie het onderdeel Taken niet heeft. Niet getest: echte iPhone.
- Codecontrole, deel 2 (ADR 0090, migratie 0056): kleine punten uit de codecontrole. Taken van een gearchiveerd project tellen niet meer als open werk; een mail die mislukt houdt het postvak niet op; een nieuwe poging voor een mail stuurt geen tweede push; een ingetrokken AI-koppeling blijft een half jaar bekend; te veel verificatiecodes blokkeren het inloggen een uur, met een mail; "Nu updaten" wacht op een lopende update; Lijstjes in twee tabbladen houden elkaars wijzigingen en zeggen het als iets niet is opgeslagen; een kooktimer trilt één keer. Tests roepen geen echte diensten meer aan, CI gebruikt dezelfde PostgreSQL als productie en `MigrationRollbackTest` bewaakt dat de vorige image blijft werken. Niet getest: echte telefoon, echte server.
- Codecontrole, deel 1 (ADR 0089, geen migratie): een andere repository koppelen laat taken met een gesprek, afbeelding of PR staan; een externe bron met een nieuw adres vraagt een nieuw token; logtekst van een applicatie staat in een ticket als onbetrouwbare gegevens gemarkeerd (het ticket start wel meteen op akkoord); GitHub-taken sluiten alleen op GitHub; wachtende wijzigingen in Lijstjes blijven bij hun gebruiker; uitloggen stopt push op dat apparaat; een account met rol recepten kan `get-skill` gebruiken; phpseclib en commonmark bijgewerkt. Niet getest: push op een echte iPhone.
- Huispagina: de camera blijft staan als je een apparaat in het huis zelf aantikt; kiezen uit de lijst brengt je er nog wel heen. Geen flikkerende vlakken meer bij trap, wandbekleding, kastdeuren en buurhuizen. Een plank met een kabelgat bestaat uit delen die samen aan één muur hangen.
- Huispagina, daglicht in de kamers (ADR 0087, geen migratie): een open verdieping krijgt overdag licht door de ramen (`scene/windows.ts`), en het huis houdt zijn hele schaduw als het dak of een muur wegschuift. Wit is overdag wit en 's avonds warm. Tapijt, verf en de stof van een bureaustoel hebben structuur; dunne deuren van kasten hebben een naad en een fijne ronde rand. Niet getest: snelheid op een echte iPhone en iPad.
- Huispagina, rondlopen vervallen (ADR 0086, geen migratie): de knop Rondlopen en alles wat alleen daarvoor diende zijn weg uit `/huis`, op verzoek van de eigenaar, ook de plafonds en de gestuukte wangen van de dakkapel, die alleen op ooghoogte te zien waren. Van bovenaf verandert er niets.
- Huispagina, dakkapel (geen migratie): heeft de zolderwand in de dakkapel zelf een raam, dan is dat het enige (`model/dormer.ts`); het dak tekent alleen de betimmering eromheen. Voorheen stonden er twee kozijnen achter elkaar.
- Huispagina, zolder van binnen (geen migratie): een dakkapel heeft nu een eigen binnenkant, gestuukt tot aan het schuine plafond, en de buitenwangen blijven boven het dak. Wanden onder een schuin dak zijn uit één stuk (geen naden in het licht), kozijnen in een buitenmuur zijn aan de binnenkant door de kamer verlicht, en van binnen kijk je helder door het glas. Nieuw in het huisbestand: vorm `office-chair`, materialen `forest` en `anthracite`; pas zetten als deze versie draait. Niet getest: echte iPhone en iPad.
- Huisbestand: de server neemt nu ook 600 spullen per verdieping aan (`PlainData::MAX_ITEMS`), net als de pagina (`schema.ts`). Gordijnen en jaloezieën gaan op werkdagen open op de tijd in `curtains.workdays` (`model/curtains.ts`), in het weekend bij zonsopkomst. Een gebogen buis (`tube`) heeft dichte uiteinden en vloeiende bochten, en de omvormer heeft zijn echte vorm. Geen migratie. De server kent `curtains` pas sinds de PR erna (`HouseFile::rules()`).
- Huispagina, filmisch beeld (ADR 0085, geen migratie): eigen nabewerking in `scene/finish.ts`, buurhuizen blijven heel en de camera gaat eroverheen, de aangebouwde buurwoning is weg in de doorsnede, vier seizoenen met blad dat tot het voorjaar blijft liggen, en jaloezieën en gordijnen die de zon volgen. Het huisbestand kent nu 600 spullen per verdieping, 160 spullen en 120 planten in de tuin, `clinkers`, `iron`, `radiator`, `tube`, `pillow`, `duvet`, `curtain`, `paths`, `litter`, `bloom` en `cars` (auto van wie nu thuis is); pas zetten als deze versie draait. Niet getest: snelheid op een echte iPhone en iPad, Safari.
- Lijstjes blijft staand in de telefoon-app (geen migratie): bij een gekantelde telefoon draait `frontend/src/pwa/upright.ts` het scherm met CSS terug, omdat iOS `orientation` in het manifest negeert. Alleen Lijstjes, niet op tablets. Het toetsenbord van iOS draait wel mee. Niet getest: echte iPhone. Meegenomen: de lijst zonder 3D op `/huis` was 's ochtends breder dan een telefoon door de uurverwachting, waardoor e2e op elke PR rood werd.
- Handmatige update deed niets vlak na een release (aanvulling ADR 0047, geen migratie): de versie stond al in Instellingen → Versie terwijl de images nog werden gebouwd. `release.yml` maakt de release nu als pre-release; `images.yml` maakt hem "latest" zodra de images op te halen zijn. Het blok Updaten zegt niet meer "Je draait al de nieuwste versie" als er een nieuwere versie bekend is. De limiet op de knop is 6 per minuut in plaats van 5 per 10 minuten.
- Huispagina, materialen voor de eerste verdieping (geen migratie): het huisbestand kent nu `lacquer`, `navy`, `moss`, `sage`, `taupe`, `lime`, `jungle`, `tiles-wall` en `tiles-blue`. De kopse kant van een buitenmuur krijgt het materiaal van de buitenkant (`scene/house.ts`). Een huisbestand met deze materialen pas zetten als deze versie draait: een oudere pagina keurt onbekende materialen af. Niet getest: echte iPhone en iPad.
- Huispagina, naam bij de buitenlamp (geen migratie): een apparaat buiten heeft bij het gesloten huis altijd een naam met de stand (`marks.ts`), behalve in de stroomweergave en de doorsnede. De naam verdwijnt als de muur ertussen staat (`isBehind()` in `scene/devices.ts`). Niet getest: echte iPhone en iPad.
- Huispagina, stap 9 deel 2b (geen migratie): camera en avondlicht. Een verdieping opent op de kamers onder de volgende verdieping (`mainRooms()`), een gekozen apparaat krijgt 1,5 m eromheen in beeld en de camera gaat daarbij nooit verder weg. Zelf gedraaid blijft staan bij een ander paneel. Een open verdieping heeft 's avonds eigen zacht licht (`MODEL_LIGHT` in `scene/parts.ts`). Stroomlijnen komen pas als het huis getekend is. Een open pagina neemt een nieuw huisbestand (`house_at` in `GET /api/house/devices`) en een nieuwe versie zelf over (`useFresh.ts`), na 20 s zonder aanraking. Niet getest: echte iPhone en iPad.
- Huispagina, stap 9 deel 2a (geen migratie): bediening met vingers in `scene/touch.ts`. Eén vinger houdt de richting vast waarin hij begon (draaien of kantelen), twee vingers houden de vloer eronder vast. Er wordt gedraaid om het midden van het beeld, en een gebaar mag op een naam beginnen. De muis blijft bij OrbitControls. Het huisbestand kent nu 400 spullen per verdieping en 120 in de tuin, `panes`, `panels` en `handle` op een deur, de vormen `steel-table`, `steel-chair`, `folding-chair`, `blinds`, `dome` en `bowl`, en materialen als `wallpaper`, `marble` en `zebrano`. Niet getest: echte iPhone en iPad.
- Huispagina, stap 9 deel 1 (geen migratie): `/huis` opent rustig. Weer en energie zijn knoppen in plaats van open panelen; onder de titel staat één regel met wat aandacht vraagt, de grootste verbruiker en de lampen die aan zijn (`model/summary.ts`), en die regel is weg als er niets te melden is. Het paneel van een kamer of apparaat staat aan de rand in plaats van over de kamer, een iPad rechtop krijgt het uitschuifblad van de telefoon, en Indelen staat op de telefoon onder Uitleg. Niet getest: echte iPhone en iPad, Safari. Het huisbestand kent nu 240 spullen per verdieping, de vormen `chesterfield` en `antique-table`, de materialen `cognac` en `mahogany`, `leaf` op een glazen deur, en `spots` die een stekker volgen; twee wandschakelaars op 4,5 cm van elkaar worden één dubbele. Deel 2 (camera en licht) volgt.
- Huispagina, herstel na stap 8: op een telefoon verdween het huis zodra het stilstond, omdat de bewaarde tekening (`scene/still.ts`) niet gekopieerd kon worden (verschillende formaten). Nu één vast formaat, met een e2e-test op fouten van WebGL. Niet getest: echte iPhone en iPad, Safari.
- Huispagina, stap 8 (ADR 0084, geen migratie): `/huis` opent met het laatste beeld van dit apparaat in plaats van "Huis bouwen", en een telefoon tekent bij stilstand alleen nog wat beweegt. Nieuw: knop Doorsnede (alle verdiepingen open van opzij), spotjes als licht met dimstand, rustiger avondbeeld, en een omgeving met echte planten, schuttingen, kozijnen en seizoenen. Beeld en licht staan alleen op het apparaat en gaan weg bij uitloggen. Niet getest: snelheid op een echte iPhone en iPad, Safari. Nog te doen na akkoord: de nieuwe omgeving in het huisbestand zetten en de pagina als startscherm in Home Assistant.
- Huispagina, stap 7 (ADR 0083, geen migratie): buurhuizen op `/huis` blijven altijd staan; staan ze in de weg of is een verdieping open, dan zijn ze laag afgesneden met een dichte vloer. Alleen bomen vervagen nog. Het huisbestand kent dakkapellen bij buren, spullen die aan een muur hangen (`hangs`) en de materialen `paint`, `paint-low`, `leather` en `rug`. Niet getest: snelheid op een echte iPhone en iPad, Safari. Nog te doen na akkoord: het nieuwe huisbestand zetten en de pagina als startscherm in Home Assistant.
- Huispagina, stap 6 van 6 (ADR 0082, geen migratie): omgeving, echte zon en maan, het weer in beeld en een tijdschuif op `/huis`. Een ander uur of andere dag toont het weer, de lampen en de gemiddelde stroom van toen (`GET /api/house/day`, alleen eigenaar) of de verwachting; bedienen kan alleen live. `house:listen` legt elke dag vast, ook als niemand kijkt. Niet getest: snelheid op een echte iPhone en iPad, Safari, thermostaat en apparaten met bevestiging op een echte Home Assistant. Nog te doen na akkoord: de pagina als startscherm in Home Assistant.
- Huispagina, stap 5 van 6 (ADR 0081, migratie 0055, MCP-server 1.22.0): apparaten bedienen vanaf `/huis` (`POST /api/house/commands`, uitgevoerd door `house:listen`) en de bewerkmodus "Indelen" (`PUT /api/house/layout/{item}`) voor plek, hoogte, draaiing, verbergen en stroomlijnen; alleen eigenaar. De server bepaalt per apparaat of schakelen direct mag, bevestiging vraagt of niet kan. Het huisbestand wijzigen kan ook via `get-house-file` en `update-house-file`. Verder: spotjes, doorzichtige dakramen, een lijn per blok zonnepanelen, en een test tegen flikkerende vlakken. Niet getest: schakelen op een echte Home Assistant, echte iPhone en iPad, Safari. Volgende stap (omgeving, weer in beeld, tijdschuif, prestaties) wacht op akkoord.
- Huispagina, stap 4 van 6 (ADR 0080, migratie 0054): `/huis` toont meubels, apparaten met live toestand, stroomlijnen, panelen met verbruik en kosten per dag, week, maand en jaar, en het weer. De lijst met apparaten, ruimtes en energierollen komt elke minuut live uit Home Assistant (`GET /api/house/devices`, `/states`, `/history`, alleen eigenaar); de precieze plek staat als `places` in het huisbestand. Alleen lezen. De servercontrole van het huisbestand kent sinds de eerste herstelversie ook `places` en `unmeasured`. Niet getest: ophalen bij een echte Home Assistant via de achtergronddienst, echte iPhone en iPad, Safari. 
- Pushmeldingen per soort en vaste tabbalk (ADR 0079, migratie 0053): bij Meer → Account en meldingen kiest elke gebruiker per soort (`GET /api/pwa/push`, `PUT /api/pwa/push/topics`); lijstjes staan standaard uit. In de telefoon-app scrolt alleen nog `.app-scroll`, niet de pagina, tegen losrakende balken op iOS. Niet getest: echte iPhone.
- Huispagina, stap 3 van 6 (ADR 0078, migratie 0052): `/huis` toont het lege huis in 3D (Three.js) uit een versleuteld huisbestand dat de eigenaar kiest in Instellingen → Koppelingen → Home Assistant (`GET`/`PUT`/`DELETE /api/house/model`, alleen eigenaar). Verdiepingen openen, muren zakken, kamer tikken voor de maten, lijst als 3D niet werkt, `/huis/voorbeeld` met een verzonnen huis. Zon en avondlicht zijn nog vast. Niet getest: snelheid en aanraking op een echte iPhone en iPad, Safari. Volgende stap (apparaten, stroom, weer) wacht op akkoord.
- Huispagina, stap 2 van 6 (ADR 0077, migratie 0051): testpagina `/huis` voor in een iframe van Home Assistant, met eigen login en één live waarde. Koppeling (adres, versleuteld token, sensor) in Instellingen → Koppelingen → Home Assistant; alleen dat adres mag `/huis` insluiten, via `forward_auth` in Caddy. `house:listen` draait naast de scheduler en leest alleen als de pagina open is. Alleen eigenaar. Niet getest: echte Home Assistant, echte iPhone en iPad. Volgende stappen (3D-huis, apparaten, bediening) wachten op akkoord per stap.
- Tester per project (TAK-0358, ADR 0076, migratie 0050, MCP-server 1.21.1): de eigenaar vinkt bij Instellingen → Gebruikers per project aan dat een lid tester is. Een tester krijgt push en mail van elke melding op "te testen" in dat project en mag die goedkeuren of afkeuren, ook die van de eigenaar. Melder en eigenaar houden dat recht; bouwers en de AI-koppeling krijgen het nooit.
- Overzicht met knoppen en Lijstjes op de pc (ADR 0075, geen migratie): `/` toont een knop per onderdeel met een regel cijfers (`GET /api/dashboard` geeft alleen nog tellingen); actieve projecten en laatste ideeën staan niet meer op het startscherm. `/lijstjes` toont de lijstschermen van de telefoon-app in een paneel naast alle lijstjes, op dezelfde lokale kopie en wachtrij. Recepten en Wijnkelder openen de telefoon-app in de browser. Alleen eigenaar. Niet gedaan: eigen pc-schermen voor Recepten en Wijnkelder, Lijstjes op de pc voor leden.
- Status "Te testen" met akkoord van de melder (TAK-0347, ADR 0074, migratie 0048, MCP-server 1.21.0): een bouwer zet een melding met `set-request-status` op `testing` met `test_instructions` en `test_url`; de melder krijgt push en mail en geeft in het dashboard of de telefoon-app "Akkoord" of "Niet goed" (reden verplicht, terug naar akkoord met prioriteit hoog). Alleen de ingelogde melder of de eigenaar, nooit via de AI-koppeling. Goedgekeurd blijft staan als "wacht op release" tot een bouwer `done` zet; opnieuw bouwen of opnieuw aanbieden wist het akkoord. Niet gedaan: apart overzicht "Te testen" (staat onder de chip "Wacht op jou").
- Recepten en wijnen per account (ADR 0069, migratie 0044, MCP-server 1.19.0): `recipes.user_id` en `wines.user_id`, bestaande rijen naar de eigenaar; global scope `OwnedByUser` filtert elke query op de ingelogde gebruiker (ook de eigenaar ziet alleen het zijne, andermans id is een 404). Rol `recipes` krijgt eigen recepten (aanmaken, archiveren), eigen wijnkelder en een eigen MCP-koppeling met alleen recept- en wijntools. Delen tussen accounts is er niet (model laat het open). Backendtests alleen in CI.
- Wijn toevoegen in de app (ADR 0070, geen migratie): `POST /api/wines` met foto-upload of link, `POST /api/wines/{wine}/photo` voor een foto bij een bestaande wijn, scherm `/wijn/nieuw`, ook voor het receptenaccount. Smaakprofiel blijft werk van Claude. Backendtests alleen in CI.
- Smaakquiz (ADR 0068, migratie 0043): acht vragen over eten en drinken, vaste regels, antwoorden in `wine_quiz`, `GET`/`PUT /api/wines/quiz`, startprofiel `quiz` in het smaakprofiel en `get-taste-profile`. Onderdeel "Recepten" heet "Keuken" in de onderbalk. Backendtests alleen in CI.
- Wijnkelder toont de geschatte waarde (prijs per fles maal flessen, zonder wijnen zonder prijs; "geschat" als Claude de prijs schatte) bovenaan en per wijn. Alleen frontend, geen migratie.
- Wijnfoto's en zoeken (ADR 0067, migratie 0042): `image_url` op `create-wine`/`update-wine`, de queue-worker bewaart een schone kopie in `wine_images` (zelfde fetcher als receptfoto's), `GET /api/wines/{wine}/image`; miniatuur in de lijst en foto op de wijn. Knop "Zoek online" op wijn en recept, koppen selecteerbaar. Claude moet de foto's voor de 68 geïmporteerde wijnen nog zoeken. Backendtests alleen in CI.
- Wijnkelder-scherm gesplitst (ADR 0066, geen migratie): tabbladen "In de kelder" (flessen over, standaard) en "Gedronken en gescande wijnen" (0 flessen), met de soortfilter per tabblad. Alleen frontend.
- Wijnkelder (ADR 0066, migratie 0041, MCP-server 1.17.0): wijnen met smaakprofiel door Claude (zes kenmerken 1 tot 5, bronnen, "geschat"), flessen aftellen, oordeel lekker/gaat wel/niet lekker en "Mijn smaak" in gewone woorden (voorlopig onder 8 wijnen, niets onder 3). Matching met `WineMatcher` (vaste regels, geen model) op een `pairing` per recept: "Wijn erbij" op een recept en "Past bij" op een wijn. Schermen onder Recepten in /pwa, alleen eigenaar. MCP: 8 nieuwe tools en skill `wijn-toevoegen`. Niet gedaan: etiket herkennen in de app, wijn toevoegen in de app, Vandaag-kaart, uploadknop Vivino. Backendtests alleen in CI.
- App-rechten per gebruiker (ADR 0065, geen migratie): in het gebruikerspaneel van een lid (Instellingen → Gebruikers) per onderdeel van de telefoon-app Volgt rol / Aan / Uit, opgeslagen onder `users` in `app_settings` `pwa`. Wint van de rollenlijst, niet van de hoofd- of onderdeelschakelaar; afgedwongen in `PwaSettings::allows`. `GET|PUT /api/pwa/users/{user}/rights` (alleen eigenaar, wachtwoordbevestiging, logboek). Alleen leden. Backendtests alleen in CI.
- Recept handmatig aanmaken (ADR 0064, geen migratie): knop "+ Nieuw recept" op het tabblad Recepten opent een wizard in vier stappen (Basis, Ingrediënten, Stappen, Foto) in de telefoon-app. `POST /api/recipes` hergebruikt `RecipeInput` en `RecipeWriter` van `create-recipe`; foto als upload (telefoon verkleint naar max 1600 px, server hercodeert, direct bewaard) of als https-link (queue-worker). Alleen eigenaar; receptenaccount en leden krijgen 403. Stapillustraties kiezen kan niet (standaardicoon); bewerken blijft via MCP. Backendtests alleen in CI.
- Receptfoto-oorzaak (ADR 0061, aanvulling 2, migratie 0040): Guzzle 8 weigerde `CURLOPT_PROGRESSFUNCTION` in de curl-optie (`InvalidArgumentException` bij elk verzoek); de groottelimiet gebruikt nu Guzzle's `progress`-optie. Onverwachte fouten worden direct een `image_error` met bericht (300 tekens, links weg), zonder herpoging; migratie wist de oude `job:`-fouten eenmalig zodat de sweep ze opnieuw doet. Echte download is niet getest (geen toegang tot Unsplash vanuit de sandbox), alleen via CI met Http::fake. Backendtests alleen in CI.
- Foto-download vangnet (ADR 0061, aanvulling, geen migratie): `FetchRecipeImageJob::failed()` zet bij elke uitzondering een `image_error` (`download` of `job:<klasse>`) en logt; `recipes:fetch-images` (elke 5 min, scheduler) zet de download opnieuw klaar voor recepten die nog wachten (unieke taak per recept en link). Eerste oorzaak van de 15 "pending" recepten is niet bewezen: na de deploy toont `get-recipe` de echte foutcode als het weer misgaat. Backendtests alleen in CI.
- Naar lijstje (ADR 0063, geen migratie): Instellingen → Koppelingen → Boodschappenlijst (adres + versleuteld token); onderblad "Naar lijstje" op de receptpagina stuurt de aangevinkte ingrediënten in de gekozen hoeveelheid naar een lijst van de lijstenapp (zout/olie/"naar smaak" standaard uit). De queue-worker doet de aanroep (app heeft geen egress), de app pollt het resultaat. Alleen eigenaar. Risico: staat de poort van de lijstenapp ook via een tunnel open, blokkeer dan `/api/integration/` daar. Backendtests alleen in CI.
- Recepten-account (ADR 0062, migratie 0039): nieuwe rol `recipes` in Instellingen → Gebruikers. Ziet in de telefoon-app alleen Recepten (en Push voor kooktimers), kan koken maar niet archiveren; geen projecten, meldingen, desktop-schermen (alleen eigen account) of MCP. Server dwingt af via `RestrictMembers::RECIPES_ALLOWED` en een vaste scope in `PwaSettings`. Tweestaps blijft verplicht. Backendtests alleen in CI.
- Verplichte foto bij recept (ADR 0061, migratie 0038, MCP-server 1.16.0): `create-recipe` eist `image_url` (https); de queue-worker haalt hem op met SSRF-controle (alleen publieke https-adressen, IP vastgezet, max 5 MB, hercodering) en bewaart hem in `recipe_images`; de receptpagina toont de foto bovenaan. Bestaande recepten krijgen een foto zodra Claude `update-recipe` met `image_url` aanroept. Backendtests alleen in CI.
- App, takenbord per project (geen ADR, geen migratie): compacte lijst met samenvattingsregel en voortgangsbalk; tik opent een blad met de volledige tekst per sectie, status en "Melding bekijken"; statuskeuze per kaart vervangen door die in het blad. Lokaal alleen frontendtests, type-check en lint; niet op een echte telefoon bekeken.
- Kooksessie blijft open (ADR 0060, geen migratie): stap, hoeveelheid en timers worden op het toestel bewaard; balk "Je kookt nog" bovenaan de app leidt terug naar de stap; kruisje of "Klaar" stopt de sessie en annuleert de pushes. Ingrediënten per stap vallen terug op naamsvermelding in de staptekst voor recepten zonder `step`. Alleen frontendtests lokaal.
- Kookmodus toont de ingrediënten van de stap (ADR 0059, migratie 0037, MCP-server 1.15.0): kaart "Nodig voor deze stap" met geschaalde hoeveelheden en "Nodig: …" bij Straks; MCP-veld `step` per ingrediëntregel, skill `recept-maken` bijgewerkt. Bestaande recepten hebben nog geen `step` tot ze via `update-recipe` worden bijgewerkt. Backendtests alleen in CI.
- Push als een kooktimer afloopt (ADR 0058, geen migratie): de kookmodus meldt start, pauze en reset van een stap-timer aan de server (`/api/recipes/timers`); die plant een vertraagde job die via Web Push "Timer klaar" stuurt, ook met de app dicht. Annuleren gaat via een token in de cache. Niet gedaan: iOS Live Activity (kan niet in een PWA). Lokaal alleen de frontendtests gedraaid; backendtests via CI.
- Projectstatus volgt activiteit (ADR 0056, migratie 0035, PR volgt): elk uur `projects:auto-status`; actief bij een wijziging in 14 dagen (project, taak, commit of PR), gepauzeerd bij stilte, klaar en gearchiveerd blijven; zelf gekozen status zet `status_auto` uit (formulier "Automatisch", MCP `status_auto`). Actieve projecten met taken tonen "N open" i.p.v. een percentage. Niet gedaan: de 14 dagen instelbaar maken. Let op: de eerste run zet handmatig actieve projecten zonder activiteit op Gepauzeerd.
- MCP-server 1.14.1: `tools/list` pagineerde op 15 en clients die de cursor niet volgen misten tools (o.a. de recepttools); paginagrootte nu 50, test bewaakt dat alle tools op één pagina passen. Geen migratie.
- Receptentracker (ADR 0054, migratie 0033, MCP-server 1.14.0): recepten per kookapparaat en sauzen in `recipes`, `recipe_ingredients` en `recipe_steps`; Claude schrijft via `create-recipe` en `update-recipe`, de PWA (onderdeel `recipes`, standaard alleen eigenaar) toont tegels per apparaat, een receptpagina met hoeveelheidsschuif (ingrediënten en tijden schalen mee) en een kookmodus met stand 1 tot 9, timers, "klaar als" en een kaart "Straks" met de volgende stap. Stap-illustraties zijn SVG's die Claude tekent en de server zuivert (`SvgSanitizer`). Niet gedaan: recepten bewerken of toevoegen vanuit de app (alleen via MCP), foto's (geen beeld-API), terugzetten uit het archief. Maxima van de standen voor inductie, gas en elektrisch zijn onbekend; alleen keramisch is "van 9". Lokaal niet visueel gecontroleerd op een echte telefoon.
- Takenbord: kaartje toont de volledige taakomschrijving weer (CSS-afkapping op 3 regels weg); opslag via MCP `add-task` en UI was ongewijzigd. Geen migratie.
## Gedaan

- App: lange teksten (projectbeschrijving, melding, open vraag, reacties) worden ingekort met "Meer lezen"; taakbeschrijving twee regels (Daniël 2026-12-19).
- App voor op de telefoon (ADR 0053, migratie 0032, PR volgt): `/pwa` met eigen manifest, iconen, iOS-startafbeeldingen en service worker (scope `/pwa/`); schermen Start, Projecten (takenbord per status), Meldingen (antwoorden), Vastleggen (alleen mobiel) en Meer, zwevende tabbalk, offline laatst bekeken gegevens zonder wachtrij voor schrijven, stille updates. Instellingen → App: hoofdschakelaar en per onderdeel aan/uit plus rollen, door de server afgedwongen met `X-Pwa-Part`. Web Push met eigen RFC 8291-versleuteling (gecontroleerd tegen de RFC-testvector) en VAPID, abonnement per toestel onder Meer; knop "App-uitnodiging mailen" per gebruiker. Niet gedaan: pushbericht bij andere gebeurtenissen dan open vraag en nieuwe melding; eigen scherm voor het kiezen van een optie bij een open vraag (blijft desktop). **Actie Daniël:** na de update de app openen op `/pwa/`, in Instellingen → App controleren of alles aan staat, op iPhone via Delen op het beginscherm zetten en dan push aanzetten onder Meer.

- Repo-context voor MCP, deel 1 (ADR 0052, migratie 0030): de queue bewaart per project een snapshot van de gekoppelde repo (paden, modulekaart, `docs/FEATURES.md`/`STAND.md`/README/CLAUDE.md, ADR-titels) in `project_repo_snapshots`, ververst na elke GitHub-activiteitsronde als de boom veranderd is. 
- Repo-context voor MCP, deel 2 (ADR 0052, MCP-server 1.12.0, geen migratie): tools `get-repo-context` en `search-repo` (eigenaar en bouwers, eigen projecten) lezen die snapshot; `add-task` en `create-request` geven `possible_existing` terug met bestaande features die op de titel lijken (melders alleen regels uit `docs/FEATURES.md`). 
- Repo-context verbeterd (ADR 0052-aanvulling, migratie 0031, MCP-server 1.13.0): geen limiet van 80 featurebestanden meer (grens 500 en 300 KB), `truncated` met reden en melding wanneer er iets wordt weggelaten (ook in het projectpaneel onder "Context voor Claude"), `get-repo-context` geeft een index (naam en een zin per feature), en tools, instructies, skills en `/pr-afronden` sturen aan op `search-repo` vóór plannen en bouwen. Paneel niet visueel gecontroleerd op 375 px (alleen tekstregels in de bestaande kaart).
- Repo-context voor MCP, deel 3 (ADR 0052, geen migratie): `docs/features/` heeft een bestand per bestaande feature (geen gedeelde lijst, dus geen merge conflicts; de snapshot leest bij een aanwezige map alleen die bestanden); de skills `melding-bouwen` en `melding-maken` zeggen "eerst kijken wat er al is" en wat te doen met `possible_existing`; `/pr-afronden` vraagt de regel bij te werken. Niet gedaan: CI-waarschuwing bij nieuwe route zonder FEATURES-regel (later, alleen als het veroudert).
- MCP in het Engels (ADR 0051): tools, instructies, skills en uitvoer van `/mcp` zijn Engels onder locale `en`; skills laten Claude meldingen en taken in het Engels schrijven terwijl de gebruiker Nederlands praat. Statussen in uitvoer: accepted/question/building/pr_open/done/rejected. CLAUDE.md-bestanden Engels. MCP-server 1.11.0, geen migratie.
- Versie nu controleren (ADR 0050): knop "Controleer op nieuwe versie" onder Instellingen → Versie zet de controle direct klaar en toont het nieuwe antwoord zodra de worker klaar is; geen migratie.
- Maillog (ADR 0049, migratie 0029): Instellingen → Maillog toont per verstuurde of mislukte mail tijd, ontvanger, onderwerp, foutmelding en link naar de melding; alleen eigenaar, 90 dagen bewaard (`mail:prune-log`). Niets op het meldingscherm.
- Mails in de stijl van het dashboard (`MailLayout`: kaart, oranje knop, donkere stand, tabelopmaak met inline CSS voor Outlook); geldt voor open-vraagmail, beveiligingsmelding en testmail.
- Hulptekst Meldingen volgt de Microsoft 365-koppeling (`reply_by_mail` in `GET /api/account/notifications`, ADR 0045); menu Instellingen noemt bij Koppelingen alle kaarten.
- GitHub App-installatietokens: limiet 500 → 4096 tekens (GitHub gaat naar ~520); anders zou de koppeling na die wijziging breken.
- Versienummers in plaats van commitnummers (ADR 0047): `:master` wordt gezet door de releasetag; Instellingen → Versie toont `v<versie>`.
- 0002 tagt de draaiende images als terugvalversie vóór de update (niet erna): geen "No such image ... niet als prev taggen" meer bij een opgeschoonde oude image.
- Open-vraagmail: tekst volgt de Microsoft 365-koppeling (ADR 0045): met actieve koppeling staat er dat antwoorden per mail kan, anders blijft "alleen in het dashboard".
- Microsoft 365-koppeling: Exchange-fouten tonen de echte reden uit `error.details` (ADR 0045); "bestaat al" wordt ook daaruit herkend.
- Updaten vanuit de app (ADR 0046, PR volgt): knop Nu updaten onder Instellingen → Versie (alleen eigenaar, wachtwoordbevestiging, audit). De app schrijft alleen `update/request/request.json`; `dashboard-update@<stack>.path` start servertaak 0002, die voortgang in `update/status/run.json` meldt (app leest alleen), migreert, herstart en bij falen terugrolt. Geen Docker-socket in de container, geen migratie. **Actie Daniël (eenmalig):** servertaak 0003 met de SHA van de merge-commit, daarna werkt de knop.
- Microsoft 365-koppeling in de app + antwoorden per mail (ADR 0045, migratie 0027): inloggen met een code maakt de Entra-app, het gedeelde postvak en de beperking tot dat postvak (RBAC for Applications, bewezen met een controle); mail gaat vanaf dat postvak (`GRAPH_*` blijft terugval) en een antwoord van het inlogadres van een eigenaar of lid wordt een reactie bij de melding (`mail:poll`, DMARC of intern verplicht). **Actie Daniël:** in Instellingen → Koppelingen → Microsoft 365 verbinden (twee inlogs als Global admin).
- Mail bij open vraag (ADR 0044): melder én eigenaar krijgen een mail met link, per gebruiker aan/uit (`users.notify_questions`, migratie 0026). Alleen mail; WhatsApp afgewezen (betaald).
- Mail volgt de geverifieerde Microsoft 365-koppeling: staat `MAIL_MAILER` op `log`, dan gaat mail toch via `graph` (`DefaultMailManager`). Voorheen bleef elke mail (ook open vraag naar Justin) in het containerlog.
- Migratie 0028 mailt eenmalig opnieuw voor meldingen die nog op "vraag open" staan (reactie niet naar degene die de vraag opende). Mails van eerder opgeloste vragen zijn niet te herstellen.
- Instellingen → Versie (ADR 0044): geïnstalleerde versie (app en MCP-server) naast de nieuwste beschikbare, met "update beschikbaar"; queue vergelijkt elk kwartier met de laatste GitHub Release (of kop van master bij een master-build); geen migratie.
- Skills-terugval (ADR 0043-aanvulling): tool `get-skill` voor clients die skills over MCP niet laden (o.a. cloudsessies); MCP-server 1.9.0, geen migratie.
- Bouwer pakt melding ook op vanuit "vraag open" (set-request-status "in bouw", atomair; dubbele claim = "Al opgepakt") en koppelt PR vanuit "vraag open"/"in bouw" (link-pr → "PR open"); MCP-server 1.10.0, geen migratie.
- Skills over MCP (ADR 0043): `melding-maken`, `melding-bouwen` en `reactie-schrijven` komen via `skills/list` automatisch bij de client, per rol; MCP-server 1.8.0, geen migratie. Tasks en file uploads bewust niet.
- Markdown-weergave in meldingen, reacties, open vragen en taakkaarten (ADR 0042): eigen veilige parser, geen HTML.
- `master` als default branch.
- P0.1 Basissetup (PR 1): Laravel 13-API (`backend/`), Vue 3-SPA (`frontend/`), PostgreSQL in tests,
  PHPStan level max, Pint, ESLint strict, CI en Claude code/security review.
- Fase 1-opzet en pakketplan goedgekeurd op 2026-12-06 (inclusief afwijkingen en keuzes).
- P0.2 CI-uitbreiding (PR 2): coverage-drempel 80% (backend en frontend), gitleaks, Trivy + SBOM, CodeQL, Dependabot;
  Claude-reviews op het abonnementstoken (ADR 0004).
- P0.5 Frontend-fundament (PR 3): API-client met Zod-validatie en Sanctum-CSRF (`frontend/src/api/`),
  Playwright e2e/layout (1440 en 375 px)/axe met eigen workflow `e2e.yml`, layout-shell volgens ontwerp C
  ("Bord per status", ADR 0007) met zelfgehoste IBM Plex Sans.
- P0.4 Claude Code-inrichting (PR 4): vangrails, hooks, skills, subagents, check `guards`.
- Graphify (code-graph voor Claude-sessies): SessionStart-hook `.claude/hooks/graphify-start.sh`, vaste versie, overgeslagen in CI; niet in het product. Gebruik aangescherpt (PR 103): subagents `map`/`callers` en skills gebruiken `graphify` als eerste stap, PostToolUse-verversing, melding als graaf ontbreekt. Zoek-hint (PreToolUse `graphify-guard.sh`, blokkeert nooit) en `graphify section` uit installatiescript b4bba04 (PR 104). Eigen installatiescript `scripts/graphify-install.sh` (+ `.ps1`): zet de hooks van deze repo terug en voegt settings, `.gitignore` en `CLAUDE.md` toe; een herrun is idempotent.
- Claude-reviews ook op Dependabot-PR's (PR 12); `TRUSTED_PROXIES='*'` werkt als wildcard (PR 15).
- P0.3 Release (PR 11): fragmenten in `changes/`, check `version-must-increase`, tags + GitHub Releases (ADR 0006).
  Dependabot gegroepeerd per ecosysteem. Actie Daniël: ruleset-JSON opnieuw importeren (version-must-increase, guards, e2e).
- P0.7 Docker en deploy (PR 13, ADR 0005): images `basisproject-app` (PHP 8.5-FPM) en `basisproject-web` (Caddy + SPA) op GHCR
  via workflow `images` (rooktest + Trivy vóór taggen), compose-stack met twee DB-rollen, servertaken 0001-0003 met
  systemd-timer, tunneltoken als geheim. Go-live-afvinklijst in `docs/GO-LIVE.md`; eerste installatie volgens `ops/README.md`.
  Actie Daniël: `images` als verplichte check in de ruleset (`docs/GITHUB-INSTELLINGEN.md`).
- Installatie vanaf de Proxmox-host (servertaken 0008/0009): één script richt apps01 in en hergebruikt de bestaande
  cloudflared-container (`TUNNEL_MODE=shared`, ADR 0005-aanvulling). Draait die met host-netwerk, dan kan op verzoek
  `--loopback` (web alleen op 127.0.0.1). Die uitzondering op "geen hostpoorten" kies je pas bij de installatie, als 0009 erom vraagt.
- P0.6 Auth en beveiliging (PR 19, ADR 0009): Fortify headless onder `/api/auth` (inloggen, TOTP-2FA met herstelcodes,
  wachtwoord wijzigen met HIBP), rate limits met lockout in het audit log, sessies versleuteld/Secure/strict, andere sessies
  vervallen na wachtwoordwijziging, noodrem `auth:revoke-sessions` / `auth:reset-2fa`, domein `Audit`, Nederlandse teksten,
  `docs/beveiliging/ASVS-L2.md`. Check `images` in de ruleset-JSON: **actie Daniël: ruleset opnieuw importeren**.
- 2FA verplicht op alle API-routes, `two_factor_enabled` in `/api/me` (PR 24).
- SPA inloggen en 2FA (PR 23, ADR 0011): `/inloggen` (ontwerp A, door Claude gekozen bij afwezigheid Daniël; canvas LoginA-C),
  `/beveiliging` (verplichte 2FA-instelling met QR en herstelcodes, wachtwoord wijzigen), uitloggen, router-guard
  (routes standaard privé). Vervolg: verlopen sessie en 403 `two_factor_required` sturen de SPA naar inloggen/beveiliging.
- Audit-aanvullingen (PR 25): mislukte wachtwoordbevestiging gelogd, `audit_log` append-only voor rol `app` (migratie 0006).
- P0.8 Back-ups en bewaking (PR 22, ADR 0010): restic naar off-site repository, dagelijkse back-up, wekelijkse
  automatische hersteltest, gezondheidscheck elke 10 min met ping-dienst per stack, `docs/INCIDENT.md`, sleutelbeleid.
  **Actie Daniël:** afvinklijst "Back-ups en bewaking" in `ops/README.md`.
- Mail via Microsoft Graph (PR 27, ADR 0012): mailer `graph` via de databasewachtrij, beveiligingsmail na elke wijziging
  van inloggegevens, `mail:test`. **Actie Daniël:** app-registratie in Entra ID (ops/README.md). P0 hiermee afgerond.
- Eigenaar-account en full-stack e2e (audit M0-07): `auth:create-owner` (registratie staat uit, dit is de enige weg naar
  binnen; weigert als er al een account is). De rooktest in `images` doorloopt nu via Caddy: account aanmaken, inloggen met
  CSRF en Secure-cookies, 2FA instellen (QR-geheim, TOTP), uitloggen, inloggen met 2FA-challenge.
  Open punt: de `app`-container heeft geen egress, dus de HIBP-controle bij wachtwoord wijzigen faalt open (gelogd als fout).
- PHP-SAST (audit M0-06): workflow `semgrep` met de open PHP- en Laravel-regels op een vaste commit; sessiecookie altijd
  host-only. **Actie Daniël:** ruleset-JSON opnieuw importeren (check `semgrep`).
- Dreigingsmodel (PR 30): STRIDE per vertrouwensgrens in `docs/beveiliging/DREIGINGSMODEL.md` (audit M0-02).
- Host beveiligen (servertaak 0007, audit M0-03): automatische updates, SSH alleen met sleutels, NTP, controle op open
  poorten. **Actie Daniël:** afvinklijst "Host beveiligen" in `ops/README.md` (incl. Proxmox-firewall).

- Ops-vervolg (review PR 32/33): 0006 meldt `reboot-required` en test de paden 'niet leesbaar'; 0007 controleert het pakket
  unattended-upgrades, wacht kort op NTP-synchronisatie en heeft een terugdraairegel die ook bij socket-activatie klopt.
- M0 Audit fundament: 14 bevindingen in Excel (buiten de publieke repo). Opgevolgd in PR 30-35: dreigingsmodel, Access-JWT,
  bewaking, Dependabot voor Docker, host beveiligen, Semgrep en full-stack e2e. Ruleset-checks `images` en `semgrep` verplicht (Daniël).
- P1 Projecten, deel 1: API (migratie 0007, ADR 0014) en SPA-client met Zod.
- P1 Projecten, deel 2: schermen. `/projecten` is het bord per status (ontwerp C) en voorlopig het startscherm (`/` verwijst
  ernaar tot P3 Dashboard). Aanmaken en bewerken in een zijpaneel als child-route (`/projecten/nieuw`, `/projecten/:id`),
  ontwerp "Bewerken A", door Claude gekozen bij afwezigheid Daniël (canvas BewerkenA-C, herzienbaar). Archiveren met
  ongedaan maken, archief met terugzetten. Het oude overzicht met API-status is weg. Layoutcheck: formuliervelden met een
  lange waarde tellen niet meer als afgekapt.
- Vervolg op reviews (PR 31, 36, 39): uitgeschakelde Access-controle in productie wordt gelogd (0006 alarmeert),
  prioriteitsvolgorde uit één bron (`ProjectPriority::rank()`), aparte `RestoreProjectController`, `archived` alleen 0/1,
  422-tests voor gedeeltelijke updates; paneel zonder race bij snel wisselen, live region altijd aanwezig.
  Bewust niet gedaan: unittest voor `--password-stdin` (STDIN niet te injecteren; de rooktest in `images` dekt het pad).
- P2 Ideeën (migratie 0008, ADR 0015): API met code `IDE-0001`, status Nieuw/Uitwerken/Geparkeerd/Omgezet,
  archiveren, en omzetten naar een project in één transactie (idee blijft gekoppeld, tweede keer is 409).
  Scherm `/ideeen` volgens ontwerp "Ideeën A" (door Claude gekozen bij afwezigheid Daniël, canvas IdeeenA-C):
  snel vastleggen, lijst met statusfilter, zijpaneel met omzetten, archief. Menu-item Ideeën. Idea gebruikt Project
  alleen via de service `ProjectLinks` (aanmaken, samenvattingen in één query).
  Bekende beperking: lijsten (projecten en ideeën) stoppen stil bij 500 regels; P4 (zoeken, paginering) lost dat op.
- Ops voor GitHub-sync (P1d): optioneel geheim `github_token` (leeg = sync uit) voor `queue`
  (`GITHUB_TOKEN_FILE`, entrypoint zet om naar `GITHUB_TOKEN`), plaatshouder via 0001/0002, afvinklijst fine-grained token in `ops/README.md`.
- Frontend-restpunten (PR 43): verwachte 401 herkend ongeacht querystring/slash/dot-segmenten; na een 403
  `two_factor_required` haalt de SPA de gebruiker opnieuw op (`resyncSession`, met generatieteller tegen verouderde
  antwoorden; verlopen sessie tijdens de resync gaat naar inloggen). Layoutcontrole: absolute/fixed boxen ontsnappen aan
  knippende containers zoals in de browser, en `text-overflow: ellipsis` stelt alleen vrij als de ellips echt verschijnt.
- P3a Startscherm "Vandaag" (ontwerp A, keuze Daniël): `/` toont begroeting, aantallen per status en actieve projecten
  (`ProjectCard`); `GET /api/dashboard` in domein `Dashboard` via `ProjectOverview` (geen models van andere domeinen,
  `docs/ARCHITECTUUR.md`). "Overzicht" vóór "Projecten" in de navigatie.
- P3b Startscherm: blok "Laatste ideeën" (5 open ideeën, zonder gearchiveerde en omgezette) met snelle invoer
  (`QuickCapture` hergebruikt) via `IdeaOverview`; bordvolgorde op één plek (`Project::inBoardOrder`). P3 hiermee af.

- Dependabot slaat PHP-minors en -majors over (PR 42): Daniël blijft op PHP 8.5 (aanvulling ADR 0008), herbeoordelen voorjaar 2027.
- P1b/P1c/P1d Taken, prompt en GitHub (migraties 0009-0010, ADR 0016-0017): taken per project in het zijpaneel,
  voortgang volgt uit afgerond/totaal, knop "Prompt genereren" (Markdown naar het klembord), GitHub-repository per
  project met issues als taken (pull elke 5 minuten via de queue, "Nu synchroniseren"). **Actie Daniël:**
  fine-grained token (Issues read, Metadata read) als `secrets/github_token` (afvinklijst in `ops/README.md`).

- Externe bronnen (migratie 0011, ADR 0018): generiek domein `ExternalSource` met spiegel per bron, pull-sync
  elke 5 minuten via de queue, schrijven met If-Match en conflictstatus, API onder `/api/external-sources`. Getest met
  twee nepbronnen. Schermen (ontwerp A, keuze Daniël): menu "Bronnen" met een kaart per bron, per collectie een tabel
  met zoeken en paginering, zijpaneel met formulier uit `/meta`, status van wijzigingen (opnieuw proberen of verwerpen)
  en Excel-export (eigen .xlsx-schrijver, geen dependency). **Actie Daniël:** per bron een geheimenmap op de server
  (afvinklijst in `ops/README.md`).

- P5 MCP-koppeling, deel 1 (migratie 0012, ADR 0019): `/mcp` met zeven tools (lezen: projecten, één project met taken,
  ideeën; schrijven: taak toevoegen/afvinken, project bijwerken, idee vastleggen), elke schrijfactie in het auditlog.
  De app is OAuth-server (Passport via `laravel/mcp`, dynamische registratie alleen voor claude.ai/claude.com).
  Toestemmingsscherm `/koppelen` achter Access, login en 2FA. Alleen de machinepaden staan buiten Access. De app maakt de
  tokensleutel bij de eerste start zelf aan in het storage-volume (geen host-geheim, geen servertaak). Diensten `ProjectWork` en `IdeaCapture` gedeeld met de SPA.
  **Actie Daniël:** Bypass in Cloudflare Access en de connector in claude.ai (`ops/README.md`, "MCP-koppeling").

- Koppelingstokens in de app (migratie 0013, ADR 0020): token (en Cloudflare Access-servicetoken) van een externe bron
  in het zijpaneel van de bron invullen, vervangen, testen en verwijderen, na wachtwoordbevestiging. Versleuteld in
  `external_source_credentials`, nooit terug naar de browser, auditlog zonder waarde; opslaan start een synchronisatie
  als test. Het geheim-bestand blijft terugval; `secret_ref` is niet meer verplicht. 

- GitHub als GitHub App (migratie 0014, ADR 0021): menu "Koppelingen", app aanmaken via de manifest-flow, repo's kiezen
  op GitHub; elke gekozen repo wordt een project (bestaand project met dezelfde repo wordt gekoppeld, zelf weggegooid
  komt niet terug). Installatietokens via JWT in de queue, geheimen versleuteld in `github_apps`. CSP `form-action`
  staat github.com toe. Het token-bestand blijft terugval.

- P5 deel 2, live artifacts (geen migratie, ADR 0023): leestool `activity-overview` (laatste N dagen: per project
  afgeronde en nieuwe taken, laatste activiteit, stilstand na 14 dagen, nieuwe ideeën, totalen) met gestructureerd
  antwoord. Een artifact op claude.ai roept hem live aan via de bestaande connector; voorbeeld: weekoverzicht in
  Daniëls claude.ai-account. Dienst `ProjectActivity` (domein Project) en `IdeaOverview::createdSince`.

- Zoeken en tags (migratie 0016, ADR 0024): zoekveld in de kopbalk (sneltoets `/`) over projecten, taken en ideeën
  met PostgreSQL-trigrammen (tikfouten, codes als `PRJ-0003`), pagina `/zoeken` met archief en tagfilter. Tags op
  projecten en ideeën (typen in het zijpaneel), filter op bord en ideeënlijst, beheren op `/tags`. MCP-tool `search`.
- GitHub-activiteit per project (migratie 0015, ADR 0022, ontwerp B): badges op de kaart (CI, open PR's, live versie =
  laatste release + commits erna) en blok "Activiteit op GitHub" in het zijpaneel (5 commits, open PR's). Ophalen elke
  10 minuten in de queue; onderdeel zonder recht = "geen toegang". De app vraagt nu ook Contents, Pull requests en
  Actions (lezen); Koppelingen → GitHub toont ontbrekende rechten met knoppen naar GitHub en "Opnieuw controleren".
  **Actie Daniël:** de nieuwe rechten accepteren via Koppelingen → GitHub.
- Aparte sectie Instellingen (geen migratie, ADR 0025): `/instellingen` met eigen zijmenu (Koppelingen, Bronnen beheren,
  Tags, AI-koppeling met clients bekijken en intrekken, Account en beveiliging); hoofdmenu Overzicht, Projecten, Ideeën, Bronnen (alleen gegevens), Instellingen. Oude adressen
  blijven werken via redirects.
- Gebruikers en rechten per project (migratie 0017, ADR 0026): rollen eigenaar, lid en bouwer, tabel `project_members`,
  deny-by-default-middleware `RestrictMembers` (ook op `/mcp`). Instellingen → Gebruikers:
  toevoegen met eenmalige uitnodigingslink (48 uur), projecten kiezen, blokkeren, 2FA resetten. Volgt: Access-schakelaar,
  meldingen met bouwertools via MCP.
- Access-schakelaar (migratie 0018, ADR 0026): Cloudflare Access-controle aan/uit onder Account en beveiliging, opslag in
  `app_settings`, weer aanzetten alleen via Access. **Actie Daniël:** eerst in de app uitzetten, dan de Access-app in
  Cloudflare weghalen.
- Meldingen via MCP (migratie 0019, ADR 0028): bugs en wensen per project (code TAK-0001) met reacties, statussen
  akkoord → in bouw → PR open → klaar/afgewezen, schermafbeeldingen en mockup-opties (A, B, C), opnieuw opgeslagen met gd.
  Tools per rol: lid `create-request`, `list-open-requests`, `get-request`, `comment-request`; bouwer de leestools plus
  `set-request-status`, `link-pr`, `add-attachment`; eigenaar alles. Leden en bouwers koppelen hun eigen connector.
  Vervolg: leden en bouwers kunnen hun eigen koppeling nog niet
  zien of intrekken (alleen via blokkeren of wachtwoord wijzigen).
- Scherm Meldingen (geen migratie, ADR 0029): `/meldingen` als inbox met "Wacht op jou" bovenaan en het gesprek ernaast,
  opties groot met "Kies deze optie", reageren, zelf melden (met schermafbeeldingen). Lid en eigenaar; de eigenaar wijst af
  of zet terug op akkoord. API `/api/reports` op dezelfde service als de MCP-tools.
- MCP-tool `create-project` (geen migratie, aanvulling ADR 0019): de eigenaar kan via Claude een project aanmaken,
  met dezelfde regels als de SPA (`ProjectWork::create`). Audit `mcp.project_created`.
- Herstel MCP en GitHub (geen migratie, aanvullingen ADR 0019 en 0022): projecten op naam of reponaam in alle
  MCP-tools, "niet gevonden" noemt de projecten van de gebruiker; live versie uit `config.yaml`/`package.json` als een
  repo geen releases heeft; "Prompt genereren" toont de prompt altijd en heeft een tweede kopieermethode.
- Ingelogd blijven en eigen favicon (geen migratie, ADR 0030): vinkje "Ingelogd blijven" bij inloggen (alleen met
  bevestigde 2FA, 30 dagen, verschuift niet, `AUTH_REMEMBER_MINUTES`). Knop "Overal elders uitloggen" onder Account en
  beveiliging trekt de cookie op alle apparaten in en sluit de andere sessies; MCP-koppelingen blijven bewust geldig.
  Eigen icoon (oranje tegel met kolommen en vonk) in plaats van het Vue-favicon. Vervolg: één `EndSessions`-klasse voor
  deze route en de noodrem, eigen LoginRequest die `remember` valideert.
- Takenbord per project (migratie 0020, ADR 0031): sinds PR 77 op de projectpagina `/projecten/:id` (zie hieronder), elke
  taak een eigen kaartje met kopje en optionele toelichting. Status per taak los van het project (Te doen, Bezig, Wacht,
  Klaar), weergave per status of per sectie, slepen tussen kolommen, secties met eenmalige omzetting van voorvoegsels
  ("woning:"). Projectkaart toont "n bezig". Leden lezen en voegen toe. MCP `add-task` met sectie, toelichting en status.
  Status van een bestaande taak via MCP: `set-task-status` (zie meldingen als kaartje). Mobiele weergave: zie hieronder.
- Mobiele weergave (geen migratie, ADR 0032): onder 720 px zit het hoofdmenu achter een knop "Menu: <scherm>" (sluit
  met Escape, focus terug op de knop); onder 1024 px is een open zijpaneel het hele scherm en brengt sluiten je terug op
  dezelfde plek in de lijst (`main.css`, `router/scroll.ts`). Het takenbord toont op de telefoon één kolom tegelijk met
  knoppen (titel + aantal, begint op Bezig of Te doen, een nieuwe sectie komt in beeld; PR 72). Het projectbord met
  kolommen is met PR 77 vervangen door rijen.
- Bouwtokens en gebruikers verwijderen (PR 73, migratie 0021, ADR 0034): de eigenaar maakt in Koppelingen → Bouwtokens een
  token voor een gebruiker met rol bouwer. Het token begint met `dhb_`; alleen de hash wordt opgeslagen. Het is één keer
  zichtbaar, samen met een `.mcp.json`-blok. Het werkt als Bearer op `/mcp` naast OAuth en vraagt geen 2FA. Je ziet
  "laatst gebruikt" en kunt optioneel een vervaldatum zetten. Blokkeren, 2FA resetten en verwijderen trekken het token
  in. Een gebruiker verwijderen werkt zacht: sessies, koppelingen en lidmaatschappen gaan weg, de naam blijft in logboek
  en meldingen. De eigenaar kan niet verwijderd worden. Sanctum negeert Bearer-tokens. Vervolg: bij het aanmaken onder
  de rijlock ook rol, blokkering en verwijdering controleren.
- Meldingen als kaartje (migratie 0022, ADR 0033): elke melding is een taak op het bord van zijn project, status volgt de
  melding; openen toont het gesprek naast het bord (`/projecten/:id/melding/:reportId`). Blok "Open vraag aan …"
  met vraagsteller, "via Claude" (`report_comments.via`) en antwoordveld; inbox toont "Wacht op jou/melder". MCP
  `set-task-status` (open taak op todo/doing/waiting; afronden en heropenen blijft `set-task-done`).
- Melding bij open vraag (geen migratie, ADR 0035): teller bij Meldingen in het menu (aantal "wacht op jou", `GET
  /api/reports/waiting`) en een mail aan de melder ongeveer een minuut na "vraag open", met de vraag en een link naar het
  kaartje. Een bouwer zet "in bouw" of "PR open" terug naar "akkoord" met een verplichte reden (bijvoorbeeld PR gesloten
  zonder merge); de reden staat in de statusregel van het gesprek.
- Projectenoverzicht en projectpagina (PR 77, geen migratie, ADR 0036): `/projecten` toont één rij per project met
  status, versie, aantallen te doen/bezig/wacht, open meldingen, "wacht op jou" en de drie belangrijkste open taken
  (`GET /api/projects/summaries`, vast aantal queries). Een rij opent `/projecten/:id` met het takenbord op de volle
  breedte; bewerken (`/bewerken`) en een melding (`/melding/:reportId`) openen als paneel ernaast. Het projectbord met
  kolommen is weg; oude `/taken`-adressen sturen door, nieuwe mails linken naar `/melding/`. Vervolg: querytest
  strenger (`assertSame`), optioneel `project`-filter op de summaries als het aantal projecten groeit.
- Taken voor bouwers via MCP (PR 79, migratie 0023, ADR 0037, MCP-server 1.6.0): een bouwer pakt gewone taken van het
  bord op met `list-tasks`, `get-task`, `set-task-status`, `comment-task` en `link-task-pr`, alleen binnen zijn eigen
  actieve projecten. Kaartjes van meldingen vallen erbuiten. Per taak een gesprek (`project_task_comments`, max 300) en
  een gekoppelde PR; de eigenaar ziet "n reacties"/"PR #n" op het kaartje en antwoordt in de geopende taak. Vervolg
  (niet urgent): SPA meldt nog niet dat reacties boven de 100 ontbreken.
- Eén Claude-review per PR (PR 80, ADR 0038): na een geslaagde review zet de workflow `claude-review-ok` /
  `claude-security-ok` en slaan latere pushes Claude over; alleen na een blokkerende bevinding reviewt de volgende push
  opnieuw. De code review meldt alleen blokkerende problemen, geen nitpicks. Label weghalen = opnieuw reviewen.
- Afgeronde taken archiveren (migratie 0024, ADR 0039): Klaar toont de laatste vijf kaartjes, de rest ingeklapt. Een
  taak gaat 24 uur na afronden vanzelf naar het archief (`tasks:archive-done`, elk uur); "Archiveren" per kaartje en
  "Afgeronde archiveren" doen het meteen; "Archief" toont ze met "Terugzetten". Heropenen haalt een taak terug.
  Bord, `get-project` en `list-tasks` laten het archief weg; voortgang telt het mee; het maximum van 500 niet.
- Knop "Prompt genereren" weggehaald (geen migratie, aanvulling ADR 0016): overbodig sinds de MCP-koppeling.
- Volledige meldingen en schermafbeeldingen (migratie 0025, ADR 0040, MCP-server 1.7.0): de invulregels staan in de
  instructies van de koppeling en in `create-request`, met een argument per vraag (waar, rol, huidige/gewenste situatie,
  klaar als, wat er niet bij hoort, prioriteit en waarom, plus de vragen per bug of wens). Ontbreekt er iets, dan maakt
  de tool niets aan en noemt hij wat nog gevraagd moet worden. Minstens één schermafbeelding met beschrijving (of een
  reden). Melders zetten later schermafbeeldingen bij hun melding (`add-request-attachment`, in het dashboard
  "Bestand kiezen" of Ctrl+V) en passen hun melding aan met `update-request`; de status blijft staan. Afbeeldingen blijven
  privé in het dashboard.
- Reactie van de eigenaar op een vraag van de bouwer telt als antwoord (geen migratie, ADR 0041): de melding gaat terug naar akkoord en de open vraag verdwijnt (`open_question.owner_answers`). Het meldingnummer en de sluitknop van een geopende melding zijn weer zichtbaar op de telefoon (`.panel-head` i.p.v. `.head`).
- CI overslaan bij alleen documentwijzigingen (geen migratie, ADR 0044): PR's die alleen `*.md` in de root, `docs/**` en `changes/**` wijzigen slaan test, coverage, typecheck, lint, build, e2e, images, trivy, semgrep en codeql over (job `changes`); overgeslagen jobs tellen als geslaagd voor de ruleset.
- Meldingen en taken in één tabel (ADR 0055, migratie 0034, stap 1): een melding is nu een rij in `project_tasks` met dezelfde id; `reports` is weg, elke taak heeft een TAK-nummer, `report_id` is een berekende kolom. Geen zichtbare wijziging. Stap 2 (gewone taken met status, gesprek en schermafbeeldingen, scherm Taken met filters, MCP-aliassen) volgt in dezelfde thread.
- Elke taak is een melding (ADR 0057, migratie 0036, MCP-server 1.15.0, stap 2): `project_tasks.status` voor alle taken (bord en meldingstatus lopen gelijk), gesprek van taken verhuisd naar `report_comments` (`project_task_comments` weg), `body` samengevoegd in `description` (10000 tekens). Scherm Meldingen heet Taken (`/taken`, oude paden sturen door) met chips Alles, Wacht op jou, Van melders en Klaar over alle projecten; dezelfde chips boven elk bord; elk kaartje opent hetzelfde paneel met code en status. MCP: `comment-task` en `link-task-pr` zijn aliassen van `comment-request` en `link-pr`; `list-tasks` en `get-task` tonen alle taken. App (PWA): Meldingen heet Taken. Niet gedaan: schermafbeeldingen toevoegen aan een taak vanuit het bord zelf (kan in het paneel); `list-open-requests` toont ook gewone taken. **Let op:** de migratie is niet terug te draaien.
- Statusmonitor (ADR 0071, migratie 0045, `docs/health-contract.md`): elk kwartier een controle van beveiligde health-API's (contract v1, urgente logs worden tickets op het projectbord, één ticket per probleem) en van gewone URL's op een verwachte statuscode; mail naar instelbare adressen per monitor, push naar eigenaar en projectleden, uptime over 24 uur en 7 dagen. Desktop: menu Status met zijpaneel (alleen eigenaar beheert, token versleuteld na wachtwoordbevestiging); telefoon-app: scherm Status voor alle monitors van projecten waar je rechten op hebt. Meerdere monitors per project. Handwerk: per applicatie een health-API laten bouwen met de prompt, daarna monitor toevoegen en token plakken.
- Statusmonitor vervolg (ADR 0072, migratie 0046): monitor dempen voor onderhoud (1/4/24 uur, geen tickets en meldingen), certificaatcontrole voor https-adressen (ticket en melding vanaf 14 dagen), tegel Status op het startscherm, MCP-tool `list-monitors` (alleen eigenaar, serverversie 1.20.0).
- Dependabot-PR's krijgen automatisch auto-merge (`dependabot-automerge.yml`): beveiligingsupdates (label `security`) altijd, de rest alleen minor/patch; de ruleset beslist, majors en de actions-groep blijven handwerk. Docker- en compose-majors hebben eigen groepen (`docker-major`, `compose-major`). Trigger is `pull_request`, want GitHub blokkeert `pull_request_target` in publieke repo's; Dependabot zet het label `security` alleen als het in de repo bestaat (aangemaakt 2026-12-22). Actie Daniël: Dependabot-secret `RELEASE_TOKEN` toevoegen (zie `docs/GITHUB-INSTELLINGEN.md`).
- Lijstjes in het dashboard, stap 1 backend (ADR 0073, migratie 0047, TAK-0321): domein `Lists` met lijsten, items, winkels, sjablonen, productcatalogus en suggesties in Postgres; idempotente offline schrijfwachtrij `POST /api/lists/sync` (afwijking op ADR 0053, alleen voor lijstjes); delen per lijst (onderdeel `lists` van de app, ook voor lid- en receptenaccount); "Naar lijstje" zonder aparte app (`POST /api/lists/{list}/ingredients`, zelfde regels en matcher als de add-on); herhaalbare import `php artisan lists:import export.json`; afgevinkte items na 24 uur weg (`lists:prune`). Stap 2 (zelfde PR): tab Lijstjes in `/pwa` met offline wachtrij (`frontend/src/pwa/lists`: weergave = basiskopie + wachtrij, sync elke 15 s en bij focus, alleen herladen als de app verborgen is) en push-verversing van de offline kopie. De add-on en `/api/shopping-list` blijven ongemoeid tot de omschakeling. Import ook via de app (Instellingen → Koppelingen → Boodschappenlijst, bestand kiezen; `POST /api/lists/import`, alleen eigenaar), zodat er geen artisan nodig is. De knop "Importeren uit de lijstenapp" haalt alles zelf op bij de add-on (`GET /api/integration/v1/export`, add-on 0.15.0), dus ook geen exportscript op de server (`POST /api/shopping-list/import`). Import gedraaid door Daniël (2026-12-22). Stap 3a: "Naar lijstje" in `ShoppingSheet` zet de ingrediënten nu op de lijsten van het dashboard (`POST /api/lists/{list}/ingredients`) in plaats van op de oude lijstenapp. Alle lijstjes van de eigenaar standaard delen met gekozen mensen (`PUT /api/lists/sharing`, `DefaultSharing`, geen migratie). Stap 3b: de koppeling `/api/shopping-list`, alle importroutes en `lists:import` zijn verwijderd; migratie 0049 wist het opgeslagen adres en token. De add-on is op 2026-12-22 uit Home Assistant verwijderd (na een back-up). Nog niet gedaan: de tunnelroute naar de add-on weghalen.
- Taggen in reacties (ADR 0088, geen migratie, MCP-server 1.23.0): `@naam` in een reactie op een taak stuurt die persoon een push (soort "Getagd") en een mail met de reactie en een link. Het reactieveld biedt na `@` de namen aan van wie bij het project mag, op de pc en in de telefoon-app. Niet gedaan: taggen in de beschrijving van een taak.

## Volgende

| Pakket | Thread | Stand |
|---|---|---|
| P4 en verder | volgens pakketplan | coördinator plant in |

P0 staat volledig vóór de eerste feature (P1 Projecten).
