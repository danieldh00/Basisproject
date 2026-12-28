# Settings

separate section with Koppelingen, Maillog, Versie and MCP clients.

Versie also says when the stack on the server (`ops/compose.yaml`: PostgreSQL, tunnel, mounts) is not the one the installed version was tested with (`AppVersion::stackOutdated()`, field `stack_outdated`): app images install themselves, that file only with server task 0003.

Where: `frontend/src/views/SettingsView.vue`
ADR: 0025
