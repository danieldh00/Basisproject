// @vitest-environment node
import { describe, expect, it } from 'vitest'

import { corners, directions, leftOut, readRoom, readShapes, unpack, words, type Files } from '../model/lifelike'
import { lightOf, nearest, type RoomMoment } from '../model/lifelikeLight'
import { roomFile, sampleRoom, shapes } from './room-file'

const shared = (file = roomFile()): Files => unpack(unpack(file).get('shared') as Uint8Array<ArrayBuffer>)
const noon: RoomMoment = { azimuth: 180, elevation: 25, clouds: 0, curtainsOpen: true, opened: false, lamps: [0] }
const total = (list: number[]): number => list.reduce((a, b) => a + b, 0)

describe('reading a room file', () => {
  it('gives back the shapes as they were packed', async () => {
    const files = shared()
    const mesh = readRoom(files).meshes[0]
    if (mesh === undefined) throw new Error('no mesh')
    const all = await readShapes(files)
    expect([...words(all, mesh.at, 8, 3)]).toEqual(shapes.at)
    expect([...directions(all, mesh.normal, 8)]).toEqual(shapes.normal)
    expect([...words(all, mesh.uv, 8, 2)]).toEqual(shapes.uv)
    expect([...corners(all, mesh.index, 4, 8)]).toEqual(shapes.index)
  })

  it('refuses something else, half a file and corners that do not exist', async () => {
    const whole = roomFile()
    expect(() => unpack(new TextEncoder().encode('{"levels":[]}'))).toThrow()
    expect(() => unpack(whole.slice(0, whole.length - 1))).toThrow('niet compleet')
    expect(() => readRoom(new Map())).toThrow()
    const newer = new Map([['manifest', new TextEncoder().encode('{"version":2}')]])
    expect(() => readRoom(newer)).toThrow()
    const files = shared()
    const all = await readShapes(files)
    const mesh = readRoom(files).meshes[0]
    expect(() => corners(all, mesh?.index ?? [0, 0], 4, 3)).toThrow('niet compleet')
  })

  it('leaves out what is between the viewer and the room, and the curtains that are not there', () => {
    const { room } = sampleRoom()
    const seen = (eye: [number, number, number], open: boolean): string[] => room.groups.filter((_, i) => leftOut(room, eye, open)[i] === false).map((g) => g.id)
    expect(seen([2, -5, 3], true)).toEqual(['floor', 'wall', 'corner', 'up'])
    expect(seen([2, 5, 3], false)).toEqual(['floor', 'corner', 'down'])
    expect(seen([-2, 5, 3], false)).toEqual(['floor', 'down'])
  })
})

describe('the light in a lifelike room', () => {
  const { room } = sampleRoom()

  it('mixes the places of the sun around it and forgets the sun where nothing was worked out', () => {
    const between = nearest(room.sun, 180, 20)
    expect(between).toHaveLength(2)
    expect(between[0]?.share).toBeCloseTo(between[1]?.share ?? 0)
    expect(nearest(room.sun, 150, 20)[0]).toEqual({ index: 0, share: expect.closeTo(1, 1) as number })
    expect(nearest(room.sun, 0, 20)).toEqual([])
  })

  it('follows the dim level of a lamp', () => {
    const night = { ...noon, elevation: -30, curtainsOpen: false }
    const strength = (level: number): number => total(lightOf(room, { ...night, lamps: [level] }).parts.find((p) => p.map === 'lm_lamp')?.strength.slice() ?? [0])
    expect(strength(0)).toBe(0)
    expect(strength(0.5)).toBeGreaterThan(0)
    expect(strength(1)).toBeGreaterThan(strength(0.5) * 2)
    // Also after the eye has got used to it.
    const seen = (level: number): number => strength(level) * lightOf(room, { ...night, lamps: [level] }).exposure
    expect(seen(0.25)).toBeLessThan(seen(0.6) * 0.5)
    expect(seen(0.6)).toBeLessThan(seen(1) * 0.75)
    const whole = (level: number): number => { const l = lightOf(room, { ...night, opened: true, lamps: [level] }); return l.level * l.exposure }
    expect(whole(0)).toBeLessThan(whole(0.6))
  })

  it('is darker below a stairwell with its lamps off, and just as bright with them on', () => {
    const night = { ...noon, elevation: -30, opened: true }
    const seen = (now: Partial<RoomMoment>): number => { const l = lightOf(room, { ...night, ...now }); return l.level * l.exposure }
    expect(seen({ below: true })).toBeLessThan(seen({}) * 0.5)
    expect(seen({ below: true, lamps: [1] })).toBeGreaterThan(seen({ lamps: [1] }) * 0.8)
  })

  it('leaves a room without a lamp dark in the cut house, where the ceilings are still there', () => {
    const night = { ...noon, elevation: -30, opened: true }
    const seen = (now: Partial<RoomMoment>): number => { const l = lightOf(room, { ...night, ...now }); return l.level * l.exposure }
    expect(seen({ cut: true })).toBeLessThan(seen({}) * 0.6)
    expect(lightOf(room, { ...night, cut: true }).least).toBeGreaterThan(0)
    expect(seen({ cut: true, lamps: [1] })).toBeGreaterThan(seen({ cut: true }) * 2)
  })

  it('lets the sun in only through open curtains and a clear sky', () => {
    const maps = (now: Partial<RoomMoment>): string[] => lightOf(room, { ...noon, ...now }).parts.map((p) => p.map)
    expect(maps({})).toEqual(['lm_sky', 'sun_a', 'sun_b'])
    expect(maps({ curtainsOpen: false })).toEqual([])
    expect(maps({ elevation: -20 })).toEqual(['lm_sky'])
    expect(total(lightOf(room, { ...noon, clouds: 1 }).sun)).toBeLessThan(total(lightOf(room, noon).sun) * 0.1)
  })

  it('opens the eye further in the dark, but the evening stays darker', () => {
    const day = lightOf(room, noon)
    const evening = lightOf(room, { ...noon, elevation: -30, lamps: [1] })
    expect(evening.exposure).toBeGreaterThan(day.exposure)
    expect(evening.exposure * evening.level).toBeLessThan(day.exposure * day.level)
  })
})
