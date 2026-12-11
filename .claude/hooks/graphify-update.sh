#!/usr/bin/env bash
# PostToolUse (Edit|Write|MultiEdit): ververs de code-graph na een wijziging, op de achtergrond en begrensd tot
# één update per 30 s. Doet niets zonder graphify of zonder bestaande graph. Blokkeert nooit.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
command -v graphify >/dev/null 2>&1 || export PATH="$(uv tool dir --bin 2>/dev/null):$PATH"
command -v graphify >/dev/null 2>&1 || exit 0
[ -f graphify-out/graph.json ] || exit 0
stamp=graphify-out/.last-update
if [ -f "$stamp" ] && [ -z "$(find "$stamp" -mmin +0.5 2>/dev/null)" ]; then exit 0; fi
touch "$stamp"
( graphify update . >/dev/null 2>&1 & ) >/dev/null 2>&1
exit 0
