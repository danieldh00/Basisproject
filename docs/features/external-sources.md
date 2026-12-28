# External sources

other apps with an admin API shown and edited in the dashboard (tables, side panel, export).

Where: `backend/app/Domains/ExternalSource`, `frontend/src/views/SourcesView.vue`, `SourceCollectionView.vue`
ADR: 0018, 0020, 0089

A new address drops the mirror and the stored token. Coupling a token file on the server to an address (`secret_ref`) needs a recent password confirmation, like setting a token.

JSON fields keep their shape from source to form and back (`FieldValues`, `RecordData`). A save sends only touched fields. After a conflict the panel shows what the owner filled in and can send it anyway; deleting a record asks first.
