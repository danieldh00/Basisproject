import { Box3, Vector2, Vector3, Vector4, type BufferAttribute, type BufferGeometry } from 'three'
import { describe, expect, it } from 'vitest'

import type { HouseContext } from '../context'
import { exampleDevices, exampleHouse } from '../demo/example'
import { marks } from '../marks'
import type { DeviceNow } from '../model/live'
import { houseModelSchema } from '../model/schema'
import { isBehind } from '../scene/devices'
import { HouseBuilder } from '../scene/house'
import { isLittered, plant, seasonOf, type Season } from '../scene/plants'
import { seeded } from '../scene/random'
import { curtain, duvet, pillow } from '../scene/soft'
import { MAX_SPOTS, Spots, type SpotUniforms } from '../scene/spots'
import { SurfaceBuilder, type SurfaceName } from '../scene/surfaces'

const uniforms = (): SpotUniforms => ({
  uSpotCount: { value: 0 },
  uSpotAt: { value: Array.from({ length: MAX_SPOTS }, () => new Vector4()) },
  uSpotRoom: { value: Array.from({ length: MAX_SPOTS }, () => new Vector4()) },
  uSpotLight: { value: Array.from({ length: MAX_SPOTS }, () => new Vector3()) },
})

describe('spots', () => {
  const house = exampleHouse()
  const file = exampleDevices()
  const device = file.devices.find((d) => d.entities.state !== undefined && d.kind !== 'ceiling-lamp')
  if (device === undefined) throw new Error('The example has no switch.')
  const [first] = house.levels
  const room = first?.rooms[0]
  if (first === undefined || room === undefined) throw new Error('The example has no room.')
  const xs = room.outline.map((p) => p[0])
  const ys = room.outline.map((p) => p[1])
  const middle = new Vector2((Math.min(...xs) + Math.max(...xs)) / 2, (Math.min(...ys) + Math.max(...ys)) / 2)
  first.spots = [{ at: [[middle.x, middle.y, 2.4]], entity: device.entities.state ?? '' }]
  const own = { ...file, devices: file.devices.filter((d) => d.kind !== 'ceiling-lamp') }
  const lit = (level: number): Map<string, DeviceNow> => new Map([[device.id, { glow: { level, colour: [255, 220, 180] } } as unknown as DeviceNow]])

  it('gives less light when the lamp is dimmed', () => {
    const u = uniforms()
    const spots = new Spots(house, u)
    spots.open(0)
    const strength = [1, 0.5, 0.1].map((level) => {
      spots.update(own, lit(level))
      expect(u.uSpotCount.value).toBe(1)
      return u.uSpotLight.value[0]?.x ?? 0
    })
    expect(strength[0]).toBeGreaterThan((strength[1] ?? 0) * 1.8)
    expect(strength[1]).toBeGreaterThan((strength[2] ?? 0) * 1.8)
    expect(strength[2]).toBeGreaterThan(0)
  })

  it('lights only the open floor, and every floor of the cut house', () => {
    const u = uniforms()
    const spots = new Spots(house, u)
    spots.update(own, lit(1))
    expect(u.uSpotCount.value).toBe(0)
    spots.open(1)
    expect(u.uSpotCount.value).toBe(0)
    spots.open('all')
    expect(u.uSpotCount.value).toBe(1)
  })

  it('stays inside the walls of its room', () => {
    const u = uniforms()
    const spots = new Spots(house, u)
    spots.open(0)
    spots.update(own, lit(1))
    expect(u.uSpotRoom.value[0]?.x).toBeCloseTo(Math.min(...xs) - 0.02)
    expect(u.uSpotRoom.value[0]?.y).toBeCloseTo(Math.max(...xs) + 0.02)
  })
})

describe('surroundings', () => {
  it('follows the seasons, with fallen leaves from October until the spring', () => {
    const seasons = [0, 3, 6, 9, 11].map((month) => seasonOf(new Date(2026, month, 15)))
    expect(seasons).toEqual(['winter', 'spring', 'summer', 'autumn', 'winter'])
    expect(seasons.map(isLittered)).toEqual([true, false, false, true, true])
  })

  it('has flowers in summer, a cut back dahlia in winter and a low plant that stays green', () => {
    const drawn = (kind: 'dahlia' | 'cover' | 'stems', season: Season): SurfaceName[] => {
      const surfaces = new SurfaceBuilder()
      plant(surfaces, seeded(1), { kind, at: [0, 0], radius: 0.4, height: 0.8, blossom: false, bloom: 'orange' }, { part: 0, level: 0, receives: 0 }, 1, 0, season)
      return [...surfaces.build(64).geometries.keys()]
    }
    expect(drawn('dahlia', 'summer')).toContain('petals')
    expect(drawn('dahlia', 'winter')).toEqual([])
    expect(drawn('cover', 'winter')).toEqual(['foliage'])
    expect(drawn('stems', 'winter')).toEqual(['bark', 'twigs'])
  })

  it('covers the ground with leaves in autumn and lays a bent path and an edging', () => {
    const house = exampleHouse()
    house.outside.paths = [{ line: [[0, 4], [0.5, 5], [0, 6]], width: 1, z: 0.02, material: 'clinkers' }]
    house.outside.fences = [{ from: [1, 6], to: [3, 6], height: 0.3, material: 'asphalt', kind: 'palisade' }]
    house.outside.litter = [{ x: [-3, 3], y: [4, 7], z: 0.03, amount: 1 }]
    const model = houseModelSchema.parse(house)
    const names = (season: Season): SurfaceName[] => [...new HouseBuilder(model, 0.5, season).surfaces.build(1024).geometries.keys()]
    expect(names('autumn')).toEqual(expect.arrayContaining(['clinkers', 'asphalt', 'litter-fresh']))
    expect(names('summer')).not.toContain('litter-fresh')
  })

  it('keeps a path free of fallen leaves', () => {
    const house = exampleHouse()
    house.outside.paths = [{ line: [[0, 4], [0, 7]], width: 1, z: 0.02, material: 'clinkers' }]
    house.outside.litter = [{ x: [-3, 3], y: [4, 7], z: 0.03, amount: 2 }]
    house.outside.plants = []
    house.outside.around = { land: [], houses: [], trees: [], borders: [] }
    const { geometries } = new HouseBuilder(houseModelSchema.parse(house), 1, 'winter').surfaces.build(1024)
    const p = geometries.get('litter')?.getAttribute('position')
    const at = Array.from({ length: p?.count ?? 0 }, (_, i) => Math.abs(p?.getX(i) ?? 0))
    expect(at.length).toBeGreaterThan(0)
    expect(Math.min(...at)).toBeGreaterThan(0.49)
  })

  it('draws bedding and curtains that stay within their size', () => {
    const wide = (parts: BufferGeometry[]): number => {
      const box = new Box3()
      for (const part of parts) box.union(new Box3().setFromBufferAttribute(part.getAttribute('position') as BufferAttribute))
      return box.max.x - box.min.x
    }
    expect(wide(pillow(0.6, 0.4, 0.15, 1, 1))).toBeCloseTo(0.6, 1)
    expect(wide(duvet(1.6, 1.4, 0.3, 1, 1))).toBeLessThan(1.8)
    expect(wide(curtain(1, 0.1, 2.4, 1, 1))).toBeLessThan(1.1)
  })

  it('accepts a tree that always stays in view', () => {
    const house = exampleHouse()
    const { around } = house.outside
    house.outside.around = { ...around, trees: [{ kind: 'conifer', at: [0, -14], radius: 2, height: 12, keep: true }] }
    expect(houseModelSchema.parse(house).outside.around.trees[0]?.keep).toBe(true)
  })
})

describe('cross-section', () => {
  it('names the rooms of every floor', () => {
    const house = exampleHouse()
    const names = marks(house, null, { level: null, room: null, energy: false, shown: false }, null, [], false, true).map((m) => m.id)
    expect(names).toHaveLength(house.levels.flatMap((l) => l.rooms).length)
  })
})

describe('names outside', () => {
  const house = exampleHouse()
  const data = { devices: { value: new Map<string, DeviceNow>() }, energy: { value: undefined }, rooms: { value: new Map() }, control: { busy: () => false } }
  const context = { model: house, file: exampleDevices(), data } as unknown as HouseContext
  const lamp = 'device:buitenlamp'
  const names = (energy: boolean, level: number | null = null, cut = false): string[] =>
    marks(house, context, { level, room: null, energy, shown: false }, null, [], false, cut).map((m) => m.id)

  it('always names the lamp in the garden while the house is closed', () => {
    expect(names(false)).toEqual([lamp])
  })

  it('leaves it out of the power view, an open floor and the cross-section', () => {
    expect(names(true)).not.toContain(lamp)
    expect(names(false, 0)).not.toContain(lamp)
    expect(names(false, null, true)).not.toContain(lamp)
  })

  it('hides the name when the wall is in between', () => {
    expect(isBehind({ at: [0, -4, 2], turn: 0 }, [3, -20, 12])).toBe(false)
    expect(isBehind({ at: [0, -4, 2], turn: 0 }, [3, 20, 12])).toBe(true)
    expect(isBehind({ at: [3, 0, 2], turn: 90 }, [15, 0, 12])).toBe(false)
    expect(isBehind({ at: [3, 0, 2], turn: 90 }, [-15, 0, 12])).toBe(true)
  })
})
