# ADR 0065: App-rechten per gebruiker

- Status: geaccepteerd (Daniël 2026-12-19: optie B, in het gebruikerspaneel)
- Datum: 2026-12-19
- Bouwt voort op: ADR 0053 (app op de telefoon, rechten per onderdeel en rol), ADR 0026 (rollen)

## Context

Instellingen → App koppelt elk onderdeel van de telefoon-app alleen aan rollen (Eigenaar, Leden). Daniël wil ook
per gebruiker kunnen afwijken, bijvoorbeeld één lid dat wel Vastleggen mag of juist geen Meldingen ziet.

## Besluit

- **Per lid, per onderdeel drie keuzes:** Volgt rol (standaard, geen opgeslagen regel), Aan, Uit. Een persoonlijke
  keuze wint van de rollenlijst, maar nooit van de hoofdschakelaar of de schakelaar van het onderdeel zelf.
- **Opslag zonder migratie:** onder `users` in dezelfde `app_settings`-rij `pwa` (gebruiker-id → onderdeel → `allow`|`deny`).
  `PwaSettings::set` (de rollenlijst opslaan) bewaart `users`; het hoofdscherm krijgt `users` niet terug.
- **Afdwingen op één plek:** `PwaSettings::allows` (dus `RequirePwaPart` en `config`, waardoor het onderdeel ook uit de
  app verdwijnt). Data-rechten (projectlidmaatschap) en `RestrictMembers` blijven ongemoeid: een persoonlijke "Aan" opent
  geen route die een lid niet had.
- **Alleen leden.** Eigenaar heeft alles, een bouwer krijgt geen app en een receptenaccount houdt zijn vaste bereik
  (ADR 0062); voor hen geeft de route 404.
- **Route:** `GET|PUT /api/pwa/users/{user}/rights` (`pwa.rights.show|update`), alleen eigenaar, wijzigen met
  wachtwoordbevestiging, logboekregel `pwa.user_rights_changed`. Het antwoord bevat ook wat de rol zelf zegt
  (`role_allows`), voor de hint "Rol: aan/uit" in het paneel.
- **Scherm:** sectie "App-rechten" in het zijpaneel van een lid (Instellingen → Gebruikers), per onderdeel een
  keuzeschakelaar met rolhint.
- Niet gedaan: opruimen van regels van verwijderde gebruikers (ze doen niets en wijzen naar een onbestaand id),
  matrixoverzicht (optie C) en uitzonderingenlijst per onderdeel (optie A).
