import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import { houseModelSchema, type HouseModel } from '../model/schema'
import { Around3D } from '../scene/around'
import { HouseBuilder } from '../scene/house'
import { Parts } from '../scene/parts'

type P = [number, number]
interface Face { material: string; part: number; normal: number[]; plane: number; flat: P[]; middle: number[] }
/** Closer than this, the graphics card cannot tell from afar which of two faces is in front. */
const APART = 0.0015

type Built = ReturnType<HouseBuilder['surfaces']['build']>['geometries']
export const house = (model: HouseModel): Built => new HouseBuilder(model, 0.1).surfaces.build(1024).geometries
export const around = (model: HouseModel): Built => new Around3D(model, new Parts(), 0.1).surfaces.build(1024).geometries

function faces(built: Built): Face[] {
  const result: Face[] = []
  for (const [material, geometry] of built) {
    if (['leaves', 'blossom', 'grass'].includes(material)) continue
    const [p, n, part] = [geometry.getAttribute('position'), geometry.getAttribute('normal'), geometry.getAttribute('aPart')]
    for (let i = 0; i < p.count; i += 3) {
      // Lids are drawn at the height of the cut, not where they lie.
      if (part.getY(i) > -999) continue
      const normal = [n.getX(i), n.getY(i), n.getZ(i)]
      const points = [0, 1, 2].map((k) => [p.getX(i + k), p.getY(i + k), p.getZ(i + k)])
      const axis = normal.map(Math.abs).indexOf(Math.max(...normal.map(Math.abs)))
      const plane = points[0]?.reduce((sum, v, k) => sum + v * (normal[k] ?? 0), 0) ?? 0
      result.push({ material, part: part.getX(i), normal, plane, flat: points.map((q) => q.filter((_, k) => k !== axis) as P), middle: [0, 1, 2].map((k) => points.reduce((s, q) => s + (q[k] ?? 0), 0) / 3) })
    }
  }
  return result
}
const cross = (a: P, b: P, c: P): number => (b[0] - a[0]) * (c[1] - a[1]) - (b[1] - a[1]) * (c[0] - a[0])
const area = (ring: P[]): number => ring.reduce((sum, a, i) => sum + cross([0, 0], a, ring[(i + 1) % ring.length] ?? a), 0) / 2

/** Area that two triangles share. */
function shared(a: P[], b: P[]): number {
  const clip = area(b) < 0 ? [...b].reverse() : b
  let ring = a
  clip.forEach((from, i) => {
    const to = clip[(i + 1) % 3] ?? from
    const next: P[] = []
    ring.forEach((q, k) => {
      const r = ring[(k + 1) % ring.length] ?? q
      const [d, e] = [cross(from, to, q), cross(from, to, r)]
      if (d >= 0) next.push(q)
      if (d >= 0 !== e >= 0) next.push([q[0] + ((r[0] - q[0]) * d) / (d - e), q[1] + ((r[1] - q[1]) * d) / (d - e)])
    })
    ring = next
  })
  return Math.abs(area(ring))
}

/** Pairs of faces of another material that look the same way from the same place: on the screen they flicker. */
export function fights(built: Built): string[] {
  const groups = new Map<string, Face[]>()
  for (const face of faces(built)) {
    const key = face.normal.map((v) => v.toFixed(2)).join()
    groups.set(key, [...(groups.get(key) ?? []), face])
  }
  const found = new Map<string, number>()
  for (const group of groups.values()) {
    group.sort((a, b) => a.plane - b.plane)
    group.forEach((a, i) => {
      for (let k = i + 1; k < group.length; k++) {
        const b = group[k]
        if (b === undefined || b.plane - a.plane > APART) break
        if (a.material === b.material) continue
        const size = shared(a.flat, b.flat)
        const where = [a, b].map((f) => f.material).sort().join('/') + ` ${a.normal.map((v) => v.toFixed(1)).join()} @${a.plane.toFixed(3)} near ${a.middle.map((v) => v.toFixed(1)).join()}`
        if (size > 0.0005) found.set(where, (found.get(where) ?? 0) + size)
      }
    })
  }
  return [...found].sort((a, b) => b[1] - a[1]).map(([where, size]) => `${where}: ${size.toFixed(4)} m²`)
}

/** One room of six by six metres with turning stairs. */
function small(items: object[]): HouseModel {
  const wall = (from: P, to: P) => ({ from, to, thickness: 0.1, outer: true })
  return houseModelSchema.parse({
    ...exampleHouse(), roof: undefined, flatRoofs: [], places: [], unmeasured: undefined,
    levels: [{
      ...exampleHouse().levels[0], slab: undefined, items, spots: [],
      walls: [wall([3, -3], [3, 3]), wall([-3, -3], [3, -3])],
      rooms: [{ id: 'kamer', name: 'Kamer', outline: [[-2.95, -2.95], [2.95, -2.95], [2.95, 2.95], [-2.95, 2.95]] }],
      stairs: [{ x: [-2, -1], y: [0, 2], z: [0, 2.6], steps: 13, up: 'front', shape: 'winder', material: 'carpet' }],
    }],
  })
}

describe('faces', () => {
  it('never puts two different surfaces in exactly the same place', () => {
    expect(fights(house(exampleHouse()))).toEqual([])
    expect(fights(around(exampleHouse()))).toEqual([])
  })

  it('keeps stairs between boards, paper on a wall and doors next to each other apart', () => {
    const item = (at: number[], size: number[], material: string) => ({ shape: 'box', at, size, material, hangs: true })
    const model = small([
      // Paper on the wall at x = 3, and two doors that touch, with a side panel in line with them.
      item([2.945, 0.5, 0], [0.01, 2, 2.4], 'wallpaper'),
      item([0.5, -2.7, 0], [0.5, 0.02, 1], 'lacquer'), item([1, -2.7, 0], [0.5, 0.02, 1], 'lacquer'), item([1.26, -2.8, 0], [0.02, 0.22, 1], 'white'),
    ])
    const built = house(model)
    expect(fights(built)).toEqual([])
    // The paper has no rim: thinner than a pixel, it would glitter.
    const paper = built.get('wallpaper')
    const [normal, part] = [paper?.getAttribute('normal'), paper?.getAttribute('aPart')]
    // Without the lid, which only shows where the wall is cut.
    const sides = Array.from({ length: normal?.count ?? 0 }, (_, i) => i).filter((i) => (part?.getY(i) ?? 0) <= -999)
    expect(sides).toHaveLength(12)
    expect(sides.every((i) => Math.abs(normal?.getX(i) ?? 0) === 1)).toBe(true)
  })

  it('hangs all pieces of a shelf with a cable hole on the same wall', () => {
    const piece = (at: number[], size: number[]) => ({ shape: 'box', at, size, material: 'white', hangs: true })
    // In the corner of two walls; the small pieces are nearer to the side wall.
    const model = small([piece([2.78, -2.82, 1], [0.34, 0.14, 0.02]), piece([2.78, -2.66, 1], [0.34, 0.03, 0.02]), piece([2.735, -2.7125, 1], [0.25, 0.075, 0.02]), piece([2.94, -2.7125, 1], [0.02, 0.075, 0.02])])
    const built = house(model).get('white')
    const [p, part] = [built?.getAttribute('position'), built?.getAttribute('aPart')]
    const parts = new Set<number>()
    for (let i = 0; i < (p?.count ?? 0); i++) if (Math.abs((p?.getY(i) ?? 0) - (model.levels[0]?.floor ?? 0) - 1.02) < 0.001) parts.add(part?.getX(i) ?? -1)
    expect(parts.size).toBe(1)
  })
})
