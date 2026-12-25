---
name: servertaak
description: Record server work as a version-controlled server task with a checklist instead of loose commands. Use for everything that has to happen on the server.
---

# Server task

Claude never runs commands on a server (guardrail `server-commands`). Server work is a script that Daniël runs from a fixed
commit SHA.

1. Create `ops/servertaken/NNNN-<description>.sh` (next free number). The script:
   - starts with `#!/usr/bin/env bash` and `set -euo pipefail`
   - has a header with goal, requirements, expected duration and how to roll back
   - is idempotent: running it twice does no harm
   - checks its assumptions first (right folder, compose project, free disk space) and stops when one fails
   - logs every step readably
2. **No hostnames, IP addresses, user names or secrets** in the script: the repository is public. Read them from the server
   (a file under `/etc/` or environment variables) and document which.
3. Add the task to the checklist in `ops/README.md`: number, goal, commit SHA to run, check afterwards.
4. Put the exact call in the PR, for example:
   `git -C /opt/<project> fetch && git -C /opt/<project> checkout <sha> && ops/servertaken/NNNN-....sh`
