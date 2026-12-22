import type { Level, Point2 } from '../model/schema'

type Stairs = Level['stairs'][number]
/** A point on the outside edge of the stairs, with how far along the climb it lies (0 to 1). */
export interface EdgePoint { at: Point2; along: number }

/**
 * Stairs with two square corners: every tread is a wedge around the newel post in the middle of the open side.
 * You step on at the open side, turn along the wall, turn again and step off at the open side.
 */
export function winder(s: Stairs): { newel: Point2; treads: Point2[][]; edge: EdgePoint[] } {
  const [open, wall] = s.newel === 'left' ? s.x : [s.x[1], s.x[0]]
  const [first, last] = s.up === 'front' ? s.y : [s.y[1], s.y[0]]
  const newel: Point2 = [open, (first + last) / 2]
  const width = wall - open
  const half = (last - first) / 2
  /** Where the ray at this part of the half turn leaves the rectangle. */
  const leave = (along: number): Point2 => {
    const a = along * Math.PI
    const [dx, dy] = [Math.sin(a) * Math.abs(width), -Math.cos(a) * Math.abs(half)]
    const k = 1 / Math.max(Math.abs(dx / width), Math.abs(dy / half))
    return [newel[0] + dx * k * Math.sign(width), newel[1] + dy * k * Math.sign(half)]
  }
  const corners = [0.25, 0.75]
  const between = (a: number, b: number): EdgePoint[] =>
    [a, ...corners.filter((c) => c > a + 1e-6 && c < b - 1e-6), b].map((along) => ({ at: leave(along), along }))
  const step = 1 / s.steps
  return {
    newel,
    // Each tread reaches a little under the next one.
    treads: Array.from({ length: s.steps }, (_, i) => [newel, ...between(i * step, Math.min(1, (i + 1.15) * step)).map((p) => p.at)]),
    edge: Array.from({ length: s.steps }, (_, i) => between(i * step, (i + 1) * step).slice(i === 0 ? 0 : 1)).flat(),
  }
}
