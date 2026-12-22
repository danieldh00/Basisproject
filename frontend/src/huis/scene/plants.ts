import { ConeGeometry, CylinderGeometry, IcosahedronGeometry, Matrix4, Quaternion, Vector3 } from 'three'

import type { Point2 } from '../model/schema'
import type { SurfaceBuilder, SurfaceOptions } from './surfaces'

export interface Plant { kind: 'shrub' | 'tree' | 'conifer'; at: Point2; radius: number; height: number; blossom: boolean }
interface Ball { x: number; y: number; z: number; r: number }

const UP = new Vector3(0, 0, 1)

/** One leaf or flower at `c`, lying roughly along the surface that points to `n`. */
function leaf(surfaces: SurfaceBuilder, rnd: () => number, c: Vector3, n: Vector3, size: number, flower: boolean, o: SurfaceOptions): void {
  const loose = (): Vector3 => new Vector3(rnd() - 0.5, rnd() - 0.5, rnd() - 0.5)
  const across = loose().cross(n).normalize()
  const along = n.clone().multiplyScalar(0.55).add(loose()).cross(across).normalize()
  surfaces.leaf(
    [c.clone().addScaledVector(along, -size), c.clone().addScaledVector(across, size * 0.5), c.clone().addScaledVector(along, size), c.clone().addScaledVector(across, -size * 0.5)],
    n.clone().add(new Vector3(0, 0, 0.35)).normalize(),
    flower ? 'blossom' : 'leaves',
    o,
  )
}

function branch(surfaces: SurfaceBuilder, from: Vector3, to: Vector3, thick: number, thin: number, o: SurfaceOptions): void {
  const way = to.clone().sub(from)
  const geometry = new CylinderGeometry(thin, thick, way.length(), 7, 1, true)
  const turn = new Quaternion().setFromUnitVectors(new Vector3(0, 1, 0), way.clone().normalize())
  surfaces.shape(geometry, new Matrix4().compose(from.clone().addScaledVector(way, 0.5), turn, new Vector3(1, 1, 1)), 'far-wood', o)
}

/** A shrub or tree made of loose leaves on several overlapping balls, for an uneven outline that is lit as one soft whole. */
export function plant(surfaces: SurfaceBuilder, rnd: () => number, p: Plant, o: SurfaceOptions, detail: number, floor = 0): void {
  const [x, y] = p.at
  if (p.kind === 'conifer') {
    conifer(surfaces, rnd, p, o, detail, floor)
    return
  }
  const tree = p.kind === 'tree'
  // Leaves of a large tree are drawn larger, so it does not need more of them.
  const large = Math.max(1, Math.pow(p.radius / 1.1, 0.85))
  const tall = tree ? Math.min(p.radius * 1.15, p.height * 0.4) : p.height * 0.58
  const middle = floor + (tree ? p.height - tall : p.height * 0.42)
  const balls: Ball[] = Array.from({ length: tree ? 12 : 7 }, (_, i) => {
    const a = i * 2.4 + rnd()
    const k = i === 0 ? 0 : tree ? 0.42 + rnd() * 0.22 : 0.45
    return {
      x: Math.cos(a) * p.radius * k, y: Math.sin(a) * p.radius * k, z: (rnd() - 0.42) * tall * k * (tree ? 1.9 : 1), r: i === 0 ? (tree ? 0.62 : 0.78) : (tree ? 0.34 : 0.45) + rnd() * 0.18,
    }
  })
  if (tree) {
    const foot = new Vector3(x, y, floor)
    const fork = new Vector3(x, y, middle - tall * 0.45)
    const thick = 0.03 + p.height * 0.017
    branch(surfaces, foot, fork, thick, thick * 0.7, o)
    for (const b of balls.slice(0, 7)) branch(surfaces, fork, new Vector3(x + b.x, y + b.y, middle + b.z), thick * 0.55, thick * 0.15, o)
    // A closed inside, so the sky does not shine through the whole crown.
    for (const b of balls) {
      const r = b.r * 0.74
      const at = new Matrix4().makeTranslation(x + b.x, y + b.y, middle + b.z).multiply(new Matrix4().makeRotationZ(rnd() * 6)).multiply(new Matrix4().makeScale(p.radius * r, p.radius * r, tall * r))
      surfaces.shape(new IcosahedronGeometry(1, 1), at, 'leaves', o)
    }
  }
  const count = Math.round((tree ? 4200 : 1500) * Math.min(1.6, p.radius * p.radius * 2 + 0.35) * detail)
  for (let i = 0; i < count; i++) {
    const ball = balls[Math.floor(rnd() * balls.length)]
    if (ball === undefined) continue
    const n = new Vector3(rnd() * 2 - 1, rnd() * 2 - 1, rnd() * 2 - 1)
    if (n.lengthSq() > 1 || n.lengthSq() < 0.01) continue
    n.normalize()
    const deep = ball.r * (0.72 + rnd() * 0.32)
    const c = new Vector3(x + ball.x + n.x * p.radius * deep, y + ball.y + n.y * p.radius * deep, Math.max(floor + 0.03, middle + ball.z + n.z * tall * deep))
    const flower = p.blossom && rnd() < 0.13
    leaf(surfaces, rnd, c, n, (0.035 + rnd() * 0.03) * large * (tree ? 1.35 : 1) * (flower ? 0.8 : 1), flower, o)
  }
}

function conifer(surfaces: SurfaceBuilder, rnd: () => number, p: Plant, o: SurfaceOptions, detail: number, floor: number): void {
  const [x, y] = p.at
  const base = p.height * 0.1
  branch(surfaces, new Vector3(x, y, floor), new Vector3(x, y, floor + p.height * 0.9), 0.05 + p.height * 0.014, 0.03, o)
  surfaces.shape(new ConeGeometry(p.radius * 0.7, p.height - base, 12, 1), new Matrix4().makeTranslation(x, y, floor + base + (p.height - base) / 2).multiply(new Matrix4().makeRotationX(Math.PI / 2)), 'leaves', o)
  const count = Math.round(5200 * Math.min(1.5, p.radius * 0.6) * detail)
  for (let i = 0; i < count; i++) {
    // More towards the wide foot, in tiers that hang down a little.
    const t = 1 - Math.sqrt(rnd())
    const tier = (t * 11) % 1
    const r = p.radius * (1 - t) * (0.78 + 0.3 * (1 - tier)) * (0.8 + rnd() * 0.22)
    const a = rnd() * Math.PI * 2
    const n = new Vector3(Math.cos(a), Math.sin(a), 0.45).normalize()
    leaf(surfaces, rnd, new Vector3(x + Math.cos(a) * r, y + Math.sin(a) * r, floor + base + t * (p.height - base) - r * 0.12), n, 0.09 + rnd() * 0.07, false, o)
  }
}

/** A clipped hedge: a dark core with leaves all over it. */
export function hedge(surfaces: SurfaceBuilder, rnd: () => number, from: Point2, to: Point2, height: number, o: SurfaceOptions, detail: number): void {
  const a = new Vector3(from[0], from[1], 0)
  const way = new Vector3(to[0], to[1], 0).sub(a)
  const length = way.length()
  if (length < 0.1) return
  way.normalize()
  const side = way.clone().cross(UP)
  const half = 0.26
  const core = a.clone().addScaledVector(side, half * 0.8)
  surfaces.box([core.x, core.y, 0], [way.x * length, way.y * length, 0], [-side.x * half * 1.6, -side.y * half * 1.6, 0], [0, 0, height * 0.94], 'leaves', o, ['bottom'])
  const count = Math.round(length * (height * 2 + half * 2) * 95 * detail)
  for (let i = 0; i < count; i++) {
    const along = rnd() * length
    const round = rnd() * (height * 2 + half * 2)
    const top = round > height * 2
    const s = rnd() < 0.5 ? 1 : -1
    const n = top ? UP.clone() : side.clone().multiplyScalar(s)
    const c = a.clone().addScaledVector(way, along).addScaledVector(side, top ? (rnd() * 2 - 1) * half : s * half * (0.85 + rnd() * 0.25))
    c.z = top ? height * (0.96 + rnd() * 0.06) : 0.04 + rnd() * (height - 0.04)
    leaf(surfaces, rnd, c, n, 0.055 + rnd() * 0.035, false, o)
  }
}
