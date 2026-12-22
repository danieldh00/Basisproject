import type { HouseModel, MaterialName, Point2, Point3 } from '../model/schema'
import { contains } from '../model/rooms'
import { ccw } from './house'
import type { Parts } from './parts'
import { hedge, plant, undergrowth, verge, type Season } from './plants'
import { seeded } from './random'
import { AROUND, SurfaceBuilder, type SurfaceOptions } from './surfaces'

/** Something around the plot that steps aside when it stands between the viewer and the house. */
export interface Aside {
  part: number
  /** Circles on the ground that together cover it. */
  spots: { at: Point2; radius: number }[]
  top: number
  /** Houses are never gone, only cut open: this is the highest place where that can be. Null for trees, which do fade. */
  eave: number | null
  /** Never makes way for the house from outside. */
  keep: boolean
  /** Built against the house, so cut at the same height as an open floor. */
  attached: boolean
}

type Around = HouseModel['outside']['around']
type Block = Around['houses'][number]

/** Under the plot, so that always lies on top. */
const GROUND = -0.04
const REACH = 190
const PITCH = 2.75
/** Parts of the table that stay free. */
const SPARE = 6

const corners = (b: Block, grow = 0): Point2[] => {
  const a = (b.turn * Math.PI) / 180
  const [w, d] = [b.size[0] / 2 + grow, b.size[1] / 2 + grow]
  return ([[-w, -d], [w, -d], [w, d], [-w, d]] as Point2[]).map(([x, y]) => [b.at[0] + x * Math.cos(a) - y * Math.sin(a), b.at[1] + x * Math.sin(a) + y * Math.cos(a)])
}
/** Whether two blocks touch: no side of either has the other completely outside. */
function touch(a: Point2[], b: Point2[]): boolean {
  return [a, b].every((ring) => ring.every((p, i) => {
    const q = ring[(i + 1) % 4] ?? p
    const n: Point2 = [q[1] - p[1], p[0] - q[0]]
    const along = (list: Point2[]): number[] => list.map((r) => r[0] * n[0] + r[1] * n[1])
    const [s, t] = [along(a), along(b)]
    return Math.max(...s) >= Math.min(...t) && Math.max(...t) >= Math.min(...s)
  }))
}

/** The street, houses and trees around the plot. It has its own surfaces, because it is not in the light map of the house. */
export class Around3D {
  readonly surfaces = new SurfaceBuilder(false)
  readonly asides: Aside[] = []
  private readonly random = seeded(23)

  constructor(model: HouseModel, private readonly parts: Parts, private readonly detail: number, season: Season = 'leaf') {
    const { around, ground } = model.outside
    const still: SurfaceOptions = { part: parts.add(), level: 0, receives: AROUND }
    this.surfaces.polygon(Array.from({ length: 48 }, (_, i): Point3 => {
      const a = (i / 48) * Math.PI * 2
      return [Math.cos(a) * REACH, Math.sin(a) * REACH, GROUND]
    }), 'grass', still)
    const kinds = [...new Set(around.land.map((piece) => piece.material))]
    around.land.forEach((piece) => {
      // Every material a little higher than the last, so two that overlap do not flicker.
      const z = GROUND + 0.008 + kinds.indexOf(piece.material) * 0.004
      this.surfaces.polygon(ccw(piece.outline).map(([x, y]): Point3 => [x, y, z]), piece.material === 'concrete' ? 'slabs' : piece.material, still)
      if (piece.material === 'soil') this.grow(piece.outline, still)
    })
    const plot: Point2[] = [[ground.x[0], ground.y[0]], [ground.x[1], ground.y[0]], [ground.x[1], ground.y[1]], [ground.x[0], ground.y[1]]]
    for (const row of rows(around.houses)) {
      const part = this.own(still.part)
      for (const b of row) this.house(b, { ...still, part })
      if (part === still.part) continue
      const top = Math.max(...row.map((b) => b.ridge ?? b.eave))
      this.asides.push({
        part,
        spots: row.map((b) => ({ at: b.at, radius: Math.hypot(b.size[0], b.size[1]) / 2 })),
        top,
        eave: Math.min(...row.map((b) => b.eave)) - 0.05,
        keep: false,
        attached: row.some((b) => touch(corners(b), plot)),
      })
    }
    for (const b of around.borders) {
      if (b.kind === 'hedge') hedge(this.surfaces, this.random, b.from, b.to, b.height, still, detail)
      else {
        this.fence(b.from, b.to, b.height, still)
        const away = Math.hypot(b.from[0] + b.to[0], b.from[1] + b.to[1]) / 2
        if (away < 32) verge(this.surfaces, this.random, b.from, b.to, still, detail)
      }
    }
    const far = (p: Point2): number => Math.hypot(p[0], p[1])
    for (const t of [...around.trees].sort((a, b) => far(a.at) - far(b.at))) {
      const part = t.height < 4 || far(t.at) > 45 ? still.part : this.own(still.part)
      // What stands far away is seen small, so it needs fewer leaves.
      const fewer = detail * Math.min(1, Math.max(0.3, 22 / Math.max(1, far(t.at))))
      plant(this.surfaces, this.random, { ...t, blossom: false }, { ...still, part }, fewer, 0, season)
      if (part !== still.part) this.asides.push({ part, spots: [{ at: t.at, radius: t.radius }], top: t.height, eave: null, attached: false, keep: t.keep })
    }
  }

  private own(otherwise: number): number {
    return this.parts.free > SPARE ? this.parts.add() : otherwise
  }

  /** Undergrowth on open soil: close together near the house, thinner further away. */
  private grow(outline: Point2[], o: SurfaceOptions): void {
    const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
    const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)]
    const away = Math.hypot((x0 + x1) / 2, (y0 + y1) / 2)
    const count = Math.min(420, (x1 - x0) * (y1 - y0) * 2.6 * this.detail * Math.min(1, 20 / Math.max(1, away)))
    for (let i = 0; i < count; i++) {
      const at: Point2 = [x0 + this.random() * (x1 - x0), y0 + this.random() * (y1 - y0)]
      if (contains(outline, at)) undergrowth(this.surfaces, this.random, at, o)
    }
  }

  /** Boards between concrete posts, with a rail on top. */
  private fence(from: Point2, to: Point2, height: number, o: SurfaceOptions): void {
    const length = Math.hypot(to[0] - from[0], to[1] - from[1])
    if (length < 0.1) return
    const t: Point3 = [(to[0] - from[0]) / length, (to[1] - from[1]) / length, 0]
    const box = (start: number, long: number, thick: number, low: number, high: number, material: MaterialName): void => {
      const c: Point3 = [from[0] + t[0] * start - (t[1] * thick) / 2, from[1] + t[1] * start + (t[0] * thick) / 2, low]
      this.surfaces.box(c, [t[0] * long, t[1] * long, 0], [t[1] * thick, -t[0] * thick, 0], [0, 0, high - low], material, o, ['bottom'])
    }
    const panels = Math.max(1, Math.round(length / 1.85))
    const wide = length / panels
    for (let i = 0; i < panels; i++) {
      // No two panels are exactly as high.
      const top = height - 0.06 - this.random() * 0.05
      box(i * wide + 0.05, wide - 0.1, 0.035, 0.22, top, 'far-wood')
      box(i * wide + 0.05, wide - 0.1, 0.05, -0.03, 0.22, 'concrete')
      box(i * wide + 0.05, wide - 0.1, 0.075, top, top + 0.03, 'far-wood')
    }
    for (let i = 0; i <= panels; i++) box(i * wide - 0.05, 0.1, 0.1, -0.03, height, 'concrete')
  }

  /** A quiet house: walls, windows, a roof with an edge, and a chimney. */
  private house(b: Block, o: SurfaceOptions): void {
    const a = (b.turn * Math.PI) / 180
    const [w, d] = [b.size[0] / 2, b.size[1] / 2]
    const at = (x: number, y: number, z: number): Point3 => [b.at[0] + x * Math.cos(a) - y * Math.sin(a), b.at[1] + x * Math.sin(a) + y * Math.cos(a), z]
    const face = (points: [number, number, number][], material: MaterialName): void => {
      this.surfaces.polygon(points.map((p) => at(...p)), material, o)
    }
    const block = (x: [number, number], y: [number, number], z: [number, number], material: MaterialName): void => {
      const c = at(x[0], y[0], z[0])
      const [p, q] = [at(x[1], y[0], z[0]), at(x[0], y[1], z[0])]
      this.surfaces.box(c, [p[0] - c[0], p[1] - c[1], 0], [q[0] - c[0], q[1] - c[1], 0], [0, 0, z[1] - z[0]], material, o, ['bottom'])
    }
    const { eave, ridge } = b
    // The closed inside, seen when the house is cut open.
    this.surfaces.polygon(corners(b, -0.01).map(([x, y]): Point3 => [x, y, GROUND]), 'concrete', { ...o, lid: [GROUND, eave - 0.02] })
    if (ridge === undefined) {
      block([-w, w], [-d, d], [GROUND, eave - 0.18], 'far-brick')
      block([-w - 0.06, w + 0.06], [-d - 0.06, d + 0.06], [eave - 0.18, eave], 'white')
      block([-w + 0.02, w - 0.02], [-d + 0.02, d - 0.02], [eave, eave + 0.012], 'roofing')
      return
    }
    for (const s of [-1, 1]) {
      face([[-w * s, -d * s, GROUND], [w * s, -d * s, GROUND], [w * s, -d * s, eave], [-w * s, -d * s, eave]], 'far-brick')
      face([[w * s, -d * s, GROUND], [w * s, d * s, GROUND], [w * s, d * s, eave], [w * s, 0, ridge], [w * s, -d * s, eave]], 'far-brick')
      // The slope runs on a little past the wall and ends in a gutter.
      const steep = (ridge - eave) / d
      const over = 0.32
      const [low, y] = [eave - over * steep, -(d + over) * s]
      face([[-w * s, y, low + 0.14], [w * s, y, low + 0.14], [w * s, 0, ridge + 0.14], [-w * s, 0, ridge + 0.14]], 'far-roof')
      face([[w * s, y, low], [w * s, 0, ridge], [w * s, 0, ridge + 0.14], [w * s, y, low + 0.14]], 'white')
      face([[-w * s, 0, ridge], [-w * s, y, low], [-w * s, y, low + 0.14], [-w * s, 0, ridge + 0.14]], 'white')
      block([-w, w], s > 0 ? [y - 0.1, y + 0.02] : [y - 0.02, y + 0.1], [low, low + 0.15], 'white')
      this.windows(w, d, s, eave, block)
    }
    for (const q of b.dormers) {
      const s = q.side === 'back' ? -1 : 1
      const steep = (ridge - eave) / d
      const low = q.top - 1.35
      const deep = (z: number): number => Math.max(0.05, Math.min(d - 0.1, (ridge - z) / steep))
      const [inner, face] = [deep(q.top), deep(low)]
      const span = (from: number, to: number): [number, number] => (s > 0 ? [from, to] : [-to, -from])
      block(q.x, span(inner, face), [low, q.top], 'white')
      block([q.x[0] - 0.08, q.x[1] + 0.08], span(inner, face + 0.12), [q.top, q.top + 0.1], 'roofing')
      block([q.x[0] + 0.12, q.x[1] - 0.12], span(face - 0.05, face + 0.02), [low + 0.4, q.top - 0.12], 'far-glass')
    }
    const x = w - 0.8
    block([x - 0.28, x + 0.28], [-0.3, 0.3], [ridge - 0.5, ridge + 0.75], 'far-brick')
  }

  private windows(w: number, d: number, s: number, eave: number, block: (x: [number, number], y: [number, number], z: [number, number], material: MaterialName) => void): void {
    // One home per six metres or so, each with a door and a wide window below and two windows above.
    const homes = Math.max(1, Math.round((2 * w) / 6))
    const wide = (2 * w) / homes
    const rnd = this.random
    /** From inside the wall to `depth` in front of it; the deeper one also starts deeper, so no two faces coincide. */
    const out = (depth: number): [number, number] => (s > 0 ? [-d - depth, -d + 0.02 + depth] : [d - 0.02 - depth, d + depth])
    const pane = (x0: number, x1: number, z0: number, z1: number, lights: number): void => {
      block([x0, x1], out(0.03), [z0, z1], 'white')
      const each = (x1 - x0 - 0.06) / lights
      for (let i = 0; i < lights; i++) {
        const [a, b] = [x0 + 0.06 + i * each, x0 + i * each + each]
        block([a, b], out(0.04), [z0 + 0.07, z1 - 0.07], 'far-glass')
        // A curtain drawn aside, or a blind halfway down.
        const kind = rnd()
        if (kind < 0.35) block(i === 0 ? [a - 0.002, a + 0.18] : [b - 0.18, b + 0.002], out(0.043), [z0 + 0.068, z1 - 0.068], 'fabric')
        else if (kind < 0.6) block([a - 0.002, b + 0.002], out(0.043), [z1 - 0.07 - (z1 - z0) * (0.15 + rnd() * 0.3), z1 - 0.068], 'fabric')
      }
      block([x0 - 0.05, x1 + 0.05], out(0.1), [z0 - 0.07, z0], 'dark')
      block([x0 - 0.05, x1 + 0.05], out(0.008), [z1, z1 + 0.1], 'dark')
    }
    for (let i = 0; i < homes; i++) {
      const x = -w + i * wide
      const [a, b] = [x + wide * 0.1, x + wide * 0.9]
      if (eave > 2.4) {
        const doors: MaterialName[] = ['trim', 'dark', 'wood', 'white', 'cabinet']
        block([a, a + 1], out(0.03), [0.05, 2.3], 'white')
        block([a + 0.07, a + 0.93], out(0.05), [0.08, 2.23], doors[Math.floor(rnd() * doors.length)] ?? 'trim')
        block([a + 0.27, a + 0.73], out(0.058), [1.25, 1.95], 'far-glass')
        block([a - 0.1, a + 1.1], out(0.5), [-0.03, 0.05], 'concrete')
        if (s > 0 || rnd() < 0.5) pane(a + 1.5, b, 0.75, 2.3, 3)
        else pane(a + 1.5, b, 0.12, 2.3, 2)
      }
      if (eave > PITCH + 2) {
        const top = Math.min(PITCH + 2.3, eave - 0.25)
        pane(a, a + wide * 0.33, PITCH + 0.95, top, 2)
        pane(b - wide * 0.33, b, PITCH + 0.95, top, 2)
      }
      // The rain pipe between two homes.
      block([x + 0.1, x + 0.18], out(0.1), [GROUND, eave - 0.1], 'metal')
    }
  }
}

/** Blocks that touch, together. */
function rows(blocks: Block[]): Block[][] {
  const left = new Set(blocks)
  const result: Block[][] = []
  for (const first of blocks) {
    if (!left.delete(first)) continue
    const row = [first]
    for (const b of row) {
      const ring = corners(b, 0.15)
      for (const other of [...left]) {
        if (!touch(ring, corners(other))) continue
        left.delete(other)
        row.push(other)
      }
    }
    result.push(row)
  }
  const far = (row: Block[]): number => Math.min(...row.map((b) => Math.hypot(b.at[0], b.at[1])))
  return result.sort((a, b) => far(a) - far(b))
}
