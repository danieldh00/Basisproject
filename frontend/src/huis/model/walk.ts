import type { Device, DeviceKind } from './devices'
import { doorsOf, isPassage, leafOf, leaves, type Door } from './doors'
import { contains, mainRooms, roomSize } from './rooms'
import type { HouseModel, Item, Level, Point2, Point3 } from './schema'

/**
 * The house as something to walk through: where the floor is, what stands in the way and what can be seen from where.
 * Plain numbers in house directions, so every rule can be tested without a picture.
 */
type Stairs = Level['stairs'][number]
/** Where the feet are. */
export interface Feet { x: number; y: number; z: number }
export interface Start extends Feet {
  /** Which way to look, in radians: 0 is to the right (x+), a quarter is to the front (y+). */
  yaw: number
}
export interface Where {
  level: number
  /** The room, or null in a doorway or outside. */
  room: string | null
  /** Under a roof. */
  inside: boolean
}
/** Something solid: a turned rectangle between two heights. */
interface Block { x: number; y: number; ux: number; uy: number; w: number; d: number; low: number; high: number }

export const EYE = 1.65
/** Room for shoulders. Narrower than a real person, or a toilet door becomes a puzzle. */
const RADIUS = 0.19
const HEAD = 1.75
/** What a foot steps over or onto. */
const STEP = 0.42
const DROP = 0.5
/** Lower than this nothing is in the way, such as a rug or a door mat. */
const LOW = 0.32
const CRACK = 0.05
/** Small things stand on something else; that is what one bumps into. */
const SMALL = 0.22
const appliances: Partial<Record<DeviceKind, [number, number, number]>> = { fridge: [0.6, 0.62, 1.85], freezer: [0.6, 0.62, 1.75], washer: [0.6, 0.58, 0.85] }
/** Hangs, lies flat or gives way. */
const loose: Item['shape'][] = ['curtain', 'blinds', 'pillow', 'duvet', 'tube', 'bowl', 'dome', 'plant']

export class WalkMap {
  readonly doors: Door[]
  private readonly blocks: Block[] = []

  constructor(private readonly house: HouseModel, devices: Pick<Device, 'kind' | 'level' | 'at' | 'turn' | 'placed' | 'hidden'>[] = []) {
    this.doors = doorsOf(house)
    house.levels.forEach((level, index) => {
      for (const wall of level.walls) {
        const length = Math.hypot(wall.to[0] - wall.from[0], wall.to[1] - wall.from[1])
        if (length < 0.01) continue
        const [ux, uy] = [(wall.to[0] - wall.from[0]) / length, (wall.to[1] - wall.from[1]) / length]
        const low = level.floor + wall.base
        const high = low + (wall.height ?? level.ceiling - wall.base)
        const solid = (from: number, to: number): void => {
          if (to - from < 0.01) return
          const middle = (from + to) / 2
          this.blocks.push({ x: wall.from[0] + ux * middle, y: wall.from[1] + uy * middle, ux, uy, w: (to - from) / 2, d: wall.thickness / 2, low, high })
        }
        // What is left of the wall between the parts that open.
        const gaps = wall.openings.filter(isPassage).flatMap((o): { from: number; to: number }[] => (o.kind === 'open' ? [o] : leaves(wall, o))).map(({ from, to }) => [from, to] as const).sort((a, b) => a[0] - b[0])
        let cursor = 0
        for (const [from, to] of gaps) {
          solid(cursor, from)
          cursor = Math.max(cursor, to)
        }
        solid(cursor, length)
      }
      for (const item of level.items) if (leafOf(this.doors, index, item) === undefined) this.item(item, level.floor)
    })
    for (const item of house.outside.items) this.item(item, 0)
    for (const f of house.outside.fences) {
      const length = Math.hypot(f.to[0] - f.from[0], f.to[1] - f.from[1])
      if (length > 0.01) this.blocks.push({ x: (f.from[0] + f.to[0]) / 2, y: (f.from[1] + f.to[1]) / 2, ux: (f.to[0] - f.from[0]) / length, uy: (f.to[1] - f.from[1]) / length, w: length / 2, d: 0.05, low: 0, high: Math.max(f.height, 1) })
    }
    for (const d of devices) {
      const size = appliances[d.kind]
      const level = house.levels.find((l) => l.id === d.level)
      if (size !== undefined && level !== undefined && d.placed && !d.hidden) this.box(d.at, size, d.turn, level.floor)
    }
    for (const door of this.doors) {
      // A cupboard behind the door: then it opens to the other side.
      const other: Point2 = [-door.way[0], -door.way[1]]
      if (this.crowd(door, door.way) > this.crowd(door, other)) door.way = other
    }
  }

  private item(item: Item, floor: number): void {
    if (loose.includes(item.shape) || Math.max(item.size[0], item.size[1]) < SMALL) return
    this.box(item.at, item.size, item.turn, floor)
  }

  private box([x, y, z]: Point3, [w, d, h]: [number, number, number], turn: number, floor: number): void {
    const a = (turn * Math.PI) / 180
    this.blocks.push({ x, y, ux: Math.cos(a), uy: Math.sin(a), w: w / 2, d: d / 2, low: floor + z, high: floor + z + h })
  }

  /** How much of the space that an open door needs is taken. */
  private crowd(door: Door, way: Point2): number {
    const z = (this.house.levels[door.level]?.floor ?? 0) + 1
    const wide = Math.hypot(door.end[0] - door.hinge[0], door.end[1] - door.hinge[1])
    const from = door.wall.thickness / 2 + 0.1
    return [0, 1, 2, 3].filter((k) => {
      const far = from + ((wide - from) * k) / 3
      // Just beside the post, where the open leaf stands.
      const x = door.hinge[0] + (door.end[0] - door.hinge[0]) * 0.08 + way[0] * far
      const y = door.hinge[1] + (door.end[1] - door.hinge[1]) * 0.08 + way[1] * far
      return this.blocks.some((b) => b.low < z && b.high > z - 0.6 && this.gap(b, x, y).far < 0.02)
    }).length
  }

  /** How far a point is from a block, and the shortest way out. */
  private gap(b: Block, x: number, y: number): { far: number; nx: number; ny: number } {
    const [dx, dy] = [x - b.x, y - b.y]
    const [s, t] = [dx * b.ux + dy * b.uy, dy * b.ux - dx * b.uy]
    const [ps, pt] = [Math.max(-b.w, Math.min(b.w, s)), Math.max(-b.d, Math.min(b.d, t))]
    let [ns, nt] = [s - ps, t - pt]
    let far = Math.hypot(ns, nt)
    if (far > 1e-9) {
      ns /= far
      nt /= far
    } else {
      // Inside it: out through the nearest side.
      const [os, ot] = [b.w - Math.abs(s), b.d - Math.abs(t)]
      far = -Math.min(os, ot)
      ;[ns, nt] = os < ot ? [Math.sign(s) || 1, 0] : [0, Math.sign(t) || 1]
    }
    return { far, nx: ns * b.ux - nt * b.uy, ny: ns * b.uy + nt * b.ux }
  }

  private near(x: number, y: number, z: number): Block[] {
    return this.blocks.filter((b) => b.low < z + HEAD && b.high > z + LOW && this.gap(b, x, y).far < RADIUS)
  }

  /** Every height where a foot can stand at this spot. */
  private grounds(x: number, y: number): number[] {
    const { ground } = this.house.outside
    const result: number[] = []
    if (x > ground.x[0] + RADIUS && x < ground.x[1] - RADIUS && y > ground.y[0] + RADIUS && y < ground.y[1] - RADIUS) result.push(0)
    for (const level of this.house.levels) {
      if (this.over(level, x, y)) result.push(level.floor)
      for (const s of level.stairs) {
        const high = climb(s, x, y)
        if (high !== null) result.push(level.floor + high)
      }
    }
    return result
  }

  private over(level: Level, x: number, y: number): boolean {
    return level.rooms.some((r) => contains(r.outline, [x, y])) || (level.slab !== undefined && contains(level.slab.outline, [x, y]))
  }

  /** The floor under someone who comes from height `z`; null where one can not go. */
  floor(x: number, y: number, z: number): number | null {
    const all = this.grounds(x, y)
    const here = Math.max(...all.filter((h) => h <= z + STEP))
    if (here < z - DROP || all.some((h) => h > here + STEP && h < here + HEAD)) return null
    return here
  }

  isFree(x: number, y: number, z: number): boolean {
    return this.floor(x, y, z) !== null && this.near(x, y, z).length === 0
  }

  /** Walks as far as possible, along a wall when it is in the way. */
  move(from: Feet, dx: number, dy: number): Feet {
    const steps = Math.max(1, Math.ceil(Math.hypot(dx, dy) / 0.05))
    let at = from
    for (let i = 0; i < steps; i++) {
      const next = this.step(at, dx / steps, dy / steps)
      if (next === null) break
      at = next
    }
    return at
  }

  private step(at: Feet, dx: number, dy: number): Feet | null {
    for (const [sx, sy] of [[dx, dy], [dx, 0], [0, dy]] as const) {
      if (sx === 0 && sy === 0) continue
      let [x, y] = [at.x + sx, at.y + sy]
      for (let i = 0; i < 4; i++) {
        const b = this.near(x, y, at.z)[0]
        if (b === undefined) break
        const { far, nx, ny } = this.gap(b, x, y)
        x += nx * (RADIUS - far + 1e-4)
        y += ny * (RADIUS - far + 1e-4)
      }
      const z = this.floor(x, y, at.z)
      // Being pushed out may not carry anyone through a thin wall.
      if (z !== null && Math.hypot(x - at.x, y - at.y) < 0.12 && this.near(x, y, z).length === 0) return { x, y, z }
    }
    return null
  }

  where({ x, y, z }: Feet): Where {
    let level = 0
    this.house.levels.forEach((l, i) => {
      if (l.floor <= z + STEP) level = i
    })
    const here = this.house.levels[level]
    const room = here?.rooms.find((r) => contains(r.outline, [x, y]))
    return { level, room: room?.id ?? null, inside: room !== undefined || (here !== undefined && this.over(here, x, y)) || z > 0.5 }
  }

  /** Whether nothing solid stands between two points. Glass and open doors let the view through. */
  sees([ax, ay, az]: Point3, [bx, by, bz]: Point3, open: ReadonlySet<string>): boolean {
    const [dx, dy, dz] = [bx - ax, by - ay, bz - az]
    return !this.house.levels.some((level) => {
      if (level.slab !== undefined && az > level.floor !== bz > level.floor) {
        const t = (level.floor - az) / dz
        if (contains(level.slab.outline, [ax + dx * t, ay + dy * t])) return true
      }
      return level.walls.some((wall) => {
        const [wx, wy] = [wall.to[0] - wall.from[0], wall.to[1] - wall.from[1]]
        const cross = dx * wy - dy * wx
        if (Math.abs(cross) < 1e-9) return false
        const [ox, oy] = [wall.from[0] - ax, wall.from[1] - ay]
        const t = (ox * wy - oy * wx) / cross
        const s = (ox * dy - oy * dx) / cross
        if (t <= 0 || t >= 1 || s < 0 || s > 1) return false
        const z = az + dz * t - level.floor
        if (z < wall.base || z > wall.base + (wall.height ?? level.ceiling - wall.base)) return false
        const along = s * Math.hypot(wx, wy)
        const o = wall.openings.find((q) => along > q.from && along < q.to && z > q.sill && z < q.head)
        return o === undefined || (o.kind === 'door' && !this.doors.some((d) => d.opening === o && open.has(d.id)))
      })
    })
  }

  /** Where the walk begins: in the given room, or outside in front of the front door. */
  start(level: number | null, room: string | null): Start {
    const door = level === null ? this.frontDoor() : null
    if (door !== null) return door
    const at = level ?? 0
    const here = this.house.levels[at]
    const rooms = here === undefined ? [] : [here.rooms.find((r) => r.id === room), ...[...mainRooms(here, this.house.levels[at + 1])].sort((a, b) => roomSize(b).area - roomSize(a).area)]
    for (const r of rooms) {
      const spot = r === undefined ? null : this.roomiest(r.outline, here?.floor ?? 0)
      if (spot !== null) return spot
    }
    return { x: 0, y: 0, z: here?.floor ?? 0, yaw: -Math.PI / 2 }
  }

  private frontDoor(): Start | null {
    const list = this.doors.filter((d) => d.level === 0 && d.wall.outer && d.opening.kind === 'door').sort((a, b) => b.middle[1] - a.middle[1])
    for (const door of list) {
      const length = Math.hypot(door.wall.to[0] - door.wall.from[0], door.wall.to[1] - door.wall.from[1])
      const out: Point2 = [(door.wall.to[1] - door.wall.from[1]) / length, -(door.wall.to[0] - door.wall.from[0]) / length]
      for (let far = 2.6; far > 0.8; far -= 0.2) {
        const [x, y] = [door.middle[0] + out[0] * far, door.middle[1] + out[1] * far]
        if (this.isFree(x, y, 0)) return { x, y, z: 0, yaw: Math.atan2(-out[1], -out[0]) }
      }
    }
    return null
  }

  /** The spot with the most space around it, looking the longest way. */
  private roomiest(outline: Point2[], z: number): Start | null {
    const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
    let best: { x: number; y: number; space: number } | null = null
    for (let x = Math.min(...xs) + 0.1; x < Math.max(...xs); x += 0.15) {
      for (let y = Math.min(...ys) + 0.1; y < Math.max(...ys); y += 0.15) {
        if (!contains(outline, [x, y]) || !this.isFree(x, y, z)) continue
        const space = Math.min(1.2, ...this.blocks.filter((b) => b.low < z + HEAD && b.high > z + LOW).map((b) => this.gap(b, x, y).far))
        if (best === null || space > best.space + 0.01) best = { x, y, space }
      }
    }
    if (best === null) return null
    const { x, y } = best
    const look = (yaw: number): number => {
      let far = 0
      while (far < 12 && !this.blocks.some((b) => b.low < z + 1 && b.high > z + 1.4 && this.gap(b, x + Math.cos(yaw) * far, y + Math.sin(yaw) * far).far < 0)) far += 0.2
      return far
    }
    const ways = Array.from({ length: 16 }, (_, i) => (i * Math.PI) / 8).map((yaw) => ({ yaw, far: look(yaw) }))
    return { x, y, z, yaw: ways.reduce((a, b) => (b.far > a.far ? b : a)).yaw }
  }
}

/** Height of the stairs above the floor of its level at a spot, as a slope: that walks smoother than treads. */
export function climb(s: Stairs, x: number, y: number): number | null {
  // A little wider than drawn: between the top tread and the landing there is often a crack.
  if (x < s.x[0] - CRACK || x > s.x[1] + CRACK || y < s.y[0] - CRACK || y > s.y[1] + CRACK) return null
  const [first, last] = s.up === 'front' ? s.y : [s.y[1], s.y[0]]
  let along = Math.min(1, Math.max(0, (y - first) / (last - first)))
  if (s.shape === 'winder') {
    // The same half turn around the newel post as `winder()` in `scene/stairs.ts` draws.
    const [open, wall] = s.newel === 'left' ? s.x : [s.x[1], s.x[0]]
    along = Math.atan2(Math.max(0, (x - open) / (wall - open)), -(y - (first + last) / 2) / ((last - first) / 2)) / Math.PI
  }
  return s.z[0] + (s.z[1] - s.z[0]) * along
}
