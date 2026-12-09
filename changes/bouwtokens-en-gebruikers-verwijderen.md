---
bump: minor
---

Bouwtokens: onder Instellingen → Koppelingen → Bouwtokens maak je voor een bouwer
een token aan waarmee zijn eigen Claude, zoals een geplande taak, via de AI-koppeling werkt zonder in te loggen. Je
ziet het token één keer, met een kopieerbare MCP-configuratie; daarna alleen de laatste vier tekens en wanneer het
voor het laatst gebruikt is. Het blijft werken tot je het intrekt (een vervaldatum is optioneel) en alles wat de bouwer
doet staat onder zijn eigen naam in het logboek. Je eigen koppeling in claude.ai verandert niet (ADR 0034).

Gebruikers verwijderen: bij Gebruikers staat nu "Verwijderen". Sessies, AI-koppelingen en bouwtokens stoppen meteen;
meldingen en het logboek houden de naam. Jezelf verwijderen kan niet.
