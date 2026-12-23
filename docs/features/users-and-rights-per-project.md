# Users and rights per project

owner, members and builders by invitation; builder tokens; deleting users. The owner can mark a member as tester per project (`project_members.is_tester`): that member may approve or refuse every request in status `testing` of that project.

Where: `backend/app/Domains/Team`, `frontend/src/views/UsersView.vue`, `InvitationView.vue`
ADR: 0026, 0034, 0076, 0089

Leaving the builder role revokes the account's builder tokens for good.
