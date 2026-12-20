# Recipes and wines per account

recipes and the wine cellar are private per account: the owner and every recipes account (a brother) see and write only their own, in the app and over their own MCP connection.

Where: `backend/app/Support/OwnedByUser.php`, `backend/app/Domains/Recipe/Recipe.php`, `backend/app/Domains/Wine/Wine.php`, `backend/app/Domains/Mcp/McpRoles.php` (`cook()`), `backend/app/Domains/Team/RestrictMembers.php`, `backend/database/migrations/0044_add_user_to_recipes_and_wines.php`
ADR: 0069
