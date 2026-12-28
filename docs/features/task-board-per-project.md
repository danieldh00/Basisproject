# Task board per project

tasks with sections and a status per task (todo, doing, waiting, done), sorting, archive of finished tasks after 24 hours, and the chips Alles, Wacht op jou, Van melders and Klaar above the board.

Where: `backend/app/Domains/Project`, `frontend/src/views/ProjectView.vue`
ADR: 0016, 0031, 0039, 0055, 0057

A form on the board (card, new task, section name) closes only after a successful save and shows its own error otherwise. Every status change reloads the board, so the report status and who has to act follow. Deleting a task asks for confirmation and is written to the audit log (`task.deleted`).
