/** Display formatting. The API sends UTC; the owner reads Europe/Amsterdam (CLAUDE.md). */
const dateTime = new Intl.DateTimeFormat('nl-NL', {
  timeZone: 'Europe/Amsterdam',
  dateStyle: 'medium',
  timeStyle: 'short',
})

/** `2026-12-06T11:40:00Z` → `6 dec 2026, 12:40` (exact punctuation follows the browser's ICU data). */
export function formatDateTime(iso: string): string {
  return dateTime.format(new Date(iso))
}
