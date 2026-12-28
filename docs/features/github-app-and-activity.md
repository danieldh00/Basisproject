# GitHub App and activity

issues as tasks, commits, open pull requests, CI state and live version per project, read by the queue.

Where: `backend/app/Domains/Github`, `backend/app/Domains/Project`, `frontend/src/views/KoppelingenView.vue`
ADR: 0017, 0021, 0022, 0089

An issue task is closed, reopened and renamed on GitHub only. When the repository of a project changes, issue tasks somebody worked on (comment, image, linked PR) stay as ordinary tasks (`GithubTaskRelease`); bare copies go.

The import follows a repository that was renamed on GitHub only while the project still has the old name; a repository the owner chose since then stays.
