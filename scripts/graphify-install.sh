#!/usr/bin/env bash
# Zet de Graphify-opzet (code-graph voor Claude Code-sessies) in deze repo.
# Eigen kopie: zet de hooks van deze repo terug naar de vastgelegde versie en voegt alleen toe wat in
# .claude/settings.json, .gitignore en CLAUDE.md ontbreekt. Bestaande hooks en instellingen blijven staan.
# Idempotent: een tweede run verandert niets. Gebruik: bash scripts/graphify-install.sh
# Versie wijzigen: pas GRAPHIFY_VERSION hieronder en in de hook hieronder aan (zelfde waarde).
set -euo pipefail

cd "$(git rev-parse --show-toplevel 2>/dev/null)" || { echo "Geen git-repo: $(pwd)" >&2; exit 1; }
mkdir -p .claude/hooks

# 1. Hook-scripts
cat > .claude/hooks/graphify-start.sh <<'HOOK_START'
#!/usr/bin/env bash
# SessionStart: bouwt de code-graph (Graphify) zodat sessies `graphify def|callers|query` kunnen gebruiken.
# Alleen code (tree-sitter, geen model, geen sleutel). Vaste versie; nooit een fout die de sessie blokkeert.
GRAPHIFY_VERSION="0.9.129"
# Nooit in CI (review-jobs hebben geheimen; geen externe installatie naast PR-inhoud).
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  command -v uv >/dev/null 2>&1 || pip install -q "uv==0.11.32" >/dev/null 2>&1 || { echo "Graphify: niet beschikbaar (uv ontbreekt of geen PyPI-toegang); gebruik Grep/Glob."; exit 0; }
  uv tool install -q "graphifyy==${GRAPHIFY_VERSION}" >/dev/null 2>&1 || { echo "Graphify: installatie mislukt (geen PyPI-toegang?); gebruik Grep/Glob."; exit 0; }
  export PATH="$(uv tool dir --bin 2>/dev/null):$PATH"
fi
graphify update . >/dev/null 2>&1 && echo "Graphify: graph klaar in graphify-out/." || echo "Graphify: bouwen mislukt; gebruik Grep/Glob."
exit 0
HOOK_START
chmod +x .claude/hooks/graphify-start.sh
echo "ok  .claude/hooks/graphify-start.sh"

cat > .claude/hooks/graphify-update.sh <<'HOOK_UPDATE'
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
HOOK_UPDATE
chmod +x .claude/hooks/graphify-update.sh
echo "ok  .claude/hooks/graphify-update.sh"

cat > .claude/hooks/graphify-guard.sh <<'HOOK_GUARD'
#!/usr/bin/env bash
# PreToolUse-nudge: wijst Grep/Bash-zoekopdrachten en Read/Glob naar de code-graph (Graphify).
# Argument: `search` (Bash|Grep) of `read` (Read|Glob). Alleen een hint: blokkeert nooit. Stil zonder graph, zonder graphify of in CI.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" 2>/dev/null || exit 0
[ -f graphify-out/graph.json ] || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  export PATH="$(uv tool dir --bin 2>/dev/null):$HOME/.local/bin:$PATH"
  command -v graphify >/dev/null 2>&1 || exit 0
fi
graphify hook-guard "${1:-search}" 2>/dev/null
exit 0
HOOK_GUARD
chmod +x .claude/hooks/graphify-guard.sh
echo "ok  .claude/hooks/graphify-guard.sh"

# 2. settings.json samenvoegen (hooks + permissie); bestaande inhoud blijft staan
SETTINGS=".claude/settings.json"
[ -f "$SETTINGS" ] || echo '{}' > "$SETTINGS"
command -v node >/dev/null 2>&1 || { echo "Node nodig om $SETTINGS samen te voegen." >&2; exit 1; }
node - "$SETTINGS" <<'JS'
const fs = require('fs');
const file = process.argv[2];
const settings = JSON.parse(fs.readFileSync(file, 'utf8') || '{}');
const hook = (name, arg = '') => `bash "$CLAUDE_PROJECT_DIR/.claude/hooks/${name}"${arg ? ` ${arg}` : ''}`;
settings.hooks ??= {};
const has = (event, matcher, command) => (settings.hooks[event] ?? []).some((entry) =>
  entry.matcher === matcher && (entry.hooks ?? []).some((h) => h.command === command));
const add = (event, matcher, command, timeout) => {
  settings.hooks[event] ??= [];
  if (has(event, matcher, command)) return;
  const entry = { type: 'command', command, ...(timeout ? { timeout } : {}) };
  const group = matcher === undefined ? null : settings.hooks[event].find((e) => e.matcher === matcher);
  if (group) group.hooks.push(entry);
  else settings.hooks[event].push({ ...(matcher === undefined ? {} : { matcher }), hooks: [entry] });
};
const addUnmatched = (event, command) => {
  settings.hooks[event] ??= [];
  const present = settings.hooks[event].some((e) => (e.hooks ?? []).some((h) => h.command === command));
  if (!present) settings.hooks[event].push({ hooks: [{ type: 'command', command }] });
};
addUnmatched('SessionStart', hook('graphify-start.sh'));
add('SessionStart', 'compact', hook('graphify-guard.sh', 'compact'), 10);
add('PreToolUse', 'Bash|Grep', hook('graphify-guard.sh', 'search'), 10);
add('PreToolUse', 'Read|Glob', hook('graphify-guard.sh', 'read'), 10);
add('PostToolUse', 'Edit|Write|MultiEdit', hook('graphify-update.sh'), 10);
settings.permissions ??= {};
settings.permissions.allow ??= [];
if (!settings.permissions.allow.includes('Bash(graphify:*)')) settings.permissions.allow.push('Bash(graphify:*)');
fs.writeFileSync(file, JSON.stringify(settings, null, 2) + '\n');
JS
echo "ok  $SETTINGS"

# 3. .gitignore
touch .gitignore
if ! grep -qxF 'graphify-out/' .gitignore; then
  printf '\n# Graphify (code-graph, lokaal gebouwd door .claude/hooks/graphify-start.sh)\ngraphify-out/\n' >> .gitignore
fi
echo "ok  .gitignore"

# 4. CLAUDE.md (alleen toevoegen als de sectie ontbreekt)
touch CLAUDE.md
if ! grep -q '^## Graphify' CLAUDE.md; then
  cat >> CLAUDE.md <<'MD'

## Graphify (code-graph voor sessies)
Hulpmiddel in de sessie: Graphify (`graphifyy`, vaste versie in `.claude/hooks/graphify-start.sh`) bouwt bij sessiestart een kennisgraaf van de code (SessionStart-hook, geen model, geen sleutel; installatie van uv en graphifyy via PyPI, op vaste versie; de hook slaat CI over). Het zit niet in het product.
- `graphify def NAAM`, `graphify callers NAAM`, `graphify importers BESTAND`, `graphify outline BESTAND`, `graphify query "vraag"` geven file:line zonder brede greps. Leeg antwoord of "not found": val terug op `rg`. Klassenamen staan niet altijd in de graaf: begin met `graphify outline BESTAND` of `query`. `query` geeft ook docs en skills terug: kijk naar `src=`.
- Verplicht als eerste stap bij `/nieuwe-route`, `/nieuwe-migratie`, `/nieuw-scherm` en in de subagents `map` en `callers`. PostToolUse-hook `graphify-update.sh` ververst de graaf na een wijziging.
- `graphify-out/` staat in `.gitignore` en wordt nooit gecommit. Na grote wijzigingen: `graphify update .`.
- Sturing: `.claude/hooks/graphify-guard.sh` geeft bij Grep/Read een hint met graph-treffers (blokkeert nooit). Docs: `graphify section "<kopje>"`. Geen `graphify claude install`.
MD
fi
echo "ok  CLAUDE.md"
echo "Klaar. Controleer met git diff en commit zelf."
