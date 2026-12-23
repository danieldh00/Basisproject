import type { GableRoof, HouseModel, Point2 } from './schema'

type Dormer = GableRoof['dormers'][number]

/** So far a wall of the attic may stand behind the front of a dormer and still be the same wall. */
const SAME = 0.35
/** The front board stands this far off the wall behind it. */
const PROUD = 0.012

/**
 * The window that the attic itself has in the front of a dormer. Then that is the only one: with a second one drawn in
 * the roof you would look through two frames, one behind the other. `face` is where the front of the dormer belongs.
 */
export function windowInDormer(house: HouseModel, dormer: Dormer): { x: Point2; z: Point2; face: number } | null {
  const level = house.levels[house.levels.length - 1]
  if (level === undefined) return null
  const out = dormer.side === 'back' ? -1 : 1
  const front = dormer.side === 'back' ? dormer.y[0] : dormer.y[1]
  for (const { from, to, thickness, outer, openings } of level.walls) {
    if (!outer || Math.abs(from[1] - to[1]) > 0.02) continue
    const face = from[1] + (out * thickness) / 2
    if (Math.abs(front - face) > SAME) continue
    const way = Math.sign(to[0] - from[0])
    for (const o of openings) {
      const [a, b] = [from[0] + way * o.from, from[0] + way * o.to]
      const x: Point2 = [Math.min(a, b), Math.max(a, b)]
      const z: Point2 = [level.floor + o.sill, level.floor + o.head]
      if (o.kind === 'window' && x[0] >= dormer.x[0] && x[1] <= dormer.x[1] && z[0] >= dormer.z[0] && z[1] <= dormer.z[1]) return { x, z, face: face + out * PROUD }
    }
  }
  return null
}
