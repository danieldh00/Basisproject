import type { HouseModel, Item, Opening, Point2, Wall } from './schema'
import { contains } from './rooms'

/** One door leaf. The house file says where it is and where its handle is; which way it opens is worked out here. */
export interface Door {
  id: string
  level: number
  wall: Wall
  opening: Opening
  /** Which part of a glass door with several leaves, counted along the wall. */
  part: number
  /** The leaf along the wall, from the start of the wall. */
  from: number
  to: number
  /** The post it hangs on, the end with the handle, and the middle, in the house. */
  hinge: Point2
  end: Point2
  middle: Point2
  /** The side it opens to. */
  way: Point2
}

/** Frame around a leaf, as wide as `HouseBuilder` draws it. */
const frame = (wall: Wall): number => (wall.outer ? 0.065 : 0.04)
export const isPassage = (o: Opening): boolean => o.kind !== 'window' && o.sill < 0.3 && o.head > 1.7

/** Uprights of an opening along the wall: those close to the frame are the sides of a leaf, the others stand between two leaves. */
export function uprights(o: Opening): { between: number[]; sides: number[] } {
  const all = [...o.mullions].sort((p, q) => p - q).map((m) => o.from + (o.to - o.from) * m)
  const isSide = (s: number): boolean => Math.min(s - o.from, o.to - s) < 0.25
  return { between: all.filter((s) => !isSide(s)), sides: all.filter(isSide) }
}

/** The parts of an opening that open: a whole door, or the outer two leaves of a wide glass door. */
export function leaves(wall: Wall, o: Opening): { part: number; from: number; to: number; hinge: 'from' | 'to' }[] {
  const [a, b] = [o.from + frame(wall), o.to - frame(wall)]
  const single = o.handle === 'to' ? 'from' : 'to'
  if (o.kind === 'door') return [{ part: 0, from: a, to: b, hinge: single }]
  if (o.kind !== 'glass-door') return []
  const stops = [a, ...uprights(o).between, b]
  const last = stops.length - 2
  return stops.slice(1).flatMap((to, part) => (part > 0 && part < last ? [] : [{ part, from: stops[part] ?? a, to, hinge: last === 0 ? single : part === 0 ? 'from' : 'to' }]))
}

export function doorsOf(house: HouseModel): Door[] {
  const doors: Door[] = []
  house.levels.forEach((level, index) => {
    // A door turns into a room, not into the hall: that is the room with the most doors.
    const count = new Map<string, number>()
    const sides = (wall: Wall, middle: Point2, r: Point2): (string | undefined)[] => [1, -1].map((s) => level.rooms.find((q) => contains(q.outline, [middle[0] + r[0] * s * (wall.thickness / 2 + 0.2), middle[1] + r[1] * s * (wall.thickness / 2 + 0.2)]))?.id)
    const mine: { door: Door; rooms: (string | undefined)[]; right: Point2 }[] = []
    level.walls.forEach((wall, w) => {
      const length = Math.hypot(wall.to[0] - wall.from[0], wall.to[1] - wall.from[1])
      const t: Point2 = [(wall.to[0] - wall.from[0]) / length, (wall.to[1] - wall.from[1]) / length]
      const right: Point2 = [t[1], -t[0]]
      // The leaf of an outer door lies a little outside the middle of the wall.
      const off = wall.outer ? wall.thickness * 0.12 : 0
      const at = (s: number): Point2 => [wall.from[0] + t[0] * s + right[0] * off, wall.from[1] + t[1] * s + right[1] * off]
      wall.openings.forEach((opening, o) => {
        if (!isPassage(opening)) return
        for (const leaf of leaves(wall, opening)) {
          const [hinge, end] = leaf.hinge === 'from' ? [at(leaf.from), at(leaf.to)] : [at(leaf.to), at(leaf.from)]
          const middle: Point2 = [(hinge[0] + end[0]) / 2, (hinge[1] + end[1]) / 2]
          const rooms = sides(wall, middle, right)
          for (const id of rooms) if (id !== undefined) count.set(id, (count.get(id) ?? 0) + 1)
          mine.push({ door: { id: `door-${String(index)}-${String(w)}-${String(o)}-${String(leaf.part)}`, level: index, wall, opening, part: leaf.part, from: leaf.from, to: leaf.to, hinge, end, middle, way: right }, rooms, right })
        }
      })
    })
    for (const { door, rooms: [a, b], right } of mine) {
      const back: Point2 = [-right[0], -right[1]]
      const busy = (id: string | undefined): number => (id === undefined ? Infinity : (count.get(id) ?? 0))
      // Outside, doors with glass open to the garden and the others into the house.
      const out = door.opening.kind === 'glass-door' ? a === undefined || b !== undefined : a !== undefined && b === undefined
      door.way = (a === undefined || b === undefined ? out : busy(a) <= busy(b)) ? right : back
      doors.push(door)
    }
  })
  return doors
}

/** The leaf that something in the house file is part of, such as a panel or a handle that is drawn as a thing of its own. */
export function leafOf(doors: Door[], level: number, item: Item): Door | undefined {
  if (item.shape === 'blinds' || item.shape === 'curtain') return undefined
  const a = (item.turn * Math.PI) / 180
  const [cos, sin] = [Math.abs(Math.cos(a)), Math.abs(Math.sin(a))]
  return doors.find((d) => {
    if (d.level !== level) return false
    const { from, to, thickness } = d.wall
    const length = Math.hypot(to[0] - from[0], to[1] - from[1])
    const t: Point2 = [(to[0] - from[0]) / length, (to[1] - from[1]) / length]
    const [dx, dy] = [item.at[0] - from[0], item.at[1] - from[1]]
    const along = dx * t[0] + dy * t[1]
    const deep = item.size[0] * Math.abs(cos * Math.abs(t[1]) + sin * Math.abs(t[0])) + item.size[1] * Math.abs(sin * Math.abs(t[1]) + cos * Math.abs(t[0]))
    return along > d.from && along < d.to && Math.abs(dx * t[1] - dy * t[0]) < thickness / 2 + 0.06 && deep < 0.16 && item.at[2] >= d.opening.sill + 0.03 && item.at[2] + item.size[2] <= d.opening.head
  })
}
