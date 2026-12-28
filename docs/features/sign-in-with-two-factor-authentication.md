# Sign-in with two-factor authentication

own login, mandatory TOTP, stay signed in.

Where: `backend/app/Domains/Auth`, `backend/app/Domains/Account`, `frontend/src/views/LoginView.vue`, `SecurityView.vue`
ADR: 0009, 0011, 0030, 0090, 0108

Codes: at most 5 a minute and 20 an hour per account; the hour limit also mails the account.

New passwords: `NewPassword` (12 to 72 characters, not in `common-passwords.txt`). Limits count IPv6 per /64 (`App\Support\ClientNetwork`); 50 wrong passwords an hour for one account mail that account and never block it.
A sign-in that waits for its code ends when the account changes (`EndStaleSignIn`).
Typed text in a report or reply survives an expired session in that tab (`frontend/src/composables/useKeptDraft.ts`).
