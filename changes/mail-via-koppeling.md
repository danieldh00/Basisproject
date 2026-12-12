---
bump: patch
---

Mail (bijvoorbeeld bij een open vraag) gaat via Microsoft 365 zodra de koppeling onder Instellingen → Koppelingen is geverifieerd, ook als `MAIL_MAILER` nog op `log` staat. Daarvoor bleef alle mail in het containerlog hangen.
Eenmalig: meldingen die nu nog op "vraag open" staan krijgen alsnog hun gemiste mail (migratie 0028).
