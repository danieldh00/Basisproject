/** Puts the panel of a selected object beside it, without covering the object, another panel or the edge of the screen. */
export interface Box { l: number; t: number; w: number; h: number }
export interface Free { width: number; height: number; top: number; bottom: number }

const EDGE = 16
const GAP = 44
/** Space around the object that stays clear. */
const CLEAR = 26

export const overlap = (a: Box, b: Box): number => Math.max(0, Math.min(a.l + a.w, b.l + b.w) - Math.max(a.l, b.l)) * Math.max(0, Math.min(a.t + a.h, b.t + b.h) - Math.max(a.t, b.t))

export function inside(box: Box, free: Free): Box {
  return {
    ...box,
    l: Math.max(EDGE, Math.min(free.width - EDGE - box.w, box.l)),
    t: Math.max(free.top, Math.min(free.height - free.bottom - box.h, box.t)),
  }
}

/** `before` is the side chosen last time (index), so a panel does not jump while the camera turns. */
export function beside(at: { x: number; y: number }, size: { w: number; h: number }, taken: Box[], free: Free, before: number, clear = CLEAR): { box: Box; side: number } {
  const { w, h } = size
  const gap = clear + GAP - CLEAR
  const spots: [number, number][] = [
    [at.x + gap, at.y - h * 0.4], [at.x - gap - w, at.y - h * 0.4], [at.x - w / 2, at.y + gap], [at.x - w / 2, at.y - gap - h],
    [EDGE, free.height - free.bottom - h], [free.width - EDGE - w, free.height - free.bottom - h], [EDGE, free.top], [free.width - EDGE - w, free.top],
  ]
  const object: Box = { l: at.x - clear, t: at.y - clear, w: 2 * clear, h: 2 * clear }
  const options = spots.map(([l, t], side) => {
    const box = inside({ l, t, w, h }, free)
    const hidden = overlap(box, object) + 10 * taken.reduce((sum, b) => sum + overlap(box, b), 0)
    return { box, side, hidden }
  })
  const same = options[before]
  if (same?.hidden === 0) return same
  return options.reduce((best, o) => (o.hidden < best.hidden ? o : best))
}

/** Where a line from the object meets the panel: the nearest point on its edge. */
export function edgePoint(at: { x: number; y: number }, box: Box): { x: number; y: number } {
  return { x: Math.max(box.l, Math.min(box.l + box.w, at.x)), y: Math.max(box.t + 18, Math.min(box.t + box.h - 18, at.y)) }
}

/** The nearest place to `box` that touches no other panel; the place with the least overlap when nothing is free. */
export function settle(box: Box, taken: Box[], free: Free): Box {
  const start = inside(box, free)
  const options = [start, ...taken.flatMap((b) => [
    { ...start, l: b.l + b.w + EDGE }, { ...start, l: b.l - EDGE - box.w }, { ...start, t: b.t + b.h + EDGE }, { ...start, t: b.t - EDGE - box.h },
  ])].map((option) => {
    const spot = inside(option, free)
    return { spot, hidden: taken.reduce((sum, b) => sum + overlap(spot, b), 0), far: Math.hypot(spot.l - start.l, spot.t - start.t) }
  })
  return options.reduce((best, o) => (o.hidden < best.hidden || (o.hidden === best.hidden && o.far < best.far) ? o : best)).spot
}

/** How far the picture has to move aside so that a spot on the screen is not under a panel. No farther than needed, and not at all when it is free. */
export function slideFree(aside: { x: number; y: number }, at: { x: number; y: number; visible: boolean }, size: { width: number; height: number }, edges: { top: number; right: number; bottom: number; left: number }): { x: number; y: number } {
  if (!at.visible) return aside
  const slide = (p: number, low: number, high: number): number => (p > high ? p - high : p < low ? p - low : 0)
  return {
    x: aside.x + slide(at.x, edges.left + CLEAR, size.width - edges.right - CLEAR),
    y: aside.y + slide(at.y, edges.top + CLEAR, size.height - edges.bottom - CLEAR),
  }
}
