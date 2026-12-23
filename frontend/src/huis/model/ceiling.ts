import { contains } from './rooms'
import type { GableRoof, HouseModel, Level, Point2, Point3 } from './schema'

/**
 * How high the ceiling is. The house file only gives one height per level; under a sloping roof the ceiling is flat in
 * the middle and follows the slope from there, as in most attics.
 */

/** Above the floor. Where the lamps hang tells it best. */
export const ceilingOf = (level: Pick<Level, 'ceiling' | 'spots'>): number => Math.max(level.ceiling, ...level.spots.flatMap((s) => s.at.map(([, , z]) => z)))

/** Height of the underside of the roof at a depth y. */
export function underside(roof: GableRoof, y: number): number {
  const [ry, rz] = roof.ridge
  const [ey, ez] = y < ry ? roof.back : roof.front
  const slope = (rz - ez) / (ry - ey)
  const flatThickness = roof.thickness * Math.hypot(1, slope)
  return ez + (y - ey) * slope - flatThickness
}

/** From and to in depth where the roof is higher than `z`: there the ceiling is flat. */
export function flatStrip(roof: GableRoof, z: number): Point2 | null {
  if (underside(roof, roof.ridge[0]) <= z) return null
  const [a, b] = ([roof.back, roof.front] as const).map(([ey, ez]) => {
    const slope = (roof.ridge[1] - ez) / (roof.ridge[0] - ey)
    return ey + (z + roof.thickness * Math.hypot(1, slope) - ez) / slope
  }) as [number, number]
  return [Math.min(a, b), Math.max(a, b)]
}

/** Underside of the lid of a dormer. */
export const dormerCeiling = (dormer: GableRoof['dormers'][number]): number => dormer.z[1]

/** Height of the ceiling at one spot of a level, above the ground. */
function ceilingAt(house: HouseModel, index: number, [x, y]: Point2): number {
  const level = house.levels[index]
  if (level === undefined) return 0
  const over = house.flatRoofs.find((r) => r.level === level.id && x > r.x[0] && x < r.x[1] && y > r.y[0] && y < r.y[1])
  if (over !== undefined) return over.z
  const high = level.floor + ceilingOf(level)
  const { roof } = house
  if (roof === undefined || index < house.levels.length - 1) return high
  const dormer = roof.dormers.find((d) => x > d.x[0] && x < d.x[1] && y > d.y[0] && y < d.y[1])
  return Math.min(high, Math.max(underside(roof, y), dormer === undefined ? 0 : dormerCeiling(dormer)))
}

/** Where a spot of the house file sits in the ceiling, above the ground; null for one that hangs lower, such as in a cupboard. */
export function spotHeight(house: HouseModel, index: number, [x, y, z]: Point3): number | null {
  const high = ceilingAt(house, index, [x, y])
  return Math.abs((house.levels[index]?.floor ?? 0) + z - high) < 0.16 ? high : null
}

/** How far the board stands off the edge of the floor and off the wall. */
const BOARD = 0.004
const WALL = 0.016

/** The sides of the stairwell in a floor (`ring`, counterclockwise): its own edges, and the walls where the floor stops short. */
export function wellEdges(ring: Point2[]): [Point2, Point2][] {
  const [xs, ys] = [ring.map((p) => p[0]), ring.map((p) => p[1])]
  const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)]
  const edges = ring.map((a, i): [Point2, Point2] => [a, ring[(i + 1) % ring.length] ?? a])
  const result: [Point2, Point2][] = []
  // An outline may run in to a hole and back: only the pieces with nothing beside them count.
  const add = (from: Point2, to: Point2, off: number, open: (at: Point2) => boolean): void => {
    const long = Math.hypot(to[0] - from[0], to[1] - from[1])
    if (long < 0.01) return
    const [ux, uy] = [(to[0] - from[0]) / long, (to[1] - from[1]) / long]
    const cuts = ring.map(([x, y]) => [(x - from[0]) * ux + (y - from[1]) * uy, Math.abs((x - from[0]) * uy - (y - from[1]) * ux)] as const).filter(([along, away]) => away < 0.001 && along > 0.001 && along < long - 0.001).map(([along]) => along)
    const all = [0, ...cuts.sort((a, b) => a - b), long]
    all.forEach((start, i) => {
      const end = all[i + 1]
      if (end === undefined || end - start < 0.01) return
      const at = (along: number, out: number): Point2 => [from[0] + ux * along + uy * out, from[1] + uy * along - ux * out]
      if (open(at((start + end) / 2, 0.01))) result.push([at(start, off), at(end, off)])
    })
  }
  const inBox = ([x, y]: Point2): boolean => x > x0 && x < x1 && y > y0 && y < y1
  const free = (at: Point2): boolean => inBox(at) && !contains(ring, at)
  for (const [a, b] of edges) add(a, b, BOARD, free)
  // Clockwise, so the inside of the house is on the outer side of these.
  const box: Point2[] = [[x0, y0], [x0, y1], [x1, y1], [x1, y0]]
  box.forEach((a, i) => {
    add(a, box[(i + 1) % 4] ?? a, WALL, free)
  })
  return result
}
