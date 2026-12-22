import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import { contains, roomSize } from '../model/rooms'
import { houseModelSchema } from '../model/schema'
import { HouseBuilder, underside } from '../scene/house'
import { winder } from '../scene/stairs'
import { pack } from '../scene/surfaces'

describe('rooms', () => {
  const corner = { outline: [[0, 0], [4, 0], [4, 2], [2, 2], [2, 5], [0, 5]] as [number, number][] }

  it('measures an L-shaped room', () => {
    expect(roomSize(corner)).toMatchObject({ width: 4, depth: 5, area: 14 })
  })

  it('knows what lies inside', () => {
    expect(contains(corner.outline, [1, 4])).toBe(true)
    expect(contains(corner.outline, [3, 4])).toBe(false)
  })
})

describe('house file', () => {
  it('refuses unknown materials and ranges that run backwards', () => {
    const house = exampleHouse()
    expect(houseModelSchema.safeParse({ ...house, colours: { gold: '#ffffff' } }).success).toBe(false)
    expect(houseModelSchema.safeParse({ ...house, outside: { ground: { x: [5, -5], y: [0, 1] } } }).success).toBe(false)
  })
})

describe('HouseBuilder', () => {
  const model = exampleHouse()
  const house = new HouseBuilder(model, 0.1)
  const built = house.surfaces.build(1024)

  it('gives every wall a part of its own, with an outside only for outer walls', () => {
    expect(house.result.walls).toHaveLength(model.levels.reduce((n, l) => n + l.walls.length, 0))
    expect(house.result.walls[0]?.out).toEqual([0, -1])
    expect(house.result.walls[4]?.out).toBeNull()
  })

  it('makes finite geometry with light-map places inside the map', () => {
    for (const geometry of built.geometries.values()) {
      expect([...geometry.getAttribute('position').array].every(Number.isFinite)).toBe(true)
      expect([...geometry.getAttribute('uv1').array].every((v) => v >= 0 && v <= 1)).toBe(true)
    }
  })

  it('keeps walls inside the sloping roof', () => {
    const { roof } = model
    if (roof === undefined) throw new Error('example has a roof')
    const wall = built.geometries.get('brick')?.getAttribute('position')
    const points = Array.from({ length: wall?.count ?? 0 }, (_, i) => ({ x: wall?.getX(i) ?? 0, height: wall?.getY(i) ?? 0, y: -(wall?.getZ(i) ?? 0) }))
    // The chimney (in the middle of the house) is the only brick that goes through the roof.
    const outer = points.filter((q) => Math.abs(q.x) > 4 && q.height > 3)
    expect(outer.length).toBeGreaterThan(10)
    expect(outer.filter((q) => q.height > underside(roof, q.y) + roof.thickness)).toEqual([])
  })
})

describe('winder stairs', () => {
  const stairs = { x: [1, 2] as [number, number], y: [0, 2] as [number, number], z: [0, 2.6] as [number, number], steps: 12, material: 'white' as const, shape: 'winder' as const }

  it('steps on at the front and off at the back of the open side, turning along the wall', () => {
    const { newel, treads, edge } = winder({ ...stairs, up: 'back', newel: 'left' })
    expect(newel).toEqual([1, 1])
    expect(treads).toHaveLength(12)
    const path = edge.map((e) => e.at.map((v) => Math.round(v * 100) / 100))
    expect(path[0]).toEqual([1, 2])
    expect(path).toContainEqual([2, 2])
    expect(path).toContainEqual([2, 0])
    expect(path[path.length - 1]).toEqual([1, 0])
  })

  it('mirrors for a post on the right', () => {
    const { newel, edge } = winder({ ...stairs, up: 'front', newel: 'right' })
    expect(newel).toEqual([2, 1])
    expect(edge[0]?.at.map(Math.round)).toEqual([2, 0])
  })
})

describe('pack', () => {
  it('places rectangles without overlap', () => {
    const rects = Array.from({ length: 40 }, (_, i) => ({ width: 1 + (i % 5), height: 1 + (i % 3), x: 0, y: 0, w: 0, h: 0 }))
    pack(rects, 256)
    expect(rects.every((a) => a.x + a.w <= 256 && a.y + a.h <= 256)).toBe(true)
    const overlap = rects.some((a) => rects.some((b) => a !== b && a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h))
    expect(overlap).toBe(false)
  })
})
