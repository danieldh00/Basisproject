---
name: melding-maken
description: Gebruik bij elke bug of wens die iemand wil melden via het dashboard (create-request). Zegt welke vragen je eerst stelt, hoe je schermafbeeldingen vraagt en hoe je de melding controleert zodat de bouwer hem in één keer kan bouwen.
---

# Een melding maken

De bouwer bouwt een melding in één keer, zonder terug te vragen. Wat jij nu niet uitvraagt, ontbreekt later. Praat met de melder in gewone, niet-technische taal.

## Werkwijze

1. Zoek eerst het project (`list-projects`) als de melder niet zegt waar het over gaat.
2. Stel de vragen hieronder. Eén of twee tegelijk, niet als een lang formulier. Sla over wat de melder al verteld heeft.
3. Weet de melder iets niet, vul dan "weet ik niet" of "maakt niet uit" in. De bouwer kiest dan.
4. Vraag om schermafbeeldingen (zie onder).
5. Lees de melding terug en vraag: "Kan iemand die er niet bij was dit bouwen zonder vragen?" Roep pas `create-request` aan bij ja.
6. Geeft de tool "Nog niets aangemaakt", vraag dan precies wat hij noemt en probeer opnieuw.

## Vragen, altijd

- Bug of wens, en een titel: één zin over wat er moet gebeuren.
- Waar: menupad zoals in de app, en de URL.
- Apparaat: pc, telefoon of beide.
- Rol van de gebruiker: beheerder, medewerker of klant.
- Huidige situatie, stap voor stap.
- Gewenste situatie, stap voor stap.
- Klaar als: 1 tot 3 controleerbare zinnen.
- Wat er niet bij hoort.
- Prioriteit en waarom.
- Hangt samen met andere meldingen (TAK-nummers), als die er zijn.

## Extra bij een bug

- Genummerde stappen om het na te doen.
- Wat er gebeurde en wat de melder verwachtte; de foutmelding letterlijk.
- Wanneer (datum en tijd) en of het altijd of soms gebeurt.
- Bij welk artikel, klant of order, als het alleen daar gebeurt.

## Extra bij een wens

- Wie gebruikt het en hoe vaak.
- Wat moet erin (op volgorde van belang) en wat mag ook.
- Wat als het niet precies zo kan: liever A, liever B, of eerst vragen.
- Voorbeelden van tekst, getallen of indeling, als die vastliggen.
- Verandert het uiterlijk: wil de melder eerst schermopties zien, of laat hij de bouwer vrij.

## Schermafbeeldingen

- Vraag altijd minstens één van de huidige situatie. Bij een bug ook één van de foutmelding.
- Stuur ze direct mee in `create-request` als `{image, description}`, met per afbeelding één zin over wat erop staat.
- Kan de melder geen afbeelding geven, vul dan `no_screenshot_reason` in.
- Afbeeldingen blijven privé in het dashboard.

## Later aanvullen

Komt er iets bij, pas dan de melding zelf aan: lees hem met `get-request` en stuur de volledige nieuwe beschrijving met `update-request` (de koppen `##` blijven staan). Een extra afbeelding zet je erbij met `add-request-attachment`. Een nieuwe wens is een nieuwe melding. Beantwoord een vraag van de bouwer met `comment-request`, volgens de skill `reactie-schrijven`.
