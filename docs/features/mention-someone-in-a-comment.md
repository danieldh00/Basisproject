# Mention someone in a comment

Type `@name` in a comment on a task (dashboard, phone app, reply by mail or MCP) to tag the owner or a member of that project: they get a push (own switch) and a mail with the comment and a link. The reply box offers the names after an `@`; tags are highlighted. The first name is enough when it is unique in the project. Builder accounts cannot be tagged.

Where: `backend/app/Domains/Report/ReportMentions.php`, `backend/app/Domains/Report/NotifyMentioned.php`, `frontend/src/components/common/MentionField.vue`, `frontend/src/mentions.ts`
ADR: 0088
