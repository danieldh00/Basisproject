/**
 * Scrolling of the mobile app (ADR 0079). The page itself never scrolls; only `.app-scroll` between header and tab bar
 * does. On an iPhone `position: fixed` goes loose from the screen after the keyboard closes on a page that scrolls.
 */
export function scrollToTop(): void {
  document.querySelector('.app-scroll')?.scrollTo(0, 0)
}

export function scrollPosition(): number {
  return document.querySelector('.app-scroll')?.scrollTop ?? 0
}

export function scrollToPosition(top: number): void {
  document.querySelector('.app-scroll')?.scrollTo(0, top)
}

/** iOS pushes the page up to show a field above the keyboard and may leave it there: put it back when typing ends. */
export function resetPageAfterKeyboard(): void {
  document.addEventListener('focusout', () => {
    window.requestAnimationFrame(() => {
      if (document.activeElement?.matches('input, textarea, select') !== true) window.scrollTo(0, 0)
    })
  })
}
