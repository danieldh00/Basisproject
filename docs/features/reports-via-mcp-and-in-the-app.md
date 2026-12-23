# Reports via MCP and in the app

reporters file bugs and wishes (code TAK-0001) with complete answers and screenshots; the owner and builders reply, change status and link PRs; each report is a card on the project board with an open question shown clearly. Screenshots must be full colour and at least 600 x 300 px (no crops, greyscale or reduced palette); `ReportImage` refuses the rest.

Status `testing` ("te testen"): a builder offers a merged change with test instructions and a link; the reporter gets a push and a mail and answers "Akkoord" or "Niet goed" (reason required) on phone or PC. Only the signed-in reporter, a tester of the project (set per member by the owner) or the owner can approve, never through MCP; testers get the notification for every request of that project. The owner gets it only when the project has no active tester, for their own request or a task nobody filed. MCP returns `approval` (state, approved_by, approved_at); an approved request waits for release until a builder sets `done`. A new build or a new test round clears the approval.

Push and mail about a question or a test are bundled per person (ADR 0091): the first goes out at once, everything in the next two hours follows as one push and one mail with a link per task (`ReportNotices`, `SendReportBundle`, `reports:send-notices` every minute). Answered or judged tasks drop out; a bundle of one is the ordinary mail, so a question can still be answered by mail. Tags, outages, cook timers and security mails are never held back.

Where: `backend/app/Domains/Report` (`Reports` = the one entry for other code, `ReportReader` = lists, one report and images, `ReportStatusChanges` = status rules and the verdict on a test, `ReportThread` = conversation lines, attachments and the open question), `backend/app/Domains/Mcp/Tools/Reports`, `frontend/src/views/TasksView.vue`
ADR: 0028, 0029, 0033, 0035, 0040, 0041, 0057, 0074, 0076
