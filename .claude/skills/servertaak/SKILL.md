---
name: servertaak
description: Record server work as a version-controlled server task with a checklist instead of loose commands. Use for everything that has to happen on the server.
---

# Server task

Claude never runs loose commands on a server (guardrail `server-commands`). Server work is a script that runs from a fixed
commit SHA, started by Claude through the gate on the Proxmox host (connector Servertaken) or by Daniël (ADR 0110).

1. Create `ops/servertaken/NNNN-<description>.sh` (next free number). The script:
   - starts with `#!/usr/bin/env bash` and `set -euo pipefail`
   - has a header with goal, requirements, expected duration and how to roll back
   - is idempotent: running it twice does no harm
   - checks its assumptions first (right folder, compose project, free disk space) and stops when one fails
   - logs every step readably
2. **No hostnames, IP addresses, user names or secrets** in the script: the repository is public. Read them from the server
   (a file under `/etc/` or environment variables) and document which.
3. Add it to `ops/servertaken.sh`: an id `NNN-<description>` in `TASKS`, `open_<id>` that looks at the server and changes
   nothing (0 = open, 1 = done), and `run_<id>` that calls the script. A changed file in `ops/` needs no task of its own:
   `001-ops-bijwerken` notices it.
4. Only when the task deletes nothing and can be undone: a line with the reason in `ops/zonder-akkoord.txt`. Otherwise it waits
   for a yes from Daniël.
5. Extend `ops/servertaken/tests/servertaken.test.sh`, and the tables in `ops/README.md`.
6. After the merge: ask the gate what is open, tell Daniël in plain words what needs his yes, start it, and report how it ended.
