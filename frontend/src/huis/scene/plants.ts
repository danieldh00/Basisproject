import { CylinderGeometry, Matrix4, Quaternion, Vector2, Vector3 } from 'three'

import type { Bloom, Point2 } from '../model/schema'
import type { CardName } from './foliage'
import type { SurfaceBuilder, SurfaceOptions } from './surfaces'
import { bloomCell } from './textures'

const cell = (...of: Parameters<typeof bloomCell>): Vector2 => new Vector2(...bloomCell(...of))

export interface Plant {
  kind: 'shrub' | 'tree' | 'conifer' | 'stems' | 'dahlia' | 'hydrangea' | 'rose' | 'lavender' | 'cover'
  at: Point2; radius: number; height: number; blossom: boolean
  bloom?: Bloom | undefined
  /** Keeps its leaves all year; left out, two in three shrubs do. */
  evergreen?: boolean | undefined
}
export type Season = 'winter' | 'spring' | 'summer' | 'autumn'
/** By what the garden looks like, not by the calendar: leaves come in April and turn in October. */
export const seasonOf = (date: Date): Season => {
  const month = date.getMonth()
  return month < 3 || month === 11 ? 'winter' : month < 5 ? 'spring' : month < 9 ? 'summer' : 'autumn'
}
/** Whether what fell from the trees still lies there: from October until the spring. */
export const isLittered = (season: Season): boolean => season === 'autumn' || season === 'winter'

/** The leaves of one plant that loses them; in autumn every plant has its own colour. */
function leafOf(season: Season, rnd: Random): CardName {
  if (season === 'spring') return 'foliage-fresh'
  if (season !== 'autumn') return 'foliage'
  const k = rnd()
  return k < 0.45 ? 'foliage-gold' : k < 0.8 ? 'foliage-rust' : 'foliage'
}

const UP = new Vector3(0, 0, 1)
type Random = () => number
const loose = (rnd: Random): Vector3 => new Vector3(rnd() - 0.5, rnd() - 0.5, rnd() - 0.5)

/** A card from its foot along `way`, turned at random around that line. */
function card(surfaces: SurfaceBuilder, foot: Vector3, way: Vector3, width: number, across: Vector3, normal: Vector3, name: CardName, o: SurfaceOptions): void {
  const half = across.clone().normalize().multiplyScalar(width / 2)
  const tip = foot.clone().add(way)
  surfaces.card([foot.clone().sub(half), foot.clone().add(half), tip.clone().add(half), tip.sub(half)], normal, name, o)
}

function branch(surfaces: SurfaceBuilder, from: Vector3, to: Vector3, thick: number, thin: number, o: SurfaceOptions, sides = 7): void {
  const way = to.clone().sub(from)
  const geometry = new CylinderGeometry(thin, thick, way.length(), sides, 1, true)
  const turn = new Quaternion().setFromUnitVectors(new Vector3(0, 1, 0), way.clone().normalize())
  surfaces.shape(geometry, new Matrix4().compose(from.clone().addScaledVector(way, 0.5), turn, new Vector3(1, 1, 1)), 'bark', o)
}

/** One loose flower. */
function flower(surfaces: SurfaceBuilder, rnd: Random, c: Vector3, n: Vector3, size: number, o: SurfaceOptions): void {
  const across = loose(rnd).cross(n).normalize()
  const along = n.clone().cross(across).normalize()
  surfaces.leaf([c.clone().addScaledVector(along, -size), c.clone().addScaledVector(across, size), c.clone().addScaledVector(along, size), c.clone().addScaledVector(across, -size)], n, 'blossom', o)
}

export function plant(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor = 0, season: Season = 'summer'): void {
  if (p.kind === 'conifer') conifer(surfaces, rnd, p, o, detail, floor)
  else if (p.kind === 'tree') tree(surfaces, rnd, p, o, detail, floor, season)
  else if (p.kind === 'stems') stems(surfaces, rnd, p, o, detail, floor, season)
  else if (p.kind === 'cover') cover(surfaces, rnd, p, o, detail, floor)
  else if (p.kind !== 'shrub') perennial(surfaces, rnd, p, o, detail, floor, season)
  else shrub(surfaces, rnd, p, o, detail, floor, season)
}

interface Limb { from: Vector3; to: Vector3; thick: number; depth: number }

/** Grows a trunk that keeps splitting, then stretches it to the measured crown. */
function limbs(rnd: Random, p: Plant, deep: number): Limb[] {
  const result: Limb[] = []
  const grow = (from: Vector3, way: Vector3, long: number, thick: number, depth: number): void => {
    const to = from.clone().addScaledVector(way, long)
    result.push({ from, to, thick, depth })
    if (depth >= deep) return
    const count = depth === 0 ? 4 : rnd() < 0.55 ? 3 : 2
    const start = rnd() * Math.PI * 2
    for (let i = 0; i < count; i++) {
      const a = start + (i / count) * Math.PI * 2 + (rnd() - 0.5) * 0.7
      const side = new Vector3(Math.cos(a), Math.sin(a), 0)
      const spread = depth === 0 ? 0.45 + rnd() * 0.35 : 0.4 + rnd() * 0.45
      const next = way.clone().multiplyScalar(1 - spread * 0.4).addScaledVector(side, spread).addScaledVector(UP, 0.16).normalize()
      grow(to, next, long * (depth === 0 ? 0.62 : 0.76) * (0.82 + rnd() * 0.34), thick * (count === 2 ? 0.7 : 0.6), depth + 1)
    }
    // The leader goes on through the middle of the crown.
    if (depth === 0) grow(to, way.clone().addScaledVector(loose(rnd), 0.25).normalize(), long * 0.75, thick * 0.72, depth + 1)
  }
  grow(new Vector3(), loose(rnd).multiplyScalar(0.12).add(UP).normalize(), p.height * 0.3, 0.05 + p.height * 0.0135, 0)
  const wide = Math.max(...result.map(({ to }) => Math.hypot(to.x, to.y)))
  const high = Math.max(...result.map(({ to }) => to.z))
  // Twigs still stick out beyond the last branch.
  const fit = (v: Vector3): Vector3 => new Vector3((v.x / wide) * p.radius * 0.88, (v.y / wide) * p.radius * 0.88, (v.z / high) * p.height * 0.92)
  return result.map((l) => ({ ...l, from: fit(l.from), to: fit(l.to) }))
}

function tree(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor: number, season: Season): void {
  const foot = new Vector3(p.at[0], p.at[1], floor)
  const deep = detail > 0.6 ? 5 : detail > 0.25 ? 4 : 3
  const centre = new Vector3(p.at[0], p.at[1], floor + p.height * 0.55)
  const leaves = leafOf(season, rnd)
  const size = Math.max(0.5, p.radius * (deep === 5 ? 0.3 : deep === 4 ? 0.4 : 0.55))
  for (const l of limbs(rnd, p, deep)) {
    const [from, to] = [l.from.add(foot), l.to.add(foot)]
    if (l.depth < Math.max(3, deep - 1)) branch(surfaces, from, to, l.thick, l.thick * 0.7, o, l.depth === 0 ? 8 : l.depth === 1 ? 5 : 3)
    if (l.depth < deep - 2) continue
    const way = to.clone().sub(from).normalize()
    const out = to.clone().sub(centre).normalize()
    if (season === 'winter' || l.depth === deep) {
      for (let i = 0; i < (l.depth === deep ? 2 : 1); i++) {
        const lean = way.clone().addScaledVector(loose(rnd), 0.7).addScaledVector(UP, 0.2).normalize()
        const across = loose(rnd).cross(lean)
        // Bare wood is lit from all sides, like something round.
        card(surfaces, l.depth === deep ? from.clone().lerp(to, 0.35) : from.clone().lerp(to, 0.6), lean.multiplyScalar(size * (1.25 + rnd() * 0.5)), size * 1.35, across, out.clone().addScaledVector(UP, 0.4).normalize(), 'twigs', o)
      }
    }
    if (season === 'winter') continue
    for (let i = 0; i < (l.depth === deep ? 3 : 1); i++) {
      const c = to.clone().addScaledVector(loose(rnd), size * 0.9)
      const along = loose(rnd).normalize().multiplyScalar(size * 1.5)
      card(surfaces, c.sub(along.clone().multiplyScalar(0.5)), along, size * 1.5, loose(rnd).cross(along), c.clone().sub(centre).normalize().addScaledVector(UP, 0.35).normalize(), leaves, o)
    }
  }
}

/** Several stems with leaves all around them, down to the ground. Two in three keep their leaves in winter. */
function shrub(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor: number, season: Season): void {
  const [x, y] = p.at
  const loses = p.evergreen === undefined ? rnd() < 0.34 && p.height > 1.2 : !p.evergreen
  const bare = season === 'winter' && loses
  const leaves = loses ? leafOf(season, rnd) : 'foliage'
  const count = Math.round((34 + 46 * Math.min(2.4, p.radius * p.height * 0.5)) * Math.max(0.3, detail))
  const size = Math.min(0.95, 0.26 + p.radius * 0.36) * (detail < 0.6 ? 1.25 : 1)
  // Lumps instead of a clean ball.
  const lumps = Array.from({ length: 5 }, (_, i) => {
    const a = i * 2.51 + rnd()
    const k = i === 0 ? 0 : 0.42 + rnd() * 0.16
    return { x: Math.cos(a) * p.radius * k, y: Math.sin(a) * p.radius * k, top: (i === 0 ? 0.92 : 0.6 + rnd() * 0.3) * p.height, r: p.radius * (i === 0 ? 0.66 : 0.5) }
  })
  for (let i = 0; i < count; i++) {
    const lump = lumps[i % lumps.length]
    if (lump === undefined) continue
    const a = rnd() * Math.PI * 2
    const z = Math.pow(rnd(), 0.8)
    const r = lump.r * Math.sqrt(1 - z * z * 0.92) * (0.75 + rnd() * 0.3)
    const c = new Vector3(x + lump.x + Math.cos(a) * r, y + lump.y + Math.sin(a) * r, floor + Math.max(size * 0.3, z * (lump.top - size * 0.4)))
    const n = new Vector3(Math.cos(a), Math.sin(a), 0.35 + z).normalize()
    if (bare) {
      const foot = new Vector3(x + lump.x * 0.4, y + lump.y * 0.4, floor)
      if (i % 2 === 0) card(surfaces, foot, c.clone().sub(foot).multiplyScalar(1.05), p.radius * 0.8, loose(rnd).cross(n), n, 'twigs', o)
      continue
    }
    const along = loose(rnd).addScaledVector(n, 0.25).normalize().multiplyScalar(size)
    card(surfaces, c.clone().addScaledVector(along, -0.5), along, size, loose(rnd).cross(along), n, leaves, o)
    if (p.blossom && season !== 'winter' && season !== 'autumn' && rnd() < 0.5) flower(surfaces, rnd, c.clone().addScaledVector(n, size * 0.3), n, 0.035 + rnd() * 0.025, o)
  }
}

/** A round flower of many petals in rings, darker in its heart; seen from afar a ball of colour. */
function bloom(surfaces: SurfaceBuilder, rnd: Random, c: Vector3, up: Vector3, size: number, colour: Bloom | 'dry', o: SurfaceOptions, detail: number): void {
  const across = loose(rnd).cross(up).normalize()
  const along = up.clone().cross(across).normalize()
  const rings = detail > 0.6 ? 4 : 2
  for (let ring = 0; ring < rings; ring++) {
    const lift = ((ring + 0.5) / rings) * 1.35
    const count = Math.max(4, Math.round((detail > 0.6 ? 11 : 7) * Math.cos(lift * 0.8)))
    for (let i = 0; i < count; i++) {
      const a = ((i + (ring % 2) * 0.5) / count) * Math.PI * 2
      const side = across.clone().multiplyScalar(Math.cos(a)).addScaledVector(along, Math.sin(a))
      const out = side.clone().multiplyScalar(Math.cos(lift)).addScaledVector(up, Math.sin(lift))
      const wide = side.clone().cross(up).multiplyScalar(size * 0.3)
      const [foot, tip] = [c.clone().addScaledVector(out, size * 0.35), c.clone().addScaledVector(out, size * (0.92 + rnd() * 0.16))]
      const mid = foot.clone().lerp(tip, 0.6)
      surfaces.leaf([foot, mid.clone().sub(wide), tip, mid.add(wide)], out, 'petals', o, cell(colour, ring === rings - 1 || rnd() < 0.3))
    }
  }
}

/** Several thin stems from one foot that fan out, leaves mostly at the top: a young tree or an open shrub. */
function stems(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor: number, season: Season): void {
  const foot = new Vector3(p.at[0], p.at[1], floor)
  const leaves = p.evergreen === true ? 'foliage' : leafOf(season, rnd)
  const bare = season === 'winter' && p.evergreen !== true
  const count = Math.round(4 + p.radius * 4)
  const size = 0.16 + p.radius * 0.2
  for (let i = 0; i < count; i++) {
    const a = (i / count) * Math.PI * 2 + rnd()
    const reach = p.radius * (0.35 + rnd() * 0.6)
    const high = p.height * (0.72 + rnd() * 0.28)
    const knee = foot.clone().add(new Vector3(Math.cos(a) * reach * 0.3, Math.sin(a) * reach * 0.3, high * 0.45))
    const top = foot.clone().add(new Vector3(Math.cos(a) * reach, Math.sin(a) * reach, high))
    const thick = 0.008 + p.height * 0.0045
    branch(surfaces, foot.clone().addScaledVector(knee.clone().sub(foot).setZ(0), 0.15), knee, thick, thick * 0.75, o, 6)
    branch(surfaces, knee, top, thick * 0.75, thick * 0.25, o, 5)
    const sprays = Math.max(3, Math.round((bare ? 6 : 14) * Math.max(0.5, detail)))
    for (let k = 0; k < sprays; k++) {
      const t = 0.1 + 0.95 * (k / sprays)
      const c = knee.clone().lerp(top, t)
      const out = new Vector3(Math.cos(a) + rnd() - 0.5, Math.sin(a) + rnd() - 0.5, 0.5 + rnd() * 0.5).normalize()
      const n = c.clone().sub(foot).setZ(0.4).normalize()
      if (bare) card(surfaces, c, out.multiplyScalar(size * 1.8), size * 1.3, loose(rnd).cross(out), n, 'twigs', o)
      else {
        const along = out.clone().addScaledVector(loose(rnd), 0.8).normalize().multiplyScalar(size * 1.35)
        card(surfaces, c.addScaledVector(loose(rnd), size * 0.8), along, size * 1.35, loose(rnd).cross(along), n, leaves, o)
      }
    }
  }
}

/** A low plant along a path that stays green. `radius` is how wide it spreads. */
function cover(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor: number): void {
  for (let i = 0; i < Math.max(4, 8 * detail); i++) {
    const a = rnd() * Math.PI * 2
    const r = Math.sqrt(rnd()) * p.radius * 0.7
    const c = new Vector3(p.at[0] + Math.cos(a) * r, p.at[1] + Math.sin(a) * r, floor + p.height * (0.2 + rnd() * 0.5))
    const size = p.radius * (1 + rnd() * 0.5)
    const way = new Vector3(Math.cos(a), Math.sin(a), 0.35 + rnd() * 0.5).normalize()
    card(surfaces, c.addScaledVector(way, -size / 2), way.clone().multiplyScalar(size), size, new Vector3(-Math.sin(a), Math.cos(a), (rnd() - 0.5) * 0.5), way.addScaledVector(UP, 1).normalize(), 'foliage', o)
  }
}

/** Flowering plants of a border. What dies back in winter leaves only a few dry stems. */
function perennial(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor: number, season: Season): void {
  const foot = new Vector3(p.at[0], p.at[1], floor)
  const { kind } = p
  const at = (r: number, z: number): { c: Vector3; n: Vector3 } => {
    const a = rnd() * Math.PI * 2
    return { c: foot.clone().add(new Vector3(Math.cos(a) * r, Math.sin(a) * r, z)), n: new Vector3(Math.cos(a) * 0.7, Math.sin(a) * 0.7, 1).normalize() }
  }
  const dead = season === 'winter' && kind !== 'lavender'
  if (dead) {
    // A dahlia is cut back to the ground; the others stand bare.
    if (kind === 'dahlia') return
    for (let i = 0; i < 5; i++) {
      const { c, n } = at(p.radius * 0.6, p.height * (0.6 + rnd() * 0.25))
      const way = c.clone().sub(foot)
      card(surfaces, foot, way, p.radius * 1.1, loose(rnd).cross(way), n, 'twigs', o)
      if (kind === 'hydrangea') bloom(surfaces, rnd, c, n, 0.075, 'dry', o, 0.3)
    }
    return
  }
  const leaves = kind === 'lavender' ? 'tuft' : season === 'spring' ? 'foliage-fresh' : season === 'autumn' && kind !== 'dahlia' ? 'foliage-gold' : 'foliage'
  const size = kind === 'lavender' ? p.height * 0.9 : 0.16 + p.radius * 0.42
  const grown = season === 'spring' ? 0.65 : 1
  const count = Math.round((kind === 'rose' ? 14 : kind === 'lavender' ? 9 : 26) * Math.max(0.5, detail) * (0.6 + p.radius))
  for (let i = 0; i < count; i++) {
    const z = Math.pow(rnd(), 0.8) * p.height * 0.78 * grown
    const { c, n } = at(p.radius * (0.35 + rnd() * 0.5) * Math.sqrt(Math.max(0.1, 1.1 - z / p.height)), kind === 'lavender' ? 0 : Math.max(size * 0.35, z))
    const along = kind === 'lavender' ? n.clone().addScaledVector(UP, 1).normalize().multiplyScalar(size) : loose(rnd).addScaledVector(n, 0.4).normalize().multiplyScalar(size)
    card(surfaces, kind === 'lavender' ? c : c.addScaledVector(along, -0.5), along, size, loose(rnd).cross(along), n, leaves, o)
  }
  // Dahlias and roses go on until the first frost.
  const flowers = season === 'summer' || (season === 'autumn' && kind !== 'lavender')
  if (!flowers || p.bloom === undefined) return
  const heads = { dahlia: 5, hydrangea: 9, rose: 5, lavender: 16 }[kind as 'dahlia' | 'hydrangea' | 'rose' | 'lavender']
  for (let i = 0; i < heads; i++) {
    const a = i * 2.4 + rnd() * 0.5
    const r = p.radius * Math.sqrt((i + 0.4) / heads) * 0.8
    const c = foot.clone().add(new Vector3(Math.cos(a) * r, Math.sin(a) * r, p.height * (0.98 - 0.3 * (r / p.radius) ** 2 - rnd() * 0.08)))
    const n = new Vector3(Math.cos(a) * 0.55, Math.sin(a) * 0.55, 0.8).normalize()
    if (kind === 'lavender') {
      surfaces.leaf([c, c.clone().add(new Vector3(0.012, 0, 0.05)), c.clone().add(new Vector3(0, 0, 0.12)), c.clone().add(new Vector3(-0.012, 0, 0.05))], n, 'petals', o, cell(p.bloom, false))
      surfaces.leaf([c, c.clone().add(new Vector3(0, 0.012, 0.05)), c.clone().add(new Vector3(0, 0, 0.12)), c.clone().add(new Vector3(0, -0.012, 0.05))], n, 'petals', o, cell(p.bloom, true))
      continue
    }
    branch(surfaces, foot.clone().lerp(c, 0.4), c, 0.006, 0.005, o, 4)
    bloom(surfaces, rnd, c, n, kind === 'dahlia' ? 0.085 : kind === 'rose' ? 0.045 : 0.095, season === 'autumn' && kind === 'hydrangea' ? 'dry' : p.bloom, o, detail)
  }
}

/** A spruce: whorls of hanging branches, long at the foot and short at the top. */
function conifer(surfaces: SurfaceBuilder, rnd: Random, p: Plant, o: SurfaceOptions, detail: number, floor: number): void {
  const [x, y] = p.at
  const foot = new Vector3(x, y, floor)
  branch(surfaces, foot, new Vector3(x, y, floor + p.height * 0.97), 0.05 + p.height * 0.012, 0.015, o)
  const thin = Math.max(0.5, Math.min(1, detail + 0.2))
  const rings = Math.round(Math.min(64, p.height * 4.4) * thin)
  for (let i = 0; i < rings; i++) {
    const t = i / (rings - 1)
    // Every layer sticks out a little more or less, so the outline is never a clean cone.
    const long = p.radius * (1.02 - t * 0.94) * (0.78 + rnd() * 0.34)
    const count = Math.max(5, Math.round((8 + 5 * (1 - t)) * thin))
    for (let k = 0; k < count; k++) {
      const a = i * 1.7 + (k / count) * Math.PI * 2 + (rnd() - 0.5) * 0.7
      const out = new Vector3(Math.cos(a), Math.sin(a), 0)
      const side = new Vector3(-out.y, out.x, 0)
      // Old branches hang and curl up at the tip, young ones at the top reach up.
      const drop = -0.5 + 0.85 * t + (rnd() - 0.5) * 0.3
      const at = new Vector3(x, y, floor + p.height * (0.05 + 0.9 * t) + (rnd() - 0.5) * 0.15)
      const reach = long * (0.8 + rnd() * 0.35)
      const inner = out.clone().addScaledVector(UP, drop).normalize().multiplyScalar(reach * 0.62)
      const outer = out.clone().addScaledVector(UP, drop * 0.35 + 0.08).normalize().multiplyScalar(reach * 0.6)
      const normal = out.clone().addScaledVector(UP, 0.8).normalize()
      const across = side.clone().addScaledVector(UP, (rnd() - 0.5) * 1.1)
      card(surfaces, at, inner, reach * 0.62, across, normal, 'needles', o)
      const elbow = at.clone().addScaledVector(inner, 0.8)
      card(surfaces, elbow, outer, reach * 0.5, across, normal, 'needles', o)
      // Twigs that hang down from the branch.
      if (detail > 0.3) card(surfaces, elbow, outer.clone().multiplyScalar(0.7).addScaledVector(UP, -reach * 0.28), reach * 0.42, UP.clone().addScaledVector(side, rnd() - 0.5), normal, 'needles', o)
    }
  }
}

/**
 * A patch of fallen leaves, just above the ground, each at its own height so they do not flicker.
 * `room` is how far it may reach; where even a small patch does not fit, nothing falls.
 */
export function fallen(surfaces: SurfaceBuilder, rnd: Random, at: Point2, floor: number, o: SurfaceOptions, season: Season, room = Infinity): void {
  const a = rnd() * Math.PI
  const half = Math.min(0.35 + rnd() * 0.35, room / Math.SQRT2)
  if (half < 0.22) return
  const [p, q] = [new Vector3(Math.cos(a) * half, Math.sin(a) * half, 0), new Vector3(-Math.sin(a) * half, Math.cos(a) * half, 0)]
  const c = new Vector3(at[0], at[1], floor + rnd() * 0.02)
  surfaces.card([c.clone().sub(p).sub(q), c.clone().add(p).sub(q), c.clone().add(p).add(q), c.clone().sub(p).add(q)], UP, season === 'autumn' && rnd() < 0.75 ? 'litter-fresh' : 'litter', o)
}

/** What grows and lies on open soil: grass, low green and fallen leaves. */
export function undergrowth(surfaces: SurfaceBuilder, rnd: Random, at: Point2, o: SurfaceOptions, season: Season = 'summer'): void {
  const foot = new Vector3(at[0], at[1], 0)
  const kind = rnd()
  if (kind < 0.4) {
    fallen(surfaces, rnd, at, 0.012, o, season)
    return
  }
  const name = kind < 0.68 ? 'tuft' : 'foliage'
  const high = name === 'tuft' ? 0.22 + rnd() * 0.3 : 0.3 + rnd() * 0.55
  for (let i = 0; i < 3; i++) {
    const a = i * 1.05 + rnd() * 0.6
    const lean = new Vector3(Math.cos(a + 1.57), Math.sin(a + 1.57), 0).multiplyScalar((rnd() - 0.5) * 0.4 * high).addScaledVector(UP, high)
    card(surfaces, foot.clone().addScaledVector(UP, name === 'tuft' ? -0.05 : -high * 0.25), lean, high * 1.3, new Vector3(Math.cos(a), Math.sin(a), 0), UP, name, o)
  }
}

/** A row of long grass where the mower does not reach. */
export function verge(surfaces: SurfaceBuilder, rnd: Random, from: Point2, to: Point2, o: SurfaceOptions, detail: number): void {
  const [dx, dy] = [to[0] - from[0], to[1] - from[1]]
  const length = Math.hypot(dx, dy)
  for (let i = 0; i < length * 2.2 * detail; i++) {
    const k = rnd()
    const side = (rnd() < 0.5 ? 1 : -1) * (0.08 + rnd() * 0.12)
    const high = 0.12 + rnd() * 0.24
    const a = rnd() * Math.PI
    card(surfaces, new Vector3(from[0] + dx * k - (dy / length) * side, from[1] + dy * k + (dx / length) * side, -0.05), new Vector3(0, 0, high), high * 1.7, new Vector3(Math.cos(a), Math.sin(a), 0), UP, 'tuft', o)
  }
}

/** A clipped hedge: a dark core with leaves all over it. */
export function hedge(surfaces: SurfaceBuilder, rnd: Random, from: Point2, to: Point2, height: number, o: SurfaceOptions, detail: number): void {
  const a = new Vector3(from[0], from[1], 0)
  const way = new Vector3(to[0], to[1], 0).sub(a)
  const length = way.length()
  if (length < 0.1) return
  way.normalize()
  const side = way.clone().cross(UP)
  const half = 0.3
  const core = a.clone().addScaledVector(side, half * 0.7)
  surfaces.box([core.x, core.y, 0], [way.x * length, way.y * length, 0], [-side.x * half * 1.4, -side.y * half * 1.4, 0], [0, 0, height * 0.9], 'leaves', o, ['bottom'])
  const size = 0.42
  const count = Math.round(((length * (height * 2 + half * 2)) / (size * size)) * 1.7 * Math.max(0.45, detail))
  for (let i = 0; i < count; i++) {
    const round = rnd() * (height * 2 + half * 2)
    const top = round > height * 2
    const s = rnd() < 0.5 ? 1 : -1
    const n = top ? UP.clone() : side.clone().multiplyScalar(s).addScaledVector(UP, 0.25).normalize()
    const c = a.clone().addScaledVector(way, rnd() * length).addScaledVector(side, top ? (rnd() * 2 - 1) * half : s * half * (0.75 + rnd() * 0.3))
    c.z = top ? height * (0.93 + rnd() * 0.06) : size * 0.35 + rnd() * (height - size * 0.6)
    const along = loose(rnd).cross(n).addScaledVector(n, (rnd() - 0.5) * 0.5).normalize().multiplyScalar(size)
    card(surfaces, c.addScaledVector(along, -0.5), along, size, along.clone().cross(n).addScaledVector(n, (rnd() - 0.5) * 0.5), n, 'foliage', o)
  }
}
