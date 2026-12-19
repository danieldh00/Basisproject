# Recipes account

a user role that only sees recipes in the mobile app: reads, cooks, timers and push; no projects, reports, archive or MCP.

Where: `backend/app/Domains/Team/RestrictMembers.php` (RECIPES_ALLOWED), `backend/app/Domains/Pwa/PwaSettings.php`, `frontend/src/components/users/UserPanel.vue`
ADR: 0062
