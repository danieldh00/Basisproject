# Features

What the dashboard can do today, one line per feature. Claude reads this file through the MCP tools `get-repo-context`
and `search-repo` (ADR 0052) to see what already exists before planning or building something, so keep it current.

Format: `- **Name**: what it does, in one sentence. Where: <paths>. ADR: <numbers>.` One line per feature, name first.
Add or change the line in the same PR as the feature, together with `docs/STAND.md`.

## Work

- **Projects**: projects with status, priority, progress, code (PRJ-0001), archive and restore, shared with members. Where: `backend/app/Domains/Project`, `frontend/src/views/ProjectsView.vue`, `ProjectView.vue`. ADR: 0014, 0036.
- **Task board per project**: tasks with sections and a status per task (todo, doing, waiting, done), sorting, archive of finished tasks after 24 hours. Where: `backend/app/Domains/Project`, `frontend/src/views/ProjectView.vue`. ADR: 0016, 0031, 0039.
- **Ideas**: loose ideas with code (IDE-0001) that can become a project. Where: `backend/app/Domains/Idea`, `frontend/src/views/IdeasView.vue`. ADR: 0015.
- **Start screen "Vandaag"**: overview of what needs attention today. Where: `backend/app/Domains/Dashboard`, `frontend/src/views/HomeView.vue`.
- **Search and tags**: one search box (shortcut `/`) over projects, tasks and ideas, typo tolerant; tags on projects and ideas with a Tags page. Where: `backend/app/Domains/Search`, `backend/app/Domains/Tag`, `frontend/src/views/SearchView.vue`, `TagsView.vue`. ADR: 0024.

## Reports (bugs and wishes)

- **Reports via MCP and in the app**: reporters file bugs and wishes (code TAK-0001) with complete answers and screenshots; the owner and builders reply, change status and link PRs; each report is a card on the project board with an open question shown clearly. Where: `backend/app/Domains/Report`, `backend/app/Domains/Mcp/Tools/Reports`, `frontend/src/views/ReportsView.vue`. ADR: 0028, 0029, 0033, 0035, 0040, 0041.
- **Mail on open question and answers by mail**: a mail when a builder asks a question; replies to that mail land in the report. Where: `backend/app/Domains/Mail`, `backend/app/Domains/Microsoft`, `frontend/src/views/MailLogView.vue`. ADR: 0012, 0044 (mail bij open vraag), 0045, 0049.

## Connections

- **MCP server for Claude**: the `/mcp` endpoint with its own OAuth and builder tokens; tools for projects, tasks, ideas, reports, week overview, skills and repository context; texts in English. Where: `backend/app/Domains/Mcp`, `backend/resources/mcp-skills`, `frontend/src/views/McpClientsView.vue`, `ConnectView.vue`. ADR: 0019, 0028, 0037, 0043, 0051, 0052.
- **GitHub App and activity**: issues as tasks, commits, open pull requests, CI state and live version per project, read by the queue. Where: `backend/app/Domains/Github`, `backend/app/Domains/Project`, `frontend/src/views/KoppelingenView.vue`. ADR: 0017, 0021, 0022.
- **Repository snapshot for Claude**: per project the file tree, folder map, key documents and ADR titles of the linked repository, kept by the queue. Where: `backend/app/Domains/RepoContext`. ADR: 0052.
- **External sources**: other apps with an admin API shown and edited in the dashboard (tables, side panel, export). Where: `backend/app/Domains/ExternalSource`, `frontend/src/views/SourcesView.vue`, `SourceCollectionView.vue`. ADR: 0018.
- **Microsoft 365 connection**: shared mailbox through Microsoft Graph for sending and receiving mail. Where: `backend/app/Domains/Microsoft`. ADR: 0045.

## Accounts and security

- **Sign-in with two-factor authentication**: own login, mandatory TOTP, stay signed in. Where: `backend/app/Domains/Auth`, `backend/app/Domains/Account`, `frontend/src/views/LoginView.vue`, `SecurityView.vue`. ADR: 0009, 0011, 0030.
- **Users and rights per project**: owner, members and builders by invitation; builder tokens; deleting users. Where: `backend/app/Domains/Team`, `frontend/src/views/UsersView.vue`, `InvitationView.vue`. ADR: 0026, 0034.
- **Cloudflare Access check**: optional check at the origin, switchable in the app. Where: `backend/app/Domains/Access`. ADR: 0013, 0027.
- **Audit log**: sign-in and MCP actions are recorded. Where: `backend/app/Domains/Audit`.

## Settings and operations

- **Settings**: separate section with Koppelingen, Maillog, Versie and MCP clients. Where: `frontend/src/views/SettingsView.vue`. ADR: 0025.
- **Version and update from the app**: installed versus newest version, check now, update button. Where: `backend/app/Domains/Status`, `frontend/src/views/VersionView.vue`. ADR: 0044 (versie in instellingen), 0046, 0047, 0050.
- **Mobile layout**: all screens work on a phone. Where: `frontend/src`. ADR: 0032.
