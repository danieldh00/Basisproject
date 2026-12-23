import { BoxGeometry, CatmullRomCurve3, CircleGeometry, CylinderGeometry, LatheGeometry, Matrix4, Quaternion, SphereGeometry, TubeGeometry, Vector2, Vector3, type BufferGeometry } from 'three'

import type { GableRoof, HouseModel, Item, Level, MaterialName, Opening, Point2, Point3, Wall } from '../model/schema'
import { curtain, cushion, duvet, pillow } from './soft'
import { antiqueTable, blinds, chesterfield, foldingChair, furniture, officeChair, radiator, steelChair, steelTable } from './furniture'
import { ceilingOf, wellEdges, dormerCeiling, dormerDepth, flatStrip, spotHeight, underside } from '../model/ceiling'
import { windowInDormer } from '../model/dormer'
import { doorsOf, leafOf, uprights, type Door } from '../model/doors'
import { Parts } from './parts'
import { fallen, isLittered, plant, type Season } from './plants'
import { seeded } from './random'
import { winder } from './stairs'
import { NO_OCCLUDER, OUTSIDE, SurfaceBuilder, type SurfaceOptions } from './surfaces'

/** A wall that can sink: where it stands, which way is out, and its height range. */
export interface WallPart {
  part: number
  level: number
  from: Point2
  to: Point2
  middle: Point2
  /** Direction to the outside; null for a wall between two rooms. */
  out: Point2 | null
  floor: number
  top: number
}
export interface HouseParts {
  walls: WallPart[]
  /** Floor, stairs and fixed items per level. */
  levels: number[]
  /** Everything above the top level, and the flat roofs with the level they cover. */
  covers: { part: number; level: number }[]
  /** Curtains and blinds, once open and once closed; they stand or sink with the wall they hang on. */
  shades: { part: number; wall: WallPart; open: boolean }[]
  neighbours: number
  fences: WallPart[]
  /** Loose items outside, such as a rain pipe or canopy, which are cut off with the walls. */
  tall: { part: number; top: number }[]
  /** All ceilings, only drawn for someone who walks through the house: from above they would hide the rooms. */
  ceiling: number
}

/** How round the edges of furniture are, in metres; everything else has the small edge of planed wood. */
const roundness: Partial<Record<MaterialName, number>> = { fabric: 0.04, leather: 0.03, cognac: 0.035, stone: 0.02, wood: 0.006, rug: 0.006 }

const ROOF = 90
const add = (p: Point3, q: Point3, k = 1): Point3 => [p[0] + q[0] * k, p[1] + q[1] * k, p[2] + q[2] * k]
const times = (p: Point3, k: number): Point3 => [p[0] * k, p[1] * k, p[2] * k]

/** Half the gap around a door of a cupboard. */
const SEAM = 0.004
/** Thickness of the boards around the window of a dormer. */
const PLATE = 0.01
/** Thickness of the sides of a dormer. */
const CHEEK = 0.08
/** Enough to keep two faces from flickering through each other; too little to see. */
const APART = 0.004

/** Whether a loose thing, such as a flower pot, stands on top of another one, such as a window sill. */
function stands(item: Item, on: Item): boolean {
  if (item.at[2] < 0.2 || Math.abs(on.at[2] + on.size[2] - item.at[2]) > 0.03) return false
  const across = Math.abs(on.turn % 180) === 90
  const [w, d] = across ? [on.size[1], on.size[0]] : [on.size[0], on.size[1]]
  return Math.abs(item.at[0] - on.at[0]) <= w / 2 && Math.abs(item.at[1] - on.at[1]) <= d / 2
}

/** How a curtain or blind hangs by day: pushed aside, or pulled up to a thin stack. */
function opened(item: Item): Item[] {
  const [w, d, h] = item.size
  if (item.shape === 'blinds') {
    const stack = Math.min(h, 0.1 + h * 0.05)
    return [{ ...item, at: [item.at[0], item.at[1], item.at[2] + h - stack], size: [w, d, stack] }]
  }
  const wide = Math.max(0.12, w * (item.gather === 'both' ? 0.11 : 0.2))
  const a = (item.turn * Math.PI) / 180
  return (item.gather === 'both' ? [-1, 1] : item.gather === 'left' ? [-1] : [1]).map((side) => {
    const aside = (side * (w - wide)) / 2
    return { ...item, at: [item.at[0] + Math.cos(a) * aside, item.at[1] + Math.sin(a) * aside, item.at[2]], size: [wide, d * 1.25, h] }
  })
}

export class HouseBuilder {
  readonly surfaces = new SurfaceBuilder()
  readonly parts = new Parts()
  readonly result: HouseParts
  readonly doors: Door[]
  private readonly random = seeded(7)

  constructor(private readonly model: HouseModel, private readonly detail: number, private readonly season: Season = 'summer') {
    const still = this.parts.add()
    this.result = { walls: [], levels: [], covers: [], shades: [], neighbours: this.parts.add(), fences: [], tall: [], ceiling: this.parts.add() }
    this.doors = doorsOf(model)
    model.levels.forEach((level, i) => {
      this.level(level, i)
    })
    if (model.roof !== undefined) this.gable(model.roof)
    for (const roof of model.flatRoofs) this.flat(roof)
    this.outside(still)
    this.ceilings()
    for (const { part } of [...this.result.walls, ...this.result.covers]) this.parts.stay(part)
    for (const part of this.result.levels) this.parts.stay(part)
  }

  /** What is over your head in every room, with the rims of the spots in it. */
  private ceilings(): void {
    const { model, surfaces } = this
    const { roof } = model
    const face = (points: Point3[], level: number): void => {
      surfaces.polygon(points, 'white', { part: this.result.ceiling, level: NO_OCCLUDER, receives: level, bare: true })
    }
    const flat = (x: [number, number], y: [number, number], z: number, level: number): void => {
      face([[x[0], y[0], z], [x[0], y[1], z], [x[1], y[1], z], [x[1], y[0], z]], level)
    }
    model.levels.forEach((level, i) => {
      const z = level.floor + ceilingOf(level) - APART
      const over = model.levels[i + 1]
      const top = i === model.levels.length - 1
      if (over?.slab !== undefined) {
        const ring = ccw(over.slab.outline)
        face([...ring].reverse().map(([x, y]) => [x, y, z]), i)
        // Beside the stairs you look at the edge of the floor above, down to this ceiling.
        const low = over.floor - 0.012 - over.slab.thickness
        if (low > z) ring.forEach(([x, y], k) => {
          const [nx, ny] = ring[(k + 1) % ring.length] ?? [x, y]
          face([[x, y, z], [nx, ny, z], [nx, ny, low], [x, y, low]], i)
        })
        // Around the stairwell a white board covers that edge, and the strip of wall between the two storeys.
        for (const [[x, y], [nx, ny]] of wellEdges(ring)) face([[x, y, z], [nx, ny, z], [nx, ny, over.floor], [x, y, over.floor]], i)
      } else if (top && roof !== undefined) {
        const [x0, x1] = [roof.x[0] + 0.02, roof.x[1] - 0.02]
        const strip = flatStrip(roof, z)
        if (strip !== null) flat([x0, x1], strip, z, i)
        for (const side of ['back', 'front'] as const) {
          const eave = roof[side]
          const long = Math.hypot(roof.ridge[0] - eave[0], roof.ridge[1] - eave[1])
          const to = (along: number): number => eave[0] + ((roof.ridge[0] - eave[0]) * along) / long
          for (const q of around([x0, x1], [0, long], openings(roof, side, long, (x) => x, z))) {
            const at = (x: number, along: number): Point3 => [x, to(along), underside(roof, to(along), side) - APART]
            const ring = [at(q.x[0], q.y[0]), at(q.x[0], q.y[1]), at(q.x[1], q.y[1]), at(q.x[1], q.y[0])]
            face(side === 'back' ? ring : ring.reverse(), i)
          }
          // The board around a roof window, through the whole roof.
          const deep = (roof.thickness * Math.hypot(roof.ridge[0] - eave[0], roof.ridge[1] - eave[1])) / Math.abs(roof.ridge[0] - eave[0])
          for (const { x: [a, b], y: [low, up] } of openings({ ...roof, dormers: [] }, side, long, (x) => x)) {
            const corner = (x: number, along: number, top: boolean): Point3 => [x, to(along), underside(roof, to(along), side) - APART + (top ? deep : 0)]
            const ring: [number, number][] = [[a + APART, low + APART], [b - APART, low + APART], [b - APART, up - APART], [a + APART, up - APART]]
            ring.forEach(([x, along], k) => {
              const [nx, next] = ring[(k + 1) % 4] ?? [x, along]
              const board = [corner(nx, next, false), corner(x, along, false), corner(x, along, true), corner(nx, next, true)]
              face(side === 'back' ? board : board.reverse(), i)
            })
          }
          for (const d of roof.dormers.filter((q) => q.side === side)) {
            const high = Math.min(dormerCeiling(d) - APART, z)
            const [from, to] = dormerDepth(roof, d, high)
            flat(d.x, [from, to], high, i)
            // The sides are plastered from the sloping ceiling up; what you see outside stays outside.
            const slope = (y: number): number => Math.min(high, underside(roof, y))
            for (const [x, out] of [[d.x[0] + CHEEK + APART, 1], [d.x[1] - CHEEK - APART, -1]] as const) {
              const ring: Point3[] = side === 'front' ? [[x, from, high], [x, to, slope(to)], [x, to, high]] : [[x, from, high], [x, from, slope(from)], [x, to, high]]
              face(out > 0 ? ring : ring.reverse(), i)
            }
          }
        }
      } else for (const room of level.rooms) face(ccw(room.outline).reverse().map(([x, y]) => [x, y, z]), i)
      for (const { at } of level.spots) for (const spot of at) {
        const high = spotHeight(model, i, spot)
        if (high === null) continue
        const rim = new Matrix4().makeRotationX(Math.PI / 2).setPosition(spot[0], spot[1], high - 0.006)
        surfaces.shape(new CylinderGeometry(0.046, 0.046, 0.012, 24), rim, 'metal', { part: this.result.ceiling, level: NO_OCCLUDER, receives: i })
      }
    })
    for (const f of model.flatRoofs) flat(f.x, f.y, f.z - APART, Math.max(0, model.levels.findIndex((l) => l.id === f.level)))
  }

  private level(level: Level, index: number): void {
    const part = this.parts.add()
    this.result.levels.push(part)
    const inside: SurfaceOptions = { part, level: index, receives: index }
    const out: SurfaceOptions = { part, level: index, receives: OUTSIDE }
    if (level.slab !== undefined) {
      const { outline, thickness, material } = level.slab
      const top = level.floor - 0.012
      const ring = ccw(outline)
      this.surfaces.polygon(ring.map(([x, y]) => [x, y, top]), material, inside)
      ring.forEach(([x, y], i) => {
        const [nx, ny] = ring[(i + 1) % ring.length] ?? [x, y]
        this.surfaces.polygon([[x, y, top - thickness], [nx, ny, top - thickness], [nx, ny, top], [x, y, top]], material, out)
      })
    }
    for (const room of level.rooms) this.surfaces.polygon(ccw(room.outline).map(([x, y]) => [x, y, level.floor]), room.floor, inside)
    for (const wall of level.walls) this.wall(wall, level, index)
    for (const s of level.stairs) {
      if (s.shape === 'winder') {
        this.winder(s, level.floor, inside)
        continue
      }
      const depth = (s.y[1] - s.y[0]) / s.steps
      const rise = (s.z[1] - s.z[0]) / s.steps
      for (let i = 0; i < s.steps; i++) {
        const y = s.up === 'front' ? s.y[0] + i * depth : s.y[1] - (i + 1) * depth
        const z = level.floor + s.z[0] + (i + 1) * rise
        this.surfaces.block(s.x, [y - 0.02, y + depth], [z - 0.045, z], s.material, inside)
        const riser = s.up === 'front' ? y : y + depth - 0.015
        this.surfaces.block([s.x[0] + 0.01, s.x[1] - 0.01], [riser, riser + 0.015], [z - rise, z - 0.045], 'white', inside)
      }
    }
    for (const item of level.items) {
      const hung = item.hangs ? item : level.items.find((other) => other.hangs && stands(item, other))
      const wall = hung === undefined ? undefined : this.behind(hung.at, index)
      if (wall !== undefined && (item.shape === 'curtain' || item.shape === 'blinds')) {
        for (const open of [false, true]) {
          let shade = this.result.shades.find((s) => s.wall === wall && s.open === open)
          if (shade === undefined) this.result.shades.push(shade = { part: this.parts.add(), wall, open })
          for (const piece of open ? opened(item) : [item]) this.item(piece, level.floor, { ...inside, part: shade.part })
        }
      } else this.item(item, level.floor, { ...inside, part: wall?.part ?? part, own: leafOf(this.doors, index, item)?.id })
    }
  }

  /** The wall of this level that is nearest to a spot. */
  private behind([x, y]: Point3, index: number): WallPart | undefined {
    let best: { wall: WallPart; far: number } | undefined
    for (const wall of this.result.walls) {
      const { level, from, to } = wall
      if (level !== index) continue
      const [dx, dy] = [to[0] - from[0], to[1] - from[1]]
      const t = Math.min(1, Math.max(0, ((x - from[0]) * dx + (y - from[1]) * dy) / (dx * dx + dy * dy)))
      const far = Math.hypot(from[0] + dx * t - x, from[1] + dy * t - y)
      if (best === undefined || far < best.far) best = { wall, far }
    }
    return best?.wall
  }

  private winder(s: Level['stairs'][number], floor: number, options: SurfaceOptions): void {
    const { newel, treads, edge } = winder(s)
    const bottom = floor + s.z[0]
    const climb = s.z[1] - s.z[0]
    treads.forEach((outline, i) => {
      const z = bottom + ((i + 1) * climb) / s.steps
      this.slab(outline, z - 0.04, z, s.material, options)
    })
    // The boards on the outside carry the treads and rise with them.
    const middle: Point2 = [(s.x[0] + s.x[1]) / 2, (s.y[0] + s.y[1]) / 2]
    const inward = ([x, y]: Point2): Point2 => [x + Math.sign(middle[0] - x) * 0.03, y + Math.sign(middle[1] - y) * 0.03]
    for (let i = 0; i + 1 < edge.length; i++) {
      const [p, q] = [edge[i], edge[i + 1]]
      if (p === undefined || q === undefined) continue
      const ring = ccw([p.at, q.at, inward(q.at), inward(p.at)])
      const along = ring.map((r) => ([p.at, inward(p.at)].some((e) => e[0] === r[0] && e[1] === r[1]) ? p.along : q.along))
      const low = along.map((a) => Math.max(bottom, bottom + a * climb - 0.16))
      const high = along.map((a) => bottom + a * climb + 0.24)
      const at = (k: number, z: number[]): Point3 => [ring[k % 4]?.[0] ?? 0, ring[k % 4]?.[1] ?? 0, z[k % 4] ?? 0]
      this.surfaces.polygon([0, 1, 2, 3].map((k) => at(k, high)), 'white', options)
      for (let k = 0; k < 4; k++) this.surfaces.polygon([at(k, low), at(k + 1, low), at(k + 1, high), at(k, high)], 'white', options)
    }
    this.surfaces.block([newel[0] - 0.04, newel[0] + 0.04], [newel[1] - 0.04, newel[1] + 0.04], [bottom, bottom + climb], 'white', options)
  }

  private slab(outline: Point2[], low: number, high: number, material: MaterialName, options: SurfaceOptions): void {
    const ring = ccw(outline)
    this.surfaces.polygon(ring.map(([x, y]) => [x, y, high]), material, options)
    this.surfaces.polygon([...ring].reverse().map(([x, y]) => [x, y, low]), material, options)
    ring.forEach(([x, y], i) => {
      const [nx, ny] = ring[(i + 1) % ring.length] ?? [x, y]
      this.surfaces.polygon([[x, y, low], [nx, ny, low], [nx, ny, high], [x, y, high]], material, options)
    })
  }

  private wall(wall: Wall, level: Level, index: number): void {
    const part = this.parts.add()
    const [ax, ay] = wall.from
    const [bx, by] = wall.to
    const length = Math.hypot(bx - ax, by - ay)
    if (length < 0.01) return
    const t: Point3 = [(bx - ax) / length, (by - ay) / length, 0]
    const r: Point3 = [t[1], -t[0], 0]
    const bottom = level.floor + wall.base
    const top = bottom + (wall.height ?? level.ceiling - wall.base)
    const half = wall.thickness / 2
    this.result.walls.push({ part, level: index, from: wall.from, to: wall.to, middle: [(ax + bx) / 2, (ay + by) / 2], out: wall.outer ? [r[0], r[1]] : null, floor: level.floor, top })

    const at = (s: number, o: number, z: number): Point3 => [ax + t[0] * s + r[0] * o, ay + t[1] * s + r[1] * o, z]
    const inside: SurfaceOptions = { part, level: index, receives: index }
    const right: SurfaceOptions = wall.outer ? { ...inside, receives: OUTSIDE } : inside
    const roof = wall.underRoof ? this.model.roof : undefined
    const height = (s: number): number => (roof === undefined ? top : Math.min(top, underside(roof, ay + t[1] * s)))
    const bends = roof === undefined ? [] : bendsAlong(roof, ay, t[1], length, top)

    /** One solid piece of the wall, from the floor or an opening up to the top or an opening. */
    const piece = (from: number, to: number, low: number, high: number | null): void => {
      if (to - from < 0.001) return
      const stops = [from, ...(high === null ? bends.filter((s) => s > from + 0.001 && s < to - 0.001) : []), to]
      // Both faces in one go: a seam under every bend of the roof would show in the baked light.
      const tops = stops.map((s): [number, number] => [s, Math.max(low, high ?? height(s))])
      if (Math.max(...tops.map(([, z]) => z)) - low >= 0.001) {
        this.surfaces.polygon([at(from, half, low), at(to, half, low), ...[...tops].reverse().map(([s, z]) => at(s, half, z))], wall.right, right)
        this.surfaces.polygon([at(to, -half, low), at(from, -half, low), ...tops.map(([s, z]) => at(s, -half, z))], wall.left, inside)
      }
      for (let i = 0; i + 1 < stops.length; i++) {
        const a = stops[i] ?? from
        const b = stops[i + 1] ?? to
        const ha = Math.max(low, high ?? height(a))
        const hb = Math.max(low, high ?? height(b))
        if (Math.max(ha, hb) - low < 0.001) continue
        if (high === null) this.surfaces.polygon([at(a, half, ha), at(b, half, hb), at(b, -half, hb), at(a, -half, ha)], 'cap', inside)
        // A hair wider than the wall, so no gap shows between the lid and the sides.
        const wide = half + 0.004
        this.surfaces.polygon([at(a, wide, low), at(b, wide, low), at(b, -wide, low), at(a, -wide, low)], 'cap', { ...inside, lid: [low, Math.min(ha, hb)] })
      }
    }
    const inner = [0, -half, wall.left, inside] as const
    const reveal = (points: (o: number) => [Point3, Point3], flip: boolean, back: readonly [number, number, MaterialName, SurfaceOptions] = inner): void => {
      for (const [o1, o2, material, options] of [[half, 0, wall.right, right] as const, back]) {
        const [p, q] = points(o1)
        const [p2, q2] = points(o2)
        this.surfaces.polygon(flip ? [p, p2, q2, q] : [p, q, q2, p2], material, options)
      }
    }

    let cursor = 0
    const openings = [...wall.openings].sort((a, b) => a.from - b.from)
    for (const o of openings) {
      const from = Math.max(o.from, cursor)
      const to = Math.min(o.to, length)
      if (to <= from) continue
      const sill = level.floor + o.sill
      const head = Math.min(level.floor + o.head, top)
      piece(cursor, from, bottom, null)
      if (sill > bottom + 0.001) {
        piece(from, to, bottom, sill)
        reveal((x) => [at(from, x, sill), at(to, x, sill)], false)
      }
      piece(from, to, head, null)
      reveal((x) => [at(from, x, head), at(to, x, head)], true)
      // Next to another opening there is only wall where that one is closed.
      const edge = (s: number, flip: boolean, next: Opening | undefined): void => {
        const low = Math.max(sill, bottom)
        const parts = next === undefined ? [[low, head]] : [[low, Math.min(head, level.floor + next.sill)], [Math.max(low, level.floor + next.head), head]]
        for (const [a = 0, b = 0] of parts) if (b - a > 0.001) reveal((x) => [at(s, x, a), at(s, x, b)], flip)
      }
      edge(from, true, openings.find((q) => Math.abs(q.to - from) < 0.001))
      edge(to, false, openings.find((q) => Math.abs(q.from - to) < 0.001))
      this.fill(o, from, to, sill, head, at, t, r, wall, inside, right)
      cursor = to
    }
    piece(cursor, length, bottom, null)
    // Both ends, a hair back: many end exactly in the face of another wall. The end of an outer wall is outside too.
    const end = wall.outer ? ([0, -half, wall.right, right] as const) : inner
    reveal((x) => [at(APART, x, bottom), at(APART, x, height(0))], false, end)
    reveal((x) => [at(length - APART, x, bottom), at(length - APART, x, height(length))], true, end)
  }

  /** Frame, glass or door leaf in an opening. */
  private fill(o: Opening, from: number, to: number, sill: number, head: number, at: (s: number, o: number, z: number) => Point3, t: Point3, r: Point3, wall: Wall, inside: SurfaceOptions, right: SurfaceOptions): void {
    if (o.kind === 'open') return
    const w = wall.outer ? 0.065 : 0.04
    const deep = wall.outer ? 0.08 : wall.thickness + 0.02
    const middle = wall.outer ? wall.thickness * 0.12 : 0
    const bar = (s0: number, s1: number, z0: number, z1: number, material: MaterialName, thick: number, options = right, centre = middle): void => {
      if (s1 - s0 <= 0.002 || z1 - z0 <= 0.002) return
      this.surfaces.box(at(s0, centre + thick / 2, z0), times(t, s1 - s0), times(r, -thick), [0, 0, z1 - z0], material, options)
      const [o0, o1] = [centre + thick / 2 + 0.003, centre - thick / 2 - 0.003]
      this.surfaces.polygon([at(s0, o0, z0), at(s1, o0, z0), at(s1, o1, z0), at(s0, o1, z0)], material, { ...options, lid: [z0, z1] })
    }
    // In an outer wall one half is lit from outside and the other half by the room. A door has its colour on the outside;
    // the inside is as white as the frame.
    const leaf = (s0: number, s1: number, z0: number, z1: number, thick: number, material: MaterialName = o.leaf): void => {
      if (!wall.outer) {
        bar(s0, s1, z0, z1, material, thick)
        return
      }
      // Not split right at the glass, or their faces would flicker.
      bar(s0, s1, z0, z1, material, thick / 2 + APART, right, middle + thick / 4 - APART / 2)
      bar(s0, s1, z0, z1, o.frame, thick / 2 - APART, inside, middle - thick / 4 - APART / 2)
    }
    leaf(from, from + w, sill, head, deep, o.frame)
    leaf(to - w, to, sill, head, deep, o.frame)
    leaf(from + w, to - w, head - w, head, deep, o.frame)
    const pane = (s0: number, s1: number, z0: number, z1: number): void => {
      this.surfaces.polygon([at(s0, middle, z0), at(s1, middle, z0), at(s1, middle, z1), at(s0, middle, z1)], 'glass', { ...right, level: NO_OCCLUDER })
      this.surfaces.polygon([at(s1, middle, z0), at(s0, middle, z0), at(s0, middle, z1), at(s1, middle, z1)], 'glass', { ...inside, level: NO_OCCLUDER })
    }
    const doors = this.doors.filter((d) => d.opening === o)
    /** What follows belongs to this leaf and turns with it. */
    const hang = (door: Door | undefined): void => {
      inside = { ...inside, own: door?.id }
      right = { ...right, own: door?.id }
    }
    if (o.kind === 'door') {
      hang(doors[0])
      this.door(o, [from + w, to - w], [sill + 0.01, head - w], leaf, pane)
      const grip = o.handle === 'to' ? to - w - 0.17 : from + w + 0.05
      bar(grip, grip + 0.12, sill + 1.02, sill + 1.045, 'metal', 0.13)
      return
    }
    leaf(from + w, to - w, sill, sill + w, deep, o.frame)
    const apart = o.kind === 'glass-door' && o.leaf !== o.frame
    // A glass door falls apart in its leaves; the upright in the middle goes along with the first one.
    const { between, sides } = o.kind === 'glass-door' ? uprights(o) : { between: [], sides: o.mullions.map((m) => from + (to - from) * m) }
    const stops = [from + w, ...between, to - w]
    for (let i = 0; i + 1 < stops.length; i++) {
      const [s0, s1] = [stops[i] ?? from, stops[i + 1] ?? to]
      hang(doors.find((d) => d.part === i))
      if (apart) {
        leaf(s0, s1, sill + w, sill + w + 0.07, deep)
        leaf(s0, s1, head - w - 0.07, head - w, deep)
      }
      pane(s0, s1, sill + w, head - w)
      for (const m of [...sides.filter((q) => q >= s0 && q <= s1), ...(i + 2 < stops.length ? [s1] : [])]) {
        if (apart) leaf(m - 0.03, m + 0.03, sill + w, head - w, deep)
        else leaf(m - 0.03, m + 0.03, sill + w, head - w, deep, o.frame)
      }
    }
    if (o.kind === 'window' && wall.outer) {
      this.surfaces.box(at(from - 0.04, wall.thickness / 2 + 0.05, sill - 0.05), times(t, to - from + 0.08), times(r, -0.16), [0, 0, 0.05 + APART], 'dark', right)
      this.surfaces.box(at(from - 0.03, -wall.thickness / 2 + 0.05, sill), times(t, to - from + 0.06), times(r, -0.2), [0, 0, 0.03], 'white', inside)
    }
  }

  /** A door leaf, with glass and raised panels where the house file has them. */
  private door(o: Opening, s: [number, number], z: [number, number], leaf: (s0: number, s1: number, z0: number, z1: number, thick: number) => void, glass: (s0: number, s1: number, z0: number, z1: number) => void): void {
    const thick = 0.045
    const across = (part: number): number => s[0] + (s[1] - s[0]) * part
    const up = (part: number): number => z[0] + (z[1] - z[0]) * part
    const { panes } = o
    for (const p of o.panels) leaf(across(p.x[0]), across(p.x[1]), up(p.z[0]), up(p.z[1]), thick + 0.016)
    if (panes === undefined) {
      leaf(s[0], s[1], z[0], z[1], thick)
      return
    }
    const [s0, s1, z0, z1] = [across(panes.x[0]), across(panes.x[1]), up(panes.z[0]), up(panes.z[1])]
    leaf(s[0], s[1], z[0], z0, thick)
    leaf(s[0], s[1], z1, z[1], thick)
    leaf(s[0], s0, z0, z1, thick)
    leaf(s1, s[1], z0, z1, thick)
    const bar = 0.011
    for (let i = 1; i < panes.across; i++) leaf(s0 + ((s1 - s0) * i) / panes.across - bar, s0 + ((s1 - s0) * i) / panes.across + bar, z0, z1, thick * 0.8)
    for (let i = 1; i < panes.down; i++) leaf(s0, s1, z0 + ((z1 - z0) * i) / panes.down - bar, z0 + ((z1 - z0) * i) / panes.down + bar, thick * 0.8)
    glass(s0, s1, z0, z1)
  }

  private item(item: Item, floor: number, options: SurfaceOptions): void {
    const [w, d, h] = item.size
    const a = (item.turn * Math.PI) / 180
    const x: Point3 = [Math.cos(a), Math.sin(a), 0]
    const y: Point3 = [-Math.sin(a), Math.cos(a), 0]
    const base: Point3 = [item.at[0], item.at[1], floor + item.at[2]]
    const box = (x0: number, x1: number, y0: number, y1: number, z0: number, z1: number, material: MaterialName): void => {
      const corner = add(add([base[0], base[1], base[2] + z0], x, x0), y, y0)
      const [a1, b1] = [times(x, x1 - x0), times(y, y1 - y0)]
      const round = roundness[material] ?? 0.007
      const least = Math.min(x1 - x0, y1 - y0, z1 - z0)
      // On something thin nobody sees it.
      const panel = z1 - z0 > 0.3 && Math.max(x1 - x0, y1 - y0) > 0.3 && least >= 0.01 && least < 0.031 && least < z1 - z0
      if (panel) {
        // A door or a front: fine round edges, and a dark seam between it and what it hangs in.
        const [thinX, thinY] = [x1 - x0 < 0.031, y1 - y0 < 0.031]
        const [sx, sy] = [thinX ? 0 : SEAM, thinY ? 0 : SEAM]
        this.surfaces.rounded(add(add(add(corner, x, sx), y, sy), [0, 0, 1], SEAM), times(x, x1 - x0 - 2 * sx), times(y, y1 - y0 - 2 * sy), [0, 0, z1 - z0 - 2 * SEAM], least * 0.3, 1, material, options)
        const [ix, iy] = [thinX ? least * 0.3 : 0, thinY ? least * 0.3 : 0]
        this.surfaces.box(add(add(corner, x, ix), y, iy), times(x, x1 - x0 - 2 * ix), times(y, y1 - y0 - 2 * iy), [0, 0, z1 - z0], 'dark', options)
      } else if (least < 0.024) this.surfaces.box(corner, a1, b1, [0, 0, z1 - z0], material, options)
      else this.surfaces.rounded(corner, a1, b1, [0, 0, z1 - z0], Math.min(round, least * 0.4), round > 0.02 && this.detail >= 1 ? 3 : round > 0.02 ? 2 : 1, material, options)
      this.surfaces.polygon([corner, add(corner, a1), add(add(corner, a1), b1), add(corner, b1)], material, { ...options, lid: [corner[2], corner[2] + z1 - z0] })
    }
    const round = (cx: number, cy: number, z0: number, sx: number, sy: number, sz: number, material: MaterialName, dome: boolean): void => {
      const geometry = dome ? new SphereGeometry(0.5, 28, 14, 0, Math.PI * 2, Math.PI / 2, Math.PI / 2) : new CylinderGeometry(0.5, 0.5, 1, 32)
      const c = add(add([base[0], base[1], base[2] + z0], x, cx), y, cy)
      const m = new Matrix4().makeRotationZ(a).setPosition(c[0], c[1], c[2])
      m.multiply(new Matrix4().makeScale(sx, sy, sz)).multiply(new Matrix4().makeRotationX(Math.PI / 2))
      if (!dome) m.multiply(new Matrix4().makeTranslation(0, 0.5, 0))
      else m.multiply(new Matrix4().makeTranslation(0, 0.5, 0))
      this.surfaces.shape(geometry, m, material, options)
    }
    const soft = (parts: BufferGeometry[], cx: number, cy: number, z: number, material: MaterialName): void => {
      const c = add(add([base[0], base[1], base[2] + z], x, cx), y, cy)
      for (const part of parts) this.surfaces.shape(part, new Matrix4().makeRotationZ(a).setPosition(...c), material, options, true)
    }
    const seed = item.at[0] * 3.7 + item.at[1] * 1.9
    if (item.shape === 'pillow') soft(pillow(w, d, h, seed, this.detail), 0, 0, 0, item.material)
    else if (item.shape === 'duvet') soft(duvet(w, d, h, seed, this.detail), 0, 0, 0, item.material)
    else if (item.shape === 'curtain') soft(curtain(w, d, h, seed, this.detail), 0, 0, 0, item.material)
    else if (item.shape === 'tube') {
      const points = (item.path ?? [[0, 0, 0], [0, 0, h]]).map((p) => new Vector3(...p))
      // Centripetal: a short bend after a long straight piece does not swing out.
      const curve = new CatmullRomCurve3(points, false, 'centripetal')
      const place = new Matrix4().makeRotationZ(a).setPosition(...base)
      const sides = w > 0.06 ? 24 : 12
      const steps = points.length === 2 ? 1 : (points.length - 1) * (this.detail < 1 ? 4 : 7)
      this.surfaces.shape(new TubeGeometry(curve, steps, w / 2, sides), place, item.material, options)
      // Both ends are closed, so a short thick tube is a round lid or knob.
      for (const end of [0, 1]) {
        const out = curve.getTangent(end).multiplyScalar(end === 0 ? -1 : 1)
        const turn = new Quaternion().setFromUnitVectors(new Vector3(0, 0, 1), out)
        this.surfaces.shape(new CircleGeometry(w / 2, sides), place.clone().multiply(new Matrix4().compose(curve.getPoint(end), turn, new Vector3(1, 1, 1))), item.material, options)
      }
    }
    else if (item.shape === 'box') box(-w / 2, w / 2, -d / 2, d / 2, 0, h, item.material)
    else if (item.shape === 'cylinder') round(0, 0, 0, w, d, h, item.material, false)
    else if (item.shape === 'dome' || item.shape === 'bowl') {
      const half = item.shape === 'dome' ? 0 : Math.PI / 2
      const m = new Matrix4().makeRotationZ(a).setPosition(...base).multiply(new Matrix4().makeScale(w, d, h)).multiply(new Matrix4().makeRotationX(Math.PI / 2))
      this.surfaces.shape(new SphereGeometry(0.5, 24, 10, 0, Math.PI * 2, half, Math.PI / 2).scale(1, 2, 1).translate(0, half === 0 ? 0 : 1, 0), m, item.material, options)
    }
    else if (item.shape === 'basin') {
      box(-w / 2, w / 2, -d / 2, d / 2, h * 0.2, h, item.material)
      round(0, 0, h, w * 0.7, d * 0.62, 0.006, 'frosted', false)
      box(-0.012, 0.012, d * 0.3, d * 0.42, h, h + 0.13, 'metal')
    } else if (item.shape === 'plant') {
      const pot = Math.min(w, 0.42) * 0.62
      round(0, 0, 0, pot, pot, h * 0.26, 'clay', false)
      plant(this.surfaces, this.random, { kind: 'shrub', at: [base[0], base[1]], radius: w / 2, height: h * 0.86, blossom: false }, options, this.detail, base[2] + h * 0.14)
    } else if (item.shape === 'office-chair') {
      const { cushions, tubes, wheels } = officeChair(w, d, h)
      for (const c of cushions) soft([cushion(c.wide, c.thick, c.along, this.detail)], c.x, 0, 0, item.material)
      const place = new Matrix4().makeRotationZ(a).setPosition(...base)
      for (const { from, to, radius, material } of tubes) {
        const [p, q] = [new Vector3(...from), new Vector3(...to)]
        const turn = new Quaternion().setFromUnitVectors(new Vector3(0, 1, 0), q.clone().sub(p).normalize())
        this.surfaces.shape(new CylinderGeometry(radius[1], radius[0], p.distanceTo(q), 16), place.clone().multiply(new Matrix4().compose(p.add(q).multiplyScalar(0.5), turn, new Vector3(1, 1, 1))), material, options)
      }
      for (const { at: [wx, wy, wz], radius, turn } of wheels) {
        const m = place.clone().multiply(new Matrix4().makeRotationZ(turn).setPosition(wx, wy, wz))
        this.surfaces.shape(new CylinderGeometry(radius, radius, 0.045, 18), m, 'dark', options)
      }
    } else if (item.shape === 'chesterfield') {
      const { blocks, rolls, buttons } = chesterfield(w, d, h, item.material)
      for (const b of blocks) box(...b.x, ...b.y, ...b.z, b.material)
      const place = new Matrix4().makeRotationZ(a).setPosition(...base)
      for (const { from, to, radius } of rolls) {
        const [p, q] = [new Vector3(...from), new Vector3(...to)]
        const turn = new Quaternion().setFromUnitVectors(new Vector3(0, 1, 0), q.clone().sub(p).normalize())
        this.surfaces.shape(new CylinderGeometry(radius, radius, p.distanceTo(q), 24), place.clone().multiply(new Matrix4().compose(p.add(q).multiplyScalar(0.5), turn, new Vector3(1, 1, 1))), item.material, options)
      }
      for (const [bx, by, bz] of buttons) this.surfaces.shape(new SphereGeometry(0.014, 8, 6), place.clone().multiply(new Matrix4().makeTranslation(bx, by, bz)), 'cabinet', options)
    } else if (item.shape === 'antique-table') {
      const { blocks, leg, feet } = antiqueTable(w, d, h, item.material)
      for (const b of blocks) box(...b.x, ...b.y, ...b.z, b.material)
      const place = new Matrix4().makeRotationZ(a).setPosition(...base)
      const upright = new Matrix4().makeRotationX(Math.PI / 2)
      for (const [fx, fy] of feet) {
        const foot = place.clone().multiply(new Matrix4().makeTranslation(fx, fy, 0)).multiply(upright)
        this.surfaces.shape(new LatheGeometry(leg.map(([radius, z]) => new Vector2(radius, z)), 20), foot, item.material, options)
        this.surfaces.shape(new CylinderGeometry(0.016, 0.013, 0.03, 16).translate(0, 0.015, 0), foot.clone(), 'metal', options)
      }
    } else if (item.shape === 'steel-table' || item.shape === 'steel-chair' || item.shape === 'folding-chair' || item.shape === 'blinds' || item.shape === 'radiator') {
      const { blocks, beams } = { 'steel-table': steelTable, 'steel-chair': steelChair, 'folding-chair': foldingChair, blinds, radiator }[item.shape](w, d, h, item.material)
      for (const b of blocks) box(...b.x, ...b.y, ...b.z, b.material)
      const place = new Matrix4().makeRotationZ(a).setPosition(...base)
      for (const { from, to, across, wide, thick, round: tube, material } of beams) {
        const [p, q] = [new Vector3(...from), new Vector3(...to)]
        const along = q.clone().sub(p)
        const length = along.length()
        along.divideScalar(length)
        const side = across === 'x' ? new Vector3(1, 0, 0) : new Vector3(0, 1, 0)
        side.addScaledVector(along, -side.dot(along)).normalize()
        const stand = new Matrix4().makeBasis(side, along, side.clone().cross(along)).setPosition(p.add(q).multiplyScalar(0.5))
        this.surfaces.shape(tube === true ? new CylinderGeometry(wide / 2, wide / 2, length, 10) : new BoxGeometry(wide, length, thick), place.clone().multiply(stand), material, options)
      }
    } else if (item.shape !== 'toilet') {
      for (const b of furniture(item.shape, w, d, h, item.material)) box(...b.x, ...b.y, ...b.z, b.material)
      if (item.shape === 'bed') {
        soft(duvet(w + 0.05, d * 0.7, 0.3, seed, this.detail), 0, -d * 0.15, 0.25, item.material)
        const pillows = w > 1.2 ? 2 : 1
        const wide = (w - 0.12) / pillows
        for (let i = 0; i < pillows; i++) soft(pillow(wide - 0.05, 0.42, 0.17, seed + i, this.detail), (i + 0.5) * wide - (w - 0.12) / 2, d / 2 - 0.29, 0.46, 'white')
      }
    } else {
      // Toilet: the back (y+) stands against the wall.
      box(-w / 2, w / 2, d * 0.3, d / 2, h * 0.45, h, item.material)
      round(0, -d * 0.1, h * 0.05, w * 0.92, d * 0.8, h * 0.9, item.material, true)
      round(0, -d * 0.1, h * 0.52, w * 0.95, d * 0.82, 0.035, item.material, false)
    }
  }

  private gable(given: GableRoof): void {
    const glazed = given.dormers.map((d) => windowInDormer(this.model, d))
    const roof: GableRoof = {
      ...given,
      dormers: given.dormers.map((d, i) => {
        const face = glazed[i]?.face
        return face === undefined ? d : { ...d, y: d.side === 'back' ? [face, d.y[1]] : [d.y[0], face] }
      }),
    }
    const part = this.parts.add()
    this.result.covers.push({ part, level: this.model.levels.length })
    const o: SurfaceOptions = { part, level: ROOF, receives: OUTSIDE }
    const [x0, x1] = roof.x
    const ridge: Point3 = [0, roof.ridge[0], roof.ridge[1]]
    for (const side of ['back', 'front'] as const) {
      const eave: Point3 = [0, roof[side][0], roof[side][1]]
      const long = Math.hypot(ridge[1] - eave[1], ridge[2] - eave[2])
      const d: Point3 = [0, (ridge[1] - eave[1]) / long, (ridge[2] - eave[2]) / long]
      const s = side === 'back' ? 1 : -1
      const n: Point3 = [0, -d[2] * s, d[1] * s]
      // Seen from outside, "right" is x+ at the back and x- at the front.
      const u: Point3 = [s, 0, 0]
      const left = side === 'back' ? x0 : x1
      const on = (x: number, along: number, high: number): Point3 => add(add([x, eave[1], eave[2]], d, along), n, high)
      const block = (cx: number, along: number, w: number, h: number, low: number, high: number, material: MaterialName): void => {
        this.surfaces.box(on(cx - (w / 2) * s, along - h / 2, low), times(u, w), times(d, h), times(n, high - low), material, o)
      }
      const wide = x1 - x0
      // The slope with a real hole behind every roof window and dormer, so you look into the attic.
      for (const q of around([0, wide], [0, long], openings(roof, side, long, (x) => (x - left) * s))) {
        const at = (x: number, along: number, high: number): Point3 => add(on(left, along, high), u, x)
        this.surfaces.polygon([at(q.x[0], q.y[0], 0), at(q.x[1], q.y[0], 0), at(q.x[1], q.y[1], 0), at(q.x[0], q.y[1], 0)], roof.material, o)
      }
      // Inside, the hole of a dormer runs on to where its ceiling meets the sloping one.
      for (const q of around([0, wide], [0, long], openings(roof, side, long, (x) => (x - left) * s, Infinity))) {
        const at = (x: number, along: number, high: number): Point3 => add(on(left, along, high), u, x)
        this.surfaces.box(at(q.x[0], q.y[0], -roof.thickness), times(u, q.x[1] - q.x[0]), times(d, q.y[1] - q.y[0] - (q.y[1] === long ? 0.01 : 0)), times(n, roof.thickness - 0.02), 'white', o)
      }
      // Ridge tiles and gutter.
      this.surfaces.box(on(left, long - 0.16, 0.01), times(u, wide), times(d, 0.17), times(n, 0.05), roof.material, o)
      this.surfaces.box(add([left, eave[1] - 0.13 * s, eave[2] - 0.13], u, 0), times(u, wide), [0, 0.15 * s, 0], [0, 0, 0.13], roof.gutter, o)
      for (const p of roof.panels.filter((q) => q.side === side)) {
        block(p.x, p.along, p.width, p.height, 0.09, 0.125, 'dark')
        block(p.x, p.along, p.width - 0.03, p.height - 0.03, 0.12, 0.13, 'solar')
      }
      for (const w of roof.windows.filter((q) => q.side === side)) {
        for (const end of [-1, 1]) {
          block(w.x + (end * (w.width + 0.03)) / 2, w.along, 0.09, w.height + 0.12, -0.02, 0.075, 'dark')
          block(w.x, w.along + (end * (w.height + 0.03)) / 2, w.width - 0.06, 0.09, -0.02, 0.075, 'dark')
        }
        block(w.x, w.along, w.width - 0.06, w.height - 0.06, 0.04, 0.055, 'glass')
      }
      for (const dormer of roof.dormers.filter((q) => q.side === side)) {
        const face = side === 'back' ? dormer.y[0] : dormer.y[1]
        const [z0, z1] = dormer.z
        // The sides stand on the roof: a triangle from the front to where the lid meets the tiles.
        const deep = (z: number): number => eave[1] + ((z - eave[2]) / (ridge[2] - eave[2])) * (ridge[1] - eave[1])
        const tiles = (y: number): number => eave[2] + ((y - eave[1]) / (ridge[1] - eave[1])) * (ridge[2] - eave[2])
        const sunk = 0.06
        const [foot, end] = [Math.min(z1, tiles(face) - sunk), deep(z1 + sunk)]
        for (const x of [dormer.x[0], dormer.x[1] - CHEEK]) {
          const ring = (at: number): Point3[] => [[at, face, foot], [at, face, z1], [at, end, z1]]
          const [low, high] = [ring(x), ring(x + CHEEK)]
          this.surfaces.polygon(s > 0 ? low : [...low].reverse(), dormer.material, o)
          this.surfaces.polygon(s > 0 ? [...high].reverse() : high, dormer.material, o)
          const front: Point3[] = [[x, face, foot], [x + CHEEK, face, foot], [x + CHEEK, face, z1], [x, face, z1]]
          this.surfaces.polygon(s > 0 ? front : front.reverse(), dormer.material, o)
        }
        this.surfaces.block([dormer.x[0] - 0.12, dormer.x[1] + 0.12], [dormer.y[0] - 0.1, dormer.y[1] + 0.15], [z1, z1 + 0.15], 'white', o)
        const w = dormer.x[1] - dormer.x[0] - 0.12
        const from = side === 'back' ? dormer.x[0] + 0.06 : dormer.x[1] - 0.06
        // From the inside of the front (negative) to a little outside it.
        const plate = (a: number, b: number, low: number, high: number, material: MaterialName, inner: number, outer: number): void => {
          this.surfaces.box([from + a * s, face - outer * s, low], times(u, b - a), [0, (outer - inner) * s, 0], [0, 0, high - low], material, o)
        }
        const window = glazed[roof.dormers.indexOf(dormer)]
        if (window != null) {
          // The window is in the wall of the attic; here only the boards around it, a little over its frame.
          const lap = 0.015
          const [a, b] = [(window.x[side === 'back' ? 0 : 1] - from) * s + lap, (window.x[side === 'back' ? 1 : 0] - from) * s - lap]
          plate(-0.06, w + 0.06, z0, window.z[0], dormer.material, -PLATE, 0)
          plate(0, w, window.z[1] - lap, z1 + 0.002, 'white', -PLATE, 0.004)
          plate(0, a, window.z[0], window.z[1], 'white', -PLATE, 0.004)
          plate(b, w, window.z[0], window.z[1], 'white', -PLATE, 0.004)
          continue
        }
        const low = z0 + Math.min(0.35, (z1 - z0) * 0.25)
        plate(-0.06, w + 0.06, z0, low, dormer.material, -0.08, 0)
        plate(0, w, low, low + 0.07, 'white', -0.06, 0.03)
        plate(0, w, z1 - 0.11, z1 + 0.002, 'white', -0.06, 0.03)
        const pane = w / dormer.windows
        for (let i = 0; i <= dormer.windows; i++) plate(Math.max(0, i * pane - 0.05), Math.min(w, i * pane + 0.05), low + 0.07, z1 - 0.11, 'white', -0.06, 0.03)
        for (let i = 0; i < dormer.windows; i++) plate(i * pane + 0.05, (i + 1) * pane - 0.05, low + 0.07, z1 - 0.11, 'glass', -0.01, 0.005)
      }
    }
    for (const c of roof.chimneys) this.item(c, 0, o)
  }

  private flat(roof: HouseModel['flatRoofs'][number]): void {
    const part = this.parts.add()
    const level = Math.max(0, this.model.levels.findIndex((l) => l.id === roof.level))
    this.result.covers.push({ part, level: level + 1 })
    const o: SurfaceOptions = { part, level: level + 0.9, receives: OUTSIDE }
    this.surfaces.block(roof.x, roof.y, [roof.z, roof.z + roof.thickness], roof.edge, o)
    this.surfaces.block([roof.x[0] + 0.05, roof.x[1] - 0.05], [roof.y[0] + 0.05, roof.y[1] - 0.05], [roof.z + roof.thickness, roof.z + roof.thickness + 0.012], roof.top, o)
  }

  private outside(part: number): void {
    const { ground, patches, paths, fences, items, neighbours, plants, litter } = this.model.outside
    const o: SurfaceOptions = { part, level: 0, receives: OUTSIDE }
    // The plot stands on a base, like a model on a table.
    this.surfaces.block(ground.x, ground.y, [-0.55, -0.06], 'concrete', o)
    for (const p of patches) {
      this.surfaces.block(p.x, p.y, [-0.06, p.z], p.material, o)
      if (p.material === 'grass') this.blades(p.x, p.y, p.z, o)
    }
    for (const p of paths) this.path(p, o)
    for (const f of fences) {
      const own = this.parts.add()
      const length = Math.hypot(f.to[0] - f.from[0], f.to[1] - f.from[1])
      if (length < 0.01) continue
      const t: Point3 = [(f.to[0] - f.from[0]) / length, (f.to[1] - f.from[1]) / length, 0]
      const r: Point3 = [t[1], -t[0], 0]
      this.result.fences.push({ part: own, level: 0, from: f.from, to: f.to, middle: [(f.from[0] + f.to[0]) / 2, (f.from[1] + f.to[1]) / 2], out: [r[0], r[1]], floor: 0, top: f.height })
      const options = { ...o, part: own }
      if (f.kind === 'palisade') {
        const count = Math.max(1, Math.round(length / 0.12))
        for (let i = 0; i < count; i++) {
          const [x, y] = add([f.from[0], f.from[1], 0], t, ((i + 0.5) * length) / count)
          // No two posts were hammered in as deep.
          const high = f.height - this.random() * 0.025
          const wide = length / count / 2
          const post = new LatheGeometry([[wide, 0], [wide, high - 0.02], [wide * 0.85, high], [0, high]].map(([r = 0, z = 0]) => new Vector2(r, z)), 10)
          this.surfaces.shape(post, new Matrix4().makeRotationX(Math.PI / 2).setPosition(x, y, 0), f.material, options)
        }
        continue
      }
      this.surfaces.box(add([f.from[0], f.from[1], 0.03], r, 0.02), times(t, length), times(r, -0.04), [0, 0, f.height - 0.03], f.material, options)
      const posts = Math.max(1, Math.round(length / 1.8))
      for (let i = 0; i <= posts; i++) this.surfaces.box(add(add([f.from[0], f.from[1], 0], t, (length * i) / posts - 0.035), r, 0.05), times(t, 0.07), times(r, -0.1), [0, 0, f.height + 0.05], 'metal', options)
    }
    // What is as high is cut off at the same moment, so it can share one part.
    const tops = new Map<number, number>()
    for (const item of items) {
      const top = Math.ceil((item.at[2] + item.size[2]) * 5) / 5
      const own = tops.get(top) ?? this.parts.add()
      if (!tops.has(top)) this.result.tall.push({ part: own, top })
      tops.set(top, own)
      this.item(item, 0, { ...o, part: own })
    }
    const far: SurfaceOptions = { part: this.result.neighbours, level: ROOF, receives: OUTSIDE }
    for (const n of neighbours) {
      const ring = ccw(n.profile)
      const [a, b] = n.x
      this.surfaces.polygon(ring.map(([y, z]) => [b, y, z]), 'clay', far)
      this.surfaces.polygon([...ring].reverse().map(([y, z]) => [a, y, z]), 'clay', far)
      ring.forEach(([y, z], i) => {
        const [ny, nz] = ring[(i + 1) % ring.length] ?? [y, z]
        this.surfaces.polygon([[a, y, z], [a, ny, nz], [b, ny, nz], [b, y, z]], 'clay', far)
      })
    }
    for (const p of plants) plant(this.surfaces, this.random, p, o, this.detail, p.floor, this.season)
    if (!isLittered(this.season)) return
    const swept = paths.map((p) => {
      const points = middle(p).getSpacedPoints(40)
      return { distance: (x: number, y: number) => Math.min(...points.map((c) => Math.hypot(c.x - x, c.y - y))) - p.width / 2 }
    })
    for (const l of litter) {
      const [w, d] = [l.x[1] - l.x[0], l.y[1] - l.y[0]]
      const count = Math.min(400, w * d * 3.2 * l.amount * Math.max(0.6, this.detail))
      for (let i = 0; i < count; i++) {
        const [x, y] = [l.x[0] + this.random() * w, l.y[0] + this.random() * d]
        // Nothing may stick into a wall or off the plot, and a path is kept swept.
        const room = Math.min(x - l.x[0], l.x[1] - x, y - l.y[0], l.y[1] - y, ...swept.map((p) => p.distance(x, y)))
        fallen(this.surfaces, this.random, [x, y], l.z, o, this.season, room)
      }
    }
  }

  /** A path along a line: a strip of stones that bend with it, slightly higher than the soil. */
  private path(p: HouseModel['outside']['paths'][number], o: SurfaceOptions): void {
    const curve = middle(p)
    const steps = Math.max(1, Math.round(curve.getLength() / 0.2))
    const half = p.width / 2
    const rib = (i: number): { left: Point3; right: Point3; far: number } => {
      const c = curve.getPointAt(i / steps)
      const way = curve.getTangentAt(i / steps)
      return { left: [c.x - way.y * half, c.y + way.x * half, p.z], right: [c.x + way.y * half, c.y - way.x * half, p.z], far: (curve.getLength() * i) / steps }
    }
    const low = ([x, y]: Point3): Point3 => [x, y, -0.05]
    for (let i = 0; i < steps; i++) {
      const [a, b] = [rib(i), rib(i + 1)]
      this.surfaces.polygon([a.right, b.right, b.left, a.left], p.material, o, [new Vector2(a.far, p.width), new Vector2(b.far, p.width), new Vector2(b.far, 0), new Vector2(a.far, 0)])
      this.surfaces.polygon([low(a.right), low(b.right), b.right, a.right], p.material, o)
      this.surfaces.polygon([low(b.left), low(a.left), a.left, b.left], p.material, o)
    }
  }

  private blades(x: [number, number], y: [number, number], z: number, o: SurfaceOptions): void {
    const rnd = this.random
    const count = Math.min(26000, Math.round((x[1] - x[0]) * (y[1] - y[0]) * 420 * this.detail))
    for (let i = 0; i < count; i++) {
      const px = x[0] + rnd() * (x[1] - x[0])
      const py = y[0] + rnd() * (y[1] - y[0])
      const a = rnd() * Math.PI * 2
      const w = 0.007 + rnd() * 0.006
      const h = 0.035 + rnd() * 0.04
      const lean = 0.03 * rnd()
      const c = Math.cos(a)
      const s = Math.sin(a)
      this.surfaces.leaf([new Vector3(px - c * w, py - s * w, z), new Vector3(px + c * w, py + s * w, z), new Vector3(px - s * lean, py + c * lean, z + h)], new Vector3(c * 0.35, s * 0.35, 0.9).normalize(), 'grass', o)
    }
  }
}

export function ccw(outline: Point2[]): Point2[] {
  const twice = outline.reduce((sum, [x, y], i) => {
    const [nx, ny] = outline[(i + 1) % outline.length] ?? [x, y]
    return sum + x * ny - nx * y
  }, 0)
  return twice < 0 ? [...outline].reverse() : outline
}

interface Patch { x: [number, number]; y: [number, number] }

/**
 * Holes in one slope, in metres from its left edge and up from the eave. On the outside a dormer ends where its lid meets
 * the tiles; with `ceiling`, the height of the flat ceiling, where its own ceiling meets the sloping one.
 */
function openings(roof: GableRoof, side: 'back' | 'front', long: number, across: (x: number) => number, ceiling?: number): Patch[] {
  const eave = roof[side]
  const sort = (a: number, b: number): [number, number] => (a < b ? [a, b] : [b, a])
  const windows = roof.windows.filter((w) => w.side === side).map((w): Patch => ({
    x: sort(across(w.x - w.width / 2 + 0.03), across(w.x + w.width / 2 - 0.03)), y: [w.along - w.height / 2 + 0.03, w.along + w.height / 2 - 0.03],
  }))
  const dormers = roof.dormers.filter((d) => d.side === side).map((d): Patch => {
    const byDepth = (y: number): number => ((y - eave[0]) / (roof.ridge[0] - eave[0])) * long
    const byHeight = (z: number): number => ((z - eave[1]) / (roof.ridge[1] - eave[1])) * long
    const [near, far] = sort(byDepth(d.y[0]), byDepth(d.y[1]))
    if (ceiling !== undefined) {
      const [from, to] = dormerDepth(roof, d, Math.min(dormerCeiling(d), ceiling))
      return { x: sort(across(d.x[0] + CHEEK - APART), across(d.x[1] - CHEEK + APART)), y: sort(Math.max(near, byHeight(d.z[0])), byDepth(side === 'back' ? to : from)) }
    }
    return { x: sort(across(d.x[0] + CHEEK - APART), across(d.x[1] - CHEEK + APART)), y: [Math.max(near, byHeight(d.z[0])), Math.min(far, byHeight(d.z[1]))] }
  })
  return [...windows, ...dormers].filter((p) => p.y[1] - p.y[0] > 0.05 && p.x[1] - p.x[0] > 0.05)
}

/** What is left of a rectangle around its holes, as rectangles. */
export function around(x: [number, number], y: [number, number], holes: Patch[]): Patch[] {
  const inside = (v: number, [a, b]: [number, number]): boolean => v > a && v < b
  const cuts = [...new Set([y[0], y[1], ...holes.flatMap((h) => h.y).filter((v) => inside(v, y))])].sort((a, b) => a - b)
  return cuts.slice(1).flatMap((high, i) => {
    const low = cuts[i] ?? y[0]
    const middle = (low + high) / 2
    const result: Patch[] = []
    let from = x[0]
    for (const h of holes.filter((q) => inside(middle, q.y)).sort((a, b) => a.x[0] - b.x[0])) {
      if (h.x[0] > from) result.push({ x: [from, h.x[0]], y: [low, high] })
      from = Math.max(from, h.x[1])
    }
    if (from < x[1]) result.push({ x: [from, x[1]], y: [low, high] })
    return result
  })
}

/** Where the top edge of a wall changes direction: under the ridge, and where the roof meets its full height. */
function bendsAlong(roof: GableRoof, start: number, direction: number, length: number, top: number): number[] {
  if (Math.abs(direction) < 0.001) return []
  const ys = [roof.ridge[0]]
  for (const [ey, ez] of [roof.back, roof.front]) {
    const slope = (roof.ridge[1] - ez) / (roof.ridge[0] - ey)
    ys.push(ey + (top + roof.thickness * Math.hypot(1, slope) - ez) / slope)
  }
  return ys.map((y) => (y - start) / direction).filter((s) => s > 0 && s < length).sort((a, b) => a - b)
}

/** The line through the middle of a path. */
const middle = (p: HouseModel['outside']['paths'][number]): CatmullRomCurve3 => new CatmullRomCurve3(p.line.map(([x, y]) => new Vector3(x, y, p.z)))
