# Repository snapshot for Claude

Per project the queue keeps the file tree, folder map, feature files (docs/features), key documents and ADR titles of the linked repository; Claude reads an index of it over MCP and searches the details.

Where: `backend/app/Domains/RepoContext`, `backend/app/Domains/Mcp/Tools/GetRepoContextTool.php`, `SearchRepoTool.php`, `frontend/src/components/projects/ProjectActivity.vue`
ADR: 0052
