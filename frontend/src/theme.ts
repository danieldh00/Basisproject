import { readonly, ref } from 'vue'

/**
 * Dark or light (ADR 0109): dark unless the user switched on this device. The dashboard and the app under /pwa share the
 * choice, because they share the storage. `public/theme.js` applies it before the first paint; here it is switched.
 */
export type Theme = 'dark' | 'light'

const KEY = 'theme'

/** Colour of the browser or status bar: `--color-bg` of the mode (tokens.css). */
export const BAR_COLORS: Readonly<Record<Theme, string>> = { dark: '#141b2b', light: '#f6f3ed' }

const current = ref<Theme>(document.documentElement.dataset.theme === 'light' ? 'light' : 'dark')
export const theme = readonly(current)

function apply(next: Theme): void {
  current.value = next
  if (next === 'light') document.documentElement.dataset.theme = 'light'
  else delete document.documentElement.dataset.theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', BAR_COLORS[next])
}

export function setTheme(next: Theme): void {
  apply(next)
  try {
    localStorage.setItem(KEY, next)
  } catch {
    // No storage (private window): the choice lasts until the page closes.
  }
}

export function toggleTheme(): void {
  setTheme(current.value === 'light' ? 'dark' : 'light')
}

// Another tab switched: follow it. `key` is null when the storage was cleared.
window.addEventListener('storage', (event) => {
  if (event.key === KEY || event.key === null) apply(event.newValue === 'light' ? 'light' : 'dark')
})
