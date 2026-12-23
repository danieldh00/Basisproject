import { BufferAttribute, BufferGeometry, Matrix4, ShapeUtils, Vector2, Vector3 } from 'three'

import type { MaterialName, Point3 } from '../model/schema'
import type { CardName } from './foliage'

/**
 * Collects flat surfaces in house coordinates (x right, y to the front, z up) and turns them into one geometry per
 * material. Every surface also gets its own rectangle in a shared light map (`uv1`), filled by `bake.ts`.
 */
export const OUTSIDE = 99
/** Beyond the plot: outdoors too, but never in the light map. */
export const AROUND = 100
/** Never throws a shadow in the baked light: glass. */
export const NO_OCCLUDER = 1000

/** The materials of the house file, and those only the scene itself uses. */
/** Surfaces the scene picks itself; the house file does not know them. */
export type InnerName = 'bark' | 'slabs' | 'cap' | 'petals'
export type SurfaceName = MaterialName | CardName | InnerName

export interface SurfaceOptions {
  /** Row in the table of moving parts. */
  part: number
  /** Level index this surface hides light from; the roof is above all levels. */
  level: number
  /** Level index whose light it receives, or OUTSIDE. */
  receives: number
  /** For the lid on a wall that is cut open: visible while the cut is between these heights. */
  lid?: [number, number]
  /** A piece that moves by itself, such as a door leaf: it gets geometries of its own (`Built.pieces`). */
  own?: string
  /** Takes no part in the baked light: a ceiling, which is only there for someone who walks through the house. */
  bare?: boolean
}

interface Group {
  position: number[]
  normal: number[]
  uv: number[]
  rect: number[]
  local: number[]
  part: number[]
  level: number[]
  receives: number[]
}
interface Rect {
  width: number
  height: number
  x: number
  y: number
  w: number
  h: number
}

/** Where a flat surface lies in the light map. */
interface Face { rect: number; u: Vector3; v: Vector3; minU: number; minV: number; width: number; height: number }

const NO_LID: [number, number] = [-1000, -1000]
const up = new Vector3(0, 0, 1)

export interface Built {
  geometries: Map<SurfaceName, BufferGeometry>
  /** The same for every piece that moves by itself, by its name. */
  pieces: Map<string, Map<SurfaceName, BufferGeometry>>
  /** All baked surfaces together, for the light map. */
  bake: BufferGeometry
  atlas: number
}

export class SurfaceBuilder {
  private readonly groups = new Map<SurfaceName, Group>()
  private readonly pieces = new Map<string, Map<SurfaceName, Group>>()
  /** Without a light map there are no rectangles to pack. */
  constructor(private readonly baked = true) {}

  private readonly rects: Rect[] = [{ width: 0.1, height: 0.1, x: 0, y: 0, w: 0, h: 0 }]

  /** A flat polygon, counter-clockwise when you look at its visible side. `laid` gives the drawing its own direction. */
  polygon(points: Point3[], material: SurfaceName, options: SurfaceOptions, laid?: Vector2[]): Face | null {
    const p = points.map((q) => new Vector3(...q))
    const n = new Vector3()
    p.forEach((a, i) => {
      const b = p[(i + 1) % p.length] ?? a
      n.x += (a.y - b.y) * (a.z + b.z)
      n.y += (a.z - b.z) * (a.x + b.x)
      n.z += (a.x - b.x) * (a.y + b.y)
    })
    if (n.lengthSq() < 1e-12) return null
    n.normalize()
    const flat = Math.abs(n.z) > 0.95
    const u = flat ? new Vector3(1, 0, 0) : up.clone().cross(n).normalize()
    const v = n.clone().cross(u).normalize()
    const uv = p.map((q) => new Vector2(q.dot(u), q.dot(v)))
    const minU = Math.min(...uv.map((q) => q.x))
    const minV = Math.min(...uv.map((q) => q.y))
    const width = Math.max(...uv.map((q) => q.x)) - minU
    const height = Math.max(...uv.map((q) => q.y)) - minV
    const rect = this.baked && options.bare !== true ? this.rects.push({ width, height, x: 0, y: 0, w: 0, h: 0 }) - 1 : 0
    const group = this.group(material, options)
    const faces = p.length === 4 && !flat ? [[0, 1, 2], [0, 2, 3]] : ShapeUtils.triangulateShape(uv, [])
    for (const face of faces) {
      for (const i of face) {
        const q = p[i]
        const t = uv[i]
        if (q === undefined || t === undefined) continue
        this.vertex(group, q, n, laid?.[i] ?? t, rect, [width > 0 ? (t.x - minU) / width : 0, height > 0 ? (t.y - minV) / height : 0], options)
      }
    }
    return { rect, u, v, minU, minV, width, height }
  }

  /**
   * A box with round edges, as nothing in a real room is as sharp as a knife: the edge catches the light. `steps` pieces
   * make one round edge. The underside stays flat and sharp, because it stands on something.
   */
  rounded(corner: Point3, a: Point3, b: Point3, c: Point3, radius: number, steps: number, material: SurfaceName, options: SurfaceOptions): void {
    const [o, ea, eb, ec] = [corner, a, b, c].map((q) => new Vector3(...q)) as [Vector3, Vector3, Vector3, Vector3]
    const [la, lb, lc] = [ea.length(), eb.length(), ec.length()]
    const r = Math.min(radius, la * 0.45, lb * 0.45, lc * 0.9)
    const [na, nb, nc] = [ea.clone().normalize(), eb.clone().normalize(), ec.clone().normalize()]
    const at = (x: number, y: number, z: number): Vector3 => o.clone().addScaledVector(na, x).addScaledVector(nb, y).addScaledVector(nc, z)
    const point = (q: Vector3): Point3 => [q.x, q.y, q.z]
    const face = (...q: Vector3[]): Face | null => this.polygon(q.map(point), material, options)
    const [x0, x1, y0, y1, z1] = [r, la - r, r, lb - r, lc - r]
    const top = face(at(x0, y0, lc), at(x1, y0, lc), at(x1, y1, lc), at(x0, y1, lc))
    face(at(0, 0, 0), at(0, lb, 0), at(la, lb, 0), at(la, 0, 0))
    const sides = [
      face(at(x0, 0, 0), at(x1, 0, 0), at(x1, 0, z1), at(x0, 0, z1)),
      face(at(la, y0, 0), at(la, y1, 0), at(la, y1, z1), at(la, y0, z1)),
      face(at(x1, lb, 0), at(x0, lb, 0), at(x0, lb, z1), at(x1, lb, z1)),
      face(at(0, y1, 0), at(0, y0, 0), at(0, y0, z1), at(0, y1, z1)),
    ]
    const out = [nb.clone().negate(), na, nb, na.clone().negate()]
    const inner: [number, number][] = [[x0, y0], [x1, y0], [x1, y1], [x0, y1]]
    const group = this.group(material, options)
    const put = (middle: Vector3, n: Vector3, from: Face | null): void => {
      const q = middle.clone().addScaledVector(n, r)
      const t = from === null ? new Vector2() : new Vector2(q.dot(from.u), q.dot(from.v))
      const part = (value: number, low: number, size: number): number => (size > 0 ? Math.min(1, Math.max(0, (value - low) / size)) : 0)
      this.vertex(group, q, n, t, from?.rect ?? 0, from === null ? [0.5, 0.5] : [part(t.x, from.minU, from.width), part(t.y, from.minV, from.height)], options)
    }
    const strip = (p: Vector3, q: Vector3, from: Vector3, to: Vector3, light: Face | null): void => {
      const lean = (k: number): Vector3 => from.clone().multiplyScalar(Math.cos((k * Math.PI) / 2)).addScaledVector(to, Math.sin((k * Math.PI) / 2))
      for (let i = 0; i < steps; i++) {
        const [n0, n1] = [lean(i / steps), lean((i + 1) / steps)]
        for (const [m, n] of [[p, n0], [q, n0], [q, n1], [p, n0], [q, n1], [p, n1]] as const) put(m, n, light)
      }
    }
    for (let i = 0; i < 4; i++) {
      const j = (i + 1) % 4
      const [p, q, n, m] = [inner[i], inner[j], out[i], out[j]]
      const side = sides[i] ?? null
      if (p === undefined || q === undefined || n === undefined || m === undefined) continue
      // Along the top of this side, and up the corner to the next one.
      strip(at(p[0], p[1], z1), at(q[0], q[1], z1), n, nc, top)
      strip(at(q[0], q[1], z1), at(q[0], q[1], 0), n, m, side)
      const heart = at(q[0], q[1], z1)
      const ball = (s: number, t: number): Vector3 => {
        const [turn, rise] = [(s * Math.PI) / 2, (t * Math.PI) / 2]
        return n.clone().multiplyScalar(Math.cos(turn) * Math.cos(rise)).addScaledVector(m, Math.sin(turn) * Math.cos(rise)).addScaledVector(nc, Math.sin(rise))
      }
      for (let k = 0; k < steps; k++) {
        for (let h = 0; h < steps; h++) {
          const [s0, s1, t0, t1] = [k / steps, (k + 1) / steps, h / steps, (h + 1) / steps]
          for (const [s, t] of [[s0, t0], [s1, t0], [s1, t1]] as const) put(heart, ball(s, t), top)
          if (h + 1 < steps) for (const [s, t] of [[s0, t0], [s1, t1], [s0, t1]] as const) put(heart, ball(s, t), top)
        }
      }
    }
  }

  /** A box from a corner and three edges; `skip` leaves out faces nobody sees. */
  box(corner: Point3, a: Point3, b: Point3, c: Point3, material: SurfaceName, options: SurfaceOptions, skip: ('bottom' | 'back')[] = []): void {
    const at = (i: number, j: number, k: number): Point3 => [
      corner[0] + a[0] * i + b[0] * j + c[0] * k,
      corner[1] + a[1] * i + b[1] * j + c[1] * k,
      corner[2] + a[2] * i + b[2] * j + c[2] * k,
    ]
    if (!skip.includes('bottom')) this.polygon([at(0, 0, 0), at(0, 1, 0), at(1, 1, 0), at(1, 0, 0)], material, options)
    this.polygon([at(0, 0, 1), at(1, 0, 1), at(1, 1, 1), at(0, 1, 1)], material, options)
    this.polygon([at(0, 0, 0), at(1, 0, 0), at(1, 0, 1), at(0, 0, 1)], material, options)
    if (!skip.includes('back')) this.polygon([at(1, 1, 0), at(0, 1, 0), at(0, 1, 1), at(1, 1, 1)], material, options)
    this.polygon([at(0, 1, 0), at(0, 0, 0), at(0, 0, 1), at(0, 1, 1)], material, options)
    this.polygon([at(1, 0, 0), at(1, 1, 0), at(1, 1, 1), at(1, 0, 1)], material, options)
  }

  block(x: [number, number], y: [number, number], z: [number, number], material: SurfaceName, options: SurfaceOptions): void {
    this.box([x[0], y[0], z[0]], [x[1] - x[0], 0, 0], [0, y[1] - y[0], 0], [0, 0, z[1] - z[0]], material, options)
  }

  /** A curved shape made elsewhere, in house coordinates. It keeps its own normals and is not in the light map. The weave of `cloth` runs on over its top. */
  shape(geometry: BufferGeometry, matrix: Matrix4, material: SurfaceName, options: SurfaceOptions, cloth = false): void {
    const g = geometry.index === null ? geometry : geometry.toNonIndexed()
    g.applyMatrix4(matrix)
    const position = g.getAttribute('position')
    const normal = g.getAttribute('normal')
    const group = this.group(material, options)
    for (let i = 0; i < position.count; i++) {
      const q = new Vector3().fromBufferAttribute(position, i)
      this.vertex(group, q, new Vector3().fromBufferAttribute(normal, i), cloth ? new Vector2(q.x + q.z * 0.5, q.y + q.z) : new Vector2(q.x, q.z), 0, [0.5, 0.5], options)
    }
    if (g !== geometry) g.dispose()
    geometry.dispose()
  }

  /** One leaf or blade: a small face with a chosen normal, so foliage is lit as a soft whole. */
  leaf(points: Vector3[], normal: Vector3, material: SurfaceName, options: SurfaceOptions, colour?: Vector2): void {
    const group = this.group(material, options)
    for (let i = 1; i + 1 < points.length; i++) {
      for (const q of [points[0], points[i], points[i + 1]]) {
        if (q !== undefined) this.vertex(group, q, normal, colour ?? new Vector2(q.x, q.y), 0, [0.5, 0.5], options)
      }
    }
  }

  /** A flat card with a drawing on it: foot left, foot right, top right, top left. */
  card(points: [Vector3, Vector3, Vector3, Vector3], normal: Vector3, material: CardName, options: SurfaceOptions): void {
    const group = this.group(material, options)
    for (const i of [0, 1, 2, 0, 2, 3]) {
      const q = points[i]
      if (q !== undefined) this.vertex(group, q, normal, new Vector2(i === 1 || i === 2 ? 1 : 0, i > 1 ? 1 : 0), 0, [0.5, 0.5], options)
    }
  }

  build(maxAtlas: number): Built {
    const atlas = pack(this.rects, maxAtlas)
    const geometries = new Map<SurfaceName, BufferGeometry>()
    const all: { position: number[]; normal: number[]; uv1: number[]; light: number[] } = { position: [], normal: [], uv1: [], light: [] }
    const pieces: Built['pieces'] = new Map([...this.pieces.keys()].map((own) => [own, new Map()]))
    const lists = [{ groups: this.groups, into: geometries }, ...[...this.pieces].map(([own, groups]) => ({ groups, into: pieces.get(own) ?? geometries }))]
    for (const { into, material, g } of lists.flatMap(({ groups, into }) => [...groups].map(([material, g]) => ({ into, material, g })))) {
      const count = g.rect.length
      const uv1 = new Float32Array(count * 2)
      for (let i = 0; i < count; i++) {
        const rect = this.rects[g.rect[i] ?? 0]
        if (rect === undefined) continue
        uv1[i * 2] = (rect.x + (g.local[i * 2] ?? 0) * rect.w) / atlas
        uv1[i * 2 + 1] = (rect.y + (g.local[i * 2 + 1] ?? 0) * rect.h) / atlas
        const baked = (g.rect[i] ?? 0) > 0 && (g.part[i * 4 + 1] ?? 0) <= NO_LID[0]
        if (this.baked && (baked || material === 'leaves')) {
          for (let k = 0; k < 3; k++) {
            all.position.push(g.position[i * 3 + k] ?? 0)
            all.normal.push(g.normal[i * 3 + k] ?? 0)
          }
          all.uv1.push(uv1[i * 2] ?? 0, uv1[i * 2 + 1] ?? 0)
          all.light.push(material === 'glass' ? NO_OCCLUDER : (g.level[i] ?? 0), baked ? (g.receives[i] ?? 0) : -1)
        }
      }
      const geometry = new BufferGeometry()
      geometry.setAttribute('position', new BufferAttribute(new Float32Array(g.position), 3))
      geometry.setAttribute('normal', new BufferAttribute(new Float32Array(g.normal), 3))
      geometry.setAttribute('uv', new BufferAttribute(new Float32Array(g.uv), 2))
      geometry.setAttribute('uv1', new BufferAttribute(uv1, 2))
      geometry.setAttribute('aPart', new BufferAttribute(new Float32Array(g.part), 4))
      into.set(material, geometry)
    }
    const bake = new BufferGeometry()
    bake.setAttribute('position', new BufferAttribute(new Float32Array(all.position), 3))
    bake.setAttribute('normal', new BufferAttribute(new Float32Array(all.normal), 3))
    bake.setAttribute('uv1', new BufferAttribute(new Float32Array(all.uv1), 2))
    bake.setAttribute('aLight', new BufferAttribute(new Float32Array(all.light), 2))
    return { geometries, pieces, bake, atlas }
  }

  private group(material: SurfaceName, { own }: SurfaceOptions): Group {
    let groups = own === undefined ? this.groups : this.pieces.get(own)
    if (groups === undefined) this.pieces.set(own ?? '', groups = new Map())
    let group = groups.get(material)
    if (group === undefined) {
      group = { position: [], normal: [], uv: [], rect: [], local: [], part: [], level: [], receives: [] }
      groups.set(material, group)
    }
    return group
  }

  private vertex(g: Group, p: Vector3, n: Vector3, uv: Vector2, rect: number, local: [number, number], o: SurfaceOptions): void {
    // Three.js has y up: (x, y, z) in the house is (x, z, -y) in the scene.
    g.position.push(p.x, p.z, -p.y)
    g.normal.push(n.x, n.z, -n.y)
    g.uv.push(uv.x, uv.y)
    g.rect.push(rect)
    g.local.push(local[0], local[1])
    const lid = o.lid ?? NO_LID
    g.part.push(o.part, lid[0], lid[1], o.receives === AROUND ? 2 : o.receives === OUTSIDE ? 1 : 0)
    g.level.push(o.level)
    g.receives.push(o.receives)
  }
}

const PAD = 2

/** Shelf packing, with as many texels per metre as fit. Returns the side of the square. */
export function pack(rects: Rect[], max: number): number {
  const order = [...rects].sort((a, b) => b.height - a.height)
  for (let density = 40; density > 1; density *= 0.93) {
    let x = 0
    let y = 0
    let shelf = 0
    let fits = true
    for (const r of order) {
      r.w = Math.min(max - 2 * PAD, Math.max(1, Math.ceil(r.width * density)))
      r.h = Math.min(max - 2 * PAD, Math.max(1, Math.ceil(r.height * density)))
      if (x + r.w + 2 * PAD > max) {
        x = 0
        y += shelf
        shelf = 0
      }
      shelf = Math.max(shelf, r.h + 2 * PAD)
      if (y + shelf > max) {
        fits = false
        break
      }
      r.x = x + PAD
      r.y = y + PAD
      x += r.w + 2 * PAD
    }
    if (fits) break
  }
  return max
}
