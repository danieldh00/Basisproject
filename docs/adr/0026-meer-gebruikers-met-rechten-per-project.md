# ADR 0026: Meer gebruikers met rechten per project

- Status: geaccepteerd (opzet akkoord Daniël 2026-12-07)
- Datum: 2026-12-07
- Wijkt af van: CLAUDE.md "Eén gebruiker, geen multitenancy" en ADR 0001/0002 (één eigenaar)

## Context

Daniël wil anderen laten meewerken aan één project: een compagnon die bugs en wensen meldt, en een eigen Claude die
aan een project bouwt. Die mogen alleen hun eigen projecten zien, en wat ze doen moet per persoon in het logboek
staan en los in te trekken zijn. Er komt geen multitenancy: het blijft één dashboard met één eigenaar.

## Besluit

- **Drie rollen** (`users.role`, CHECK in de database, enum `UserRole`):
  - `owner`: Daniël, ziet en beheert alles. Er is precies één, aangemaakt met `auth:create-owner`.
  - `member` (lid): ziet alleen de projecten die met hem gedeeld zijn, leest en voegt taken toe. Geen ideeën,
    bronnen, instellingen, koppelingen of gebruikersbeheer.
  - `builder` (bouwer): account voor een eigen Claude die bouwt. In de app alleen het eigen account (wachtwoord,
    2FA); het werk loopt via de MCP-koppeling met alleen de bouwertools, binnen de eigen projecten (volgt in de
    meldingen-PR).
- **Rechten per project** in tabel `project_members` (gebruiker × project). De eigenaar heeft geen rijen.
- **Deny by default**: middleware `RestrictMembers` op de hele `api`-groep en op `/mcp` en het OAuth-toestemmingsscherm.
  Een lid of bouwer komt alleen op de routes in een vaste lijst; op een route met `{project}` alleen bij eigen
  projecten (anders 404). Een nieuwe route is dus vanzelf alleen voor de eigenaar. Een test loopt alle API-routes af.
- **MCP voorlopig alleen eigenaar**: tot de tools per gebruiker op projectrechten filteren (meldingen-PR).
- **Uitnodigen** zonder mail vanuit de app: de eigenaar maakt de gebruiker aan en krijgt één keer een link (48 uur,
  eenmalig, eigen password broker `invites`). De gebruiker kiest een wachtwoord en moet daarna TOTP instellen
  (bestaande verplichting, ADR 0007).
- **Intrekken**: blokkeren logt overal uit (sessies, OAuth-tokens) en weigert inloggen; 2FA resetten idem. Alles achter
  wachtwoordbevestiging, met auditregel (`team.*`) op naam van de eigenaar.
- **Geen nieuwe dependency.**

## Gevolgen

- Code mag niet meer aannemen dat de ingelogde gebruiker de eigenaar is: gebruik `isOwner()` of de projectrechten.
- Lijsten van projecten gaan via `Project::visibleTo`.
- De broker `invites` deelt de tabel `password_reset_tokens` (één token per e-mailadres) met de standaardbroker. Dat kan
  nu, want wachtwoordherstel van Fortify staat uit. Gaat dat ooit aan, dan eerst een eigen tabel voor uitnodigingen,
  anders overschrijven resetmail en uitnodiging elkaar en werkt een resettoken als uitnodiging.
- Terugrollen voorbij deze release mag niet zolang er leden of bouwers bestaan. De oude code kent geen `RestrictMembers`
  en geen blokkadecontrole bij inloggen: elk lid- of bouweraccount (ook een geblokkeerd) zou dan alle eigenaarsrechten
  krijgen. Het schema blijft bij een rollback staan, dus dat gat ontstaat meteen. Bij een fout in deze of een latere
  release herstellen we vooruit (nieuwe release). Moet het toch terug, dan eerst alle niet-eigenaars uit de tabel `users`
  verwijderen (servertaak, met back-up vooraf); blokkeren of sessies intrekken is niet genoeg.
- Cloudflare Access verdwijnt voor het dashboard (aparte PR, eigen ADR); dan zijn wachtwoord + TOTP de enige poort.
