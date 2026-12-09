/** Below this width the side panel takes the whole screen (ADR 0032, `main.css`). */
export const PANEL_FULL_SCREEN = '(width < 1024px)'

/** Scroll position of each list, saved when its panel opens on a narrow screen. */
const listScroll = new Map<string, number>()

/**
 * Where to scroll after a navigation on list + panel screens (ADR 0032); `false` means leave it alone.
 *
 * - Wide screen: no scrolling; the panel sits beside the list (sticky), so the list keeps its place.
 * - Narrow screen: the panel replaces the list, so opening it starts at the top and closing it (close button or
 *   browser back) returns to the spot in the list where the item was tapped. Other screens start at the top.
 */
export function panelScroll(
  to: string,
  from: string,
  // matchMedia is missing outside a real browser (jsdom in unit tests): treat that as a wide screen.
  narrow: boolean = typeof window.matchMedia === 'function' && window.matchMedia(PANEL_FULL_SCREEN).matches,
  currentTop: number = window.scrollY,
): number | false {
  if (!narrow || to === from) return false
  if (to.startsWith(`${from}/`)) {
    listScroll.set(from, currentTop)
    return 0
  }
  if (from.startsWith(`${to}/`)) return listScroll.get(to) ?? 0
  return 0
}
