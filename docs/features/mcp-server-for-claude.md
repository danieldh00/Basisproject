# MCP server for Claude

the `/mcp` endpoint with its own OAuth and builder tokens; tools for projects, tasks, ideas, reports, week overview, skills, repository context and the owner's house file; texts in English.

Where: `backend/app/Domains/Mcp`, `backend/resources/mcp-skills`, `frontend/src/views/McpClientsView.vue`, `ConnectView.vue`
The tool `get-skill` is there for every role, recipes accounts included; it only shows the skills of that role.

The server instructions stay short, because clients cut off a long text; details belong in the tool descriptions and the skills.

A client that was connected once stays registered for half a year after its last token (`mcp:prune-clients`), so connecting again only needs a new consent.

ADR: 0019, 0028, 0037, 0043, 0051, 0052, 0081, 0090, 0094
