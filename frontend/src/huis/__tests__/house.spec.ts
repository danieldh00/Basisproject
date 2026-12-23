import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import { contains, mainRooms, roomSize } from '../model/rooms'
import { houseModelSchema, type Room } from '../model/schema'
import { Around3D, blocks } from '../scene/around'
import { underside } from '../model/ceiling'
import { HouseBuilder } from '../scene/house'
import { Parts } from '../scene/parts'
import { winder } from '../scene/stairs'
import { pack } from '../scene/surfaces'
import { defaultColours, drawSurface } from '../scene/textures'

describe('rooms', () => {
  it('opens a floor at the rooms under the next one, and at all of them without', () => {
    const room = (id: string, y: number): Room => ({ id, name: id, floor: 'wood', estimated: false, outline: [[0, y], [4, y], [4, y + 4], [0, y + 4]] })
    const ground = { rooms: [room('living', 0), room('shed', -12)] }
    expect(mainRooms(ground, { rooms: [room('bed', 0)] }).map((r) => r.id)).toEqual(['living'])
    expect(mainRooms(ground, undefined)).toHaveLength(2)
    expect(mainRooms({ rooms: [room('shed', -12)] }, { rooms: [room('bed', 0)] })).toHaveLength(1)
  })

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

  it('ends an outer wall in the material of its outside', () => {
    const raw = exampleHouse()
    const [ground] = raw.levels
    if (ground === undefined) throw new Error('The example has no floor.')
    const wall = { from: [0, 0], to: [4, 0], thickness: 0.2, outer: true, right: 'brick', left: 'moss' }
    const lone = houseModelSchema.parse({ ...raw, levels: [{ ...ground, walls: [wall], items: [], stairs: [], spots: [] }] })
    const normals = new HouseBuilder(lone, 0.1).surfaces.build(1024).geometries.get('moss')?.getAttribute('normal')
    const across = Array.from({ length: normals?.count ?? 0 }, (_, i) => Math.abs(normals?.getX(i) ?? 0))
    expect(across.length).toBeGreaterThan(0)
    expect(Math.max(...across)).toBeLessThan(0.01)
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

describe('a dormer', () => {
  it.each(['back', 'front'] as const)('at the %s keeps its outside above the roof and has a plastered inside', (side) => {
    const raw = exampleHouse()
    if (raw.roof === undefined) throw new Error('example has a roof')
    const y = side === 'front' ? [0.8, 3.1] : [-3.1, -0.8]
    const dormer = { side, x: [-1.6, 1.6], y, z: [4.4, 6.3], material: 'moss' }
    const next = houseModelSchema.parse({ ...raw, roof: { ...raw.roof, dormers: [dormer] } })
    const { roof } = next
    if (roof === undefined) throw new Error('the roof is kept')
    const house = new HouseBuilder(next, 0.1)
    const { geometries } = house.surfaces.build(1024)
    const corners = (name: 'moss' | 'white'): { x: number; y: number; z: number; across: number; part: number }[] => {
      const [p, n, part] = ['position', 'normal', 'aPart'].map((key) => geometries.get(name)?.getAttribute(key))
      return Array.from({ length: p?.count ?? 0 }, (_, i) => ({ x: p?.getX(i) ?? 0, y: -(p?.getZ(i) ?? 0), z: p?.getY(i) ?? 0, across: n?.getX(i) ?? 0, part: part?.getX(i) ?? -1 }))
    }
    const outside = corners('moss')
    expect(outside.length).toBeGreaterThan(0)
    expect(outside.filter((q) => q.z < underside(roof, q.y))).toEqual([])
    const ways = corners('white').filter((q) => q.part === house.result.ceiling && Math.abs(q.across) > 0.99 && Math.abs(q.x) > 1.4 && Math.abs(q.x) < 1.6)
    // Both sides look into the room.
    expect(new Set(ways.map((q) => Math.sign(q.across) === -Math.sign(q.x)))).toEqual(new Set([true]))
    expect(new Set(ways.map((q) => Math.sign(q.x)))).toEqual(new Set([-1, 1]))
  })
})

describe('a dormer with a window in the wall of the attic', () => {
  /** The panes of glass in the front of the dormer, by depth. */
  const panes = (behind: number, side: 'back' | 'front' = 'front'): number[] => {
    const raw = exampleHouse()
    const s = side === 'front' ? 1 : -1
    const attic = {
      ...raw.levels[1], id: 'zolder', name: 'Zolder', floor: 4.4, ceiling: 2, spots: [], items: [], stairs: [], rooms: [{ id: 'zolderkamer', name: 'Zolderkamer', outline: [[-3, -2], [3, -2], [3, 2], [-3, 2]] }],
      walls: [{ from: [1.5 * s, (3.1 - behind) * s], to: [-1.5 * s, (3.1 - behind) * s], thickness: 0.12, outer: true, height: 1.8, right: 'trim', openings: [{ from: 0.2, to: 2.8, sill: 0.5, head: 1.6, kind: 'window' }] }],
    }
    const dormer = { side, x: [-1.6, 1.6], y: side === 'front' ? [0.8, 3.1] : [-3.1, -0.8], z: [4.4, 6.3] }
    const house = new HouseBuilder(houseModelSchema.parse({ ...raw, levels: [...raw.levels, attic], roof: { ...raw.roof, windows: [], dormers: [dormer] } }), 0.1)
    const p = house.surfaces.build(1024).geometries.get('glass')?.getAttribute('position')
    const depths = Array.from({ length: p?.count ?? 0 }, (_, i) => [p?.getY(i) ?? 0, -(p?.getZ(i) ?? 0), p?.getX(i) ?? 0] as const).filter(([z, y, x]) => Math.abs(x) < 2 && z > 4.6 && y * s > 2 && y * s < 3.4)
    return [...new Set(depths.map(([, y]) => Math.round(y * 100)))]
  }

  it.each(['front', 'back'] as const)('has one window at the %s, not two behind each other', (side) => {
    expect(panes(0.2, side)).toHaveLength(1)
  })

  it('keeps its own window when that wall stands farther into the attic', () => {
    expect(panes(0.8).length).toBeGreaterThan(1)
  })
})

describe('things that hang on a wall', () => {
  it('belong to the nearest wall, so they are cut along with it', () => {
    const raw = exampleHouse()
    const wall = raw.levels[0]?.walls[0]
    if (wall === undefined) throw new Error('example has walls')
    const at = [(wall.from[0] + wall.to[0]) / 2, (wall.from[1] + wall.to[1]) / 2 + 0.3, 1.5]
    const parts = (hangs: boolean): Set<number> => {
      const item = { shape: 'box', at, size: [0.4, 0.2, 0.3], material: 'leather', hangs }
      const house = new HouseBuilder(houseModelSchema.parse({ ...raw, levels: raw.levels.map((l, i) => (i === 0 ? { ...l, items: [item] } : l)) }), 0.1)
      const part = house.surfaces.build(1024).geometries.get('leather')?.getAttribute('aPart')
      expect(part?.count).toBeGreaterThan(0)
      return new Set(Array.from({ length: part?.count ?? 0 }, (_, i) => part?.getX(i) ?? -1))
    }
    const own = new HouseBuilder(raw, 0.1).result.walls[0]?.part
    expect([...parts(true)]).toEqual([own])
    expect([...parts(false)]).not.toContain(own)
  })
})

describe('houses next door', () => {
  const raw = exampleHouse()
  const { ground } = raw.outside
  const next = { at: [ground.x[0] - 3, 0], size: [6, 8], eave: 5, ridge: 8, dormers: [{ side: 'front', x: [-1, 1], top: 7 }] }
  const away = { at: [ground.x[0] - 30, 0], size: [6, 8], eave: 5, ridge: 8 }
  const model = houseModelSchema.parse({ ...raw, outside: { ...raw.outside, around: { houses: [next, away], trees: [{ kind: 'tree', at: [0, ground.y[0] - 6], radius: 2, height: 8 }] } } })
  const { asides, surfaces } = new Around3D(model, new Parts(), 0.1)

  it('can be cut open below their eaves instead of vanishing, trees cannot', () => {
    expect(asides.map((a) => [a.attached, a.eave])).toEqual([[true, 4.95], [false, 4.95], [false, null]])
  })

  it('have a closed inside for when they are cut open', () => {
    const inside = surfaces.build(64).geometries.get('concrete')?.getAttribute('aPart')
    expect(new Set(Array.from({ length: inside?.count ?? 0 }, (_, i) => inside?.getX(i)))).toEqual(new Set(asides.slice(0, 2).map((a) => a.part)))
  })
})

describe('houses across the street', () => {
  const row = { walls: [{ ring: [[-5, 10], [5, 10], [5, 18], [-5, 18]] as [number, number][], near: [], eave: 5, ridge: 8 }] }

  it('are in the way of a line through their walls or roof, not of one above or beside them', () => {
    expect(blocks(row, [0, 30, 4], [0, 0, 1])).toBe(true)
    expect(blocks(row, [0, 30, 14], [0, 0, 1])).toBe(true)
    expect(blocks(row, [0, 30, 30], [0, 0, 1])).toBe(false)
    expect(blocks(row, [20, 30, 4], [18, 0, 1])).toBe(false)
    expect(blocks(row, [0, 8, 4], [0, 0, 1])).toBe(false)
  })
})

describe('what hangs on a wall', () => {
  const raw = exampleHouse()
  const [ground] = raw.levels
  if (ground === undefined) throw new Error('The example has no floor.')
  const wall = { from: [0, 0], to: [4, 0], thickness: 0.2, outer: true }
  const build = (items: object[]): HouseBuilder => new HouseBuilder(houseModelSchema.parse({ ...raw, levels: [{ ...ground, walls: [wall], items, stairs: [], spots: [] }] }), 0.1)
  const sill = { shape: 'box', at: [2, 0.3, 0.6], size: [2, 0.4, 0.03], material: 'white', hangs: true }
  /** The parts that something of this material belongs to. */
  const partsOf = (house: HouseBuilder, material: 'brass'): Set<number> => {
    const part = house.surfaces.build(256).geometries.get(material)?.getAttribute('aPart')
    return new Set(Array.from({ length: part?.count ?? 0 }, (_, i) => part?.getX(i) ?? -1))
  }

  it('takes along what stands on it when the wall sinks, but not what stands on the floor', () => {
    const pot = { shape: 'box', at: [2, 0.3, 0.63], size: [0.2, 0.2, 0.2], material: 'brass' }
    const onSill = build([sill, pot])
    expect(partsOf(onSill, 'brass')).toEqual(new Set([onSill.result.walls[0]?.part]))
    const loose = build([sill, { ...pot, at: [2, 0.3, 0] }])
    expect(partsOf(loose, 'brass').has(loose.result.walls[0]?.part ?? -1)).toBe(false)
  })

  it('has an open and a closed form of blinds and curtains', () => {
    const { shades } = build([
      { shape: 'blinds', at: [1, 0.2, 0.7], size: [1, 0.06, 1.7], material: 'dark', hangs: true },
      { shape: 'curtain', at: [3, 0.2, 0], size: [1.2, 0.1, 2.3], material: 'fabric', hangs: true, gather: 'left' },
    ]).result
    expect(new Set(shades.map((s) => s.open))).toEqual(new Set([true, false]))
  })

  it('draws a radiator and a bent pipe with finite geometry', () => {
    const house = build([
      { shape: 'radiator', at: [1, 0.2, 0.1], size: [1, 0.1, 0.6], material: 'white', hangs: true },
      { shape: 'tube', at: [3, 0.3, 1], size: [0.04, 0.04, 0.04], material: 'iron', path: [[0, 0, 0], [0.2, 0, 0], [0.2, 0, 0.4]], hangs: true },
    ])
    const { geometries } = house.surfaces.build(256)
    for (const name of ['white', 'iron'] as const) {
      const places = [...(geometries.get(name)?.getAttribute('position').array ?? [])]
      expect(places.length).toBeGreaterThan(0)
      expect(places.every(Number.isFinite)).toBe(true)
    }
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

describe('wallpaper with leaves', () => {
  it('has muted green leaves on a light ground', () => {
    const pixels = drawSurface('jungle', defaultColours.jungle, 1)?.map.image.data ?? []
    let [green, light] = [0, 0]
    for (let i = 0; i < pixels.length; i += 4) {
      const [r = 0, g = 0, b = 0] = [pixels[i], pixels[i + 1], pixels[i + 2]]
      if (g > r && g > b && r < 170) green++
      if (r > 190 && g > 190) light++
    }
    expect(green / (pixels.length / 4)).toBeGreaterThan(0.2)
    expect(light / (pixels.length / 4)).toBeGreaterThan(0.2)
  })
})
