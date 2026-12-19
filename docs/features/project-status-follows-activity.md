# Project status follows activity

Active/paused status is set hourly from the last 14 days of activity (project edit, task change, GitHub commit or pull request); a status set by hand switches it off.

Where: `backend/app/Domains/Project/ProjectAutoStatus.php`, `Console/AutoProjectStatusCommand.php`, `frontend/src/components/projects/ProjectForm.vue`, `showsProgress()` in `frontend/src/api/projects.ts`
ADR: 0056
