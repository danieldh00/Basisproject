# ADR 0061: Recepten-account (rol die alleen recepten ziet)

- Status: geaccepteerd (Daniël 2026-12-19: "een gebruiker voor in de pwa die alleen de recepten kan zien")
- Datum: 2026-12-19
- Bouwt voort op: ADR 0026 (gebruikers en rechten), ADR 0053 (telefoon-app), ADR 0054 (receptentracker)

## Besluit

- **Nieuwe rol `recipes`** naast eigenaar, lid en bouwer. De eigenaar maakt het account aan in Instellingen → Gebruikers
  (keuze "Recepten", geen projecten) en kan de app-uitnodiging mailen.
- **Vaste scope, niet instelbaar.** `PwaSettings::allows` geeft deze rol alleen de onderdelen Recepten en Push (als de
  module en het onderdeel aanstaan); de rollenlijst per onderdeel in Instellingen → App kent de rol niet. Zo kan een
  verkeerd vinkje er nooit meer van maken.
- **Server dwingt af.** `RestrictMembers::RECIPES_ALLOWED`: eigen account, push, recepten lezen en kooktimers. Al het
  andere is 403 (deny by default). Archiveren blijft eigenaar. Geen toegang tot MCP (`McpRoles::role()` geeft `null`).
- **Desktop:** alleen "Account" (net als een bouwer). Tweestaps blijft verplicht, zoals voor elk account.
- **Migratie 0038:** `users_role_check` uitgebreid met `recipes`.

## Niet gedaan

- "Naar lijstje" (schrijft naar Lijstjes) en bewerken van recepten: later, als Daniël het wil.
- Recepten per gebruiker afschermen: alle recepten zijn voor iedereen met deze rol zichtbaar.
