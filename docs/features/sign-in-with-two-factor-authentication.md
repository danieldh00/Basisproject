# Sign-in with two-factor authentication

own login, mandatory TOTP, stay signed in.

Where: `backend/app/Domains/Auth`, `backend/app/Domains/Account`, `frontend/src/views/LoginView.vue`, `SecurityView.vue`
ADR: 0009, 0011, 0030, 0090

Codes: at most 5 a minute and 20 an hour per account; the hour limit also mails the account.
