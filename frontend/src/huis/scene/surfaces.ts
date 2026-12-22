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
export type InnerName = 'bark' | 'slabs'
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

const NO_LID: [number, number] = [-1000, -1000]
const up = new Vector3(0, 0, 1)

export interface Built {
  geometries: Map<SurfaceName, BufferGeometry>
  /** All baked surfaces together, for the light map. */
  bake: BufferGeometry
  atlas: number
}

export class SurfaceBuilder {
  private readonly groups = new Map<SurfaceName, Group>()
  /** Without a light map there are no rectangles to pack. */
  constructor(private readonly baked = true) {}

  private readonly rects: Rect[] = [{ width: 0.1, height: 0.1, x: 0, y: 0, w: 0, h: 0 }]

  /** A flat polygon, counter-clockwise when you look at its visible side. */
  polygon(points: Point3[], material: SurfaceName, options: SurfaceOptions): void {
    const p = points.map((q) => new Vector3(...q))
    const n = new Vector3()
    p.forEach((a, i) => {
      const b = p[(i + 1) % p.length] ?? a
      n.x += (a.y - b.y) * (a.z + b.z)
      n.y += (a.z - b.z) * (a.x + b.x)
      n.z += (a.x - b.x) * (a.y + b.y)
    })
    if (n.lengthSq() < 1e-12) return
    n.normalize()
    const flat = Math.abs(n.z) > 0.95
    const u = flat ? new Vector3(1, 0, 0) : up.clone().cross(n).normalize()
    const v = n.clone().cross(u).normalize()
    const uv = p.map((q) => new Vector2(q.dot(u), q.dot(v)))
    const minU = Math.min(...uv.map((q) => q.x))
    const minV = Math.min(...uv.map((q) => q.y))
    const width = Math.max(...uv.map((q) => q.x)) - minU
    const height = Math.max(...uv.map((q) => q.y)) - minV
    const rect = this.baked ? this.rects.push({ width, height, x: 0, y: 0, w: 0, h: 0 }) - 1 : 0
    const group = this.group(material)
    const faces = p.length === 4 && !flat ? [[0, 1, 2], [0, 2, 3]] : ShapeUtils.triangulateShape(uv, [])
    for (const face of faces) {
      for (const i of face) {
        const q = p[i]
        const t = uv[i]
        if (q === undefined || t === undefined) continue
        this.vertex(group, q, n, t, rect, [width > 0 ? (t.x - minU) / width : 0, height > 0 ? (t.y - minV) / height : 0], options)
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

  /** A curved shape made elsewhere, in house coordinates. It keeps its own normals and is not in the light map. */
  shape(geometry: BufferGeometry, matrix: Matrix4, material: SurfaceName, options: SurfaceOptions): void {
    const g = geometry.index === null ? geometry : geometry.toNonIndexed()
    g.applyMatrix4(matrix)
    const position = g.getAttribute('position')
    const normal = g.getAttribute('normal')
    const group = this.group(material)
    for (let i = 0; i < position.count; i++) {
      const q = new Vector3().fromBufferAttribute(position, i)
      this.vertex(group, q, new Vector3().fromBufferAttribute(normal, i), new Vector2(q.x, q.z), 0, [0.5, 0.5], options)
    }
    if (g !== geometry) g.dispose()
    geometry.dispose()
  }

  /** One leaf or blade: a small face with a chosen normal, so foliage is lit as a soft whole. */
  leaf(points: Vector3[], normal: Vector3, material: SurfaceName, options: SurfaceOptions): void {
    const group = this.group(material)
    for (let i = 1; i + 1 < points.length; i++) {
      for (const q of [points[0], points[i], points[i + 1]]) {
        if (q !== undefined) this.vertex(group, q, normal, new Vector2(q.x, q.y), 0, [0.5, 0.5], options)
      }
    }
  }

  /** A flat card with a drawing on it: foot left, foot right, top right, top left. */
  card(points: [Vector3, Vector3, Vector3, Vector3], normal: Vector3, material: CardName, options: SurfaceOptions): void {
    const group = this.group(material)
    for (const i of [0, 1, 2, 0, 2, 3]) {
      const q = points[i]
      if (q !== undefined) this.vertex(group, q, normal, new Vector2(i === 1 || i === 2 ? 1 : 0, i > 1 ? 1 : 0), 0, [0.5, 0.5], options)
    }
  }

  build(maxAtlas: number): Built {
    const atlas = pack(this.rects, maxAtlas)
    const geometries = new Map<SurfaceName, BufferGeometry>()
    const all: { position: number[]; normal: number[]; uv1: number[]; light: number[] } = { position: [], normal: [], uv1: [], light: [] }
    for (const [material, g] of this.groups) {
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
      geometries.set(material, geometry)
    }
    const bake = new BufferGeometry()
    bake.setAttribute('position', new BufferAttribute(new Float32Array(all.position), 3))
    bake.setAttribute('normal', new BufferAttribute(new Float32Array(all.normal), 3))
    bake.setAttribute('uv1', new BufferAttribute(new Float32Array(all.uv1), 2))
    bake.setAttribute('aLight', new BufferAttribute(new Float32Array(all.light), 2))
    return { geometries, bake, atlas }
  }

  private group(material: SurfaceName): Group {
    let group = this.groups.get(material)
    if (group === undefined) {
      group = { position: [], normal: [], uv: [], rect: [], local: [], part: [], level: [], receives: [] }
      this.groups.set(material, group)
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
