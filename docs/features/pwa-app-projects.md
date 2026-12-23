# Mobile app: Projecten

projects and their task board one status at a time as a compact list (title, one plain summary line, a progress bar on top); each row has the status label of the desktop card (such as "goedgekeurd · wacht op release"), who it waits for, section, issue, PR and replies; a tap on a task opens its conversation (Taken) and back returns to the same column and place; only without the Taken part a sheet with the text and the status picker opens; round tick button per row, project description cut with "Meer lezen" (`ClampText.vue`), a bar to add a task above the tab bar.

Where: `frontend/src/pwa/views/ProjectsView.vue`, `frontend/src/pwa/views/ProjectView.vue`, `frontend/src/pwa/taskText.ts`, `frontend/src/pwa/board.ts`, `frontend/src/pwa/components/TaskLabels.vue`
ADR: 0053
