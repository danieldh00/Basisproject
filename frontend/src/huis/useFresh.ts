import { onBeforeUnmount } from 'vue'

/** Nobody touches the page for this long: then it may change under them. */
const IDLE_MS = 20_000
const events = ['pointerdown', 'pointermove', 'wheel', 'keydown'] as const

/** The build of a page: the address of its own script, which has another name in every version. */
const build = (page: Document): string | null => page.querySelector('script[type="module"][src]')?.getAttribute('src') ?? null

/** Keeps a page that stays open for days, such as the start screen of a tablet, up to date without anyone reloading it. */
export function useFresh(): { idle: () => boolean; outdated: () => Promise<boolean> } {
  let touched = -Infinity
  const touch = (): void => {
    touched = performance.now()
  }
  for (const name of events) window.addEventListener(name, touch, { passive: true, capture: true })
  onBeforeUnmount(() => {
    for (const name of events) window.removeEventListener(name, touch, { capture: true })
  })
  return {
    idle: () => performance.now() - touched > IDLE_MS,
    /** Whether the server has a newer version of this page. */
    async outdated() {
      const mine = build(document)
      if (mine === null) return false
      try {
        const answer = await fetch(window.location.pathname, { cache: 'no-store', headers: { Accept: 'text/html' } })
        if (!answer.ok) return false
        const theirs = build(new DOMParser().parseFromString(await answer.text(), 'text/html'))
        return theirs !== null && theirs !== mine
      } catch {
        return false
      }
    },
  }
}
