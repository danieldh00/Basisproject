/** An icon per list from its name, like in the add-on: the first keyword that fits, else a note. */
const RULES: [RegExp, string][] = [
  [/boodschap|supermarkt|winkel|eten|maaltijd/i, '🛒'],
  [/klus|bouw|verbouw|tuin/i, '🔧'],
  [/inpak|reis|vakantie|koffer/i, '🧳'],
  [/to-?do|taken|doen/i, '✅'],
  [/cadeau|verjaardag/i, '🎁'],
]

export function listIcon(name: string): string {
  return RULES.find(([pattern]) => pattern.test(name))?.[1] ?? '📝'
}
