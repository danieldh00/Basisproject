import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope, ref } from 'vue'

import type { HouseContext } from '../context'
import { exampleDevices, exampleHouse } from '../demo/example'
import { proposals, walkway } from '../model/furnish'
import { followers, hitPiece, isMoved, itemOf, overlapOf, settled, standing, troubleOf, type FurnishedRoom, type Standing } from '../model/furniture'
import type { Layout, Placing } from '../model/layout'
import { lifelikeSchema, type RoomPlan } from '../model/lifelike'
import { lightOf } from '../model/lifelikeLight'
import { useArrange } from '../useArrange'
import { useEditing } from '../useEditing'
import { useFurniture } from '../useFurniture'
import { sampleRoom } from './room-file'

/** An invented room of five by eight metres: a door at each long side, windows at both ends. */
const plan: RoomPlan = {
  outline: [[0, 0], [5, 0], [5, 8], [0, 8]],
  fixed: [{ x: [4.6, 5], y: [6, 8], heater: false }],
  doors: [{ at: [5, 4], keep: { x: [4.2, 5], y: [3.5, 4.5] } }, { at: [5, 0.8], keep: { x: [4.2, 5], y: [0.3, 1.3] } }],
  windows: [{ x: [1, 4], y: [-0.3, 0] }, { x: [1, 4], y: [8, 8.3] }],
  lamps: [{ at: [2, 2], over: 'table', low: false }],
}
const { pieces } = lifelikeSchema.parse({
  ...sampleRoom().room,
  pieces: [
    { id: 'bank', name: 'Bank', kind: 'sofa', groups: ['floor'], at: [0.5, 6], turn: 90, size: [2, 0.9, 0.8] },
    { id: 'kleed', name: 'Kleed', kind: 'rug', groups: ['floor'], at: [1.8, 6], turn: 90, size: [2, 1.6, 0.01] },
    { id: 'rond', name: 'Ronde tafel', kind: 'coffee', groups: ['floor'], at: [1.8, 6], turn: 0, size: [0.8, 0.8, 0.45], swap: 'tafeltje' },
    { id: 'hoek', name: 'Vierkante tafel', kind: 'coffee', groups: ['floor'], at: [1.8, 6], turn: 0, size: [0.7, 0.7, 0.45], swap: 'tafeltje', spare: true },
    { id: 'eettafel', name: 'Eettafel', kind: 'table', groups: ['floor'], at: [2, 2], turn: 0, size: [0.9, 1.8, 0.75] },
    { id: 'stoel-1', name: 'Stoel 1', kind: 'chair', groups: ['floor'], at: [1.4, 2], turn: 90, size: [0.5, 0.5, 0.9] },
    { id: 'stoel-2', name: 'Stoel 2', kind: 'chair', groups: ['floor'], at: [2.6, 2], turn: -90, size: [0.5, 0.5, 0.9] },
  ],
})
const at = (layout: Layout = {}): Standing[] => standing(pieces, layout)
const find = (all: Standing[], id: string): Standing => all.find((s) => s.piece.id === id) ?? (() => { throw new Error(id) })()
const spot = (x: number, y: number, turn = 0): Placing => ({ spot: { level: 'begane-grond', at: [x, y, 0], turn } })

describe('where furniture stands', () => {
  it('follows the layout, and keeps a spare piece out until it is asked for', () => {
    expect(at().filter(isMoved)).toEqual([])
    expect(find(at(), 'hoek').there).toBe(false)
    const all = at({ [itemOf('hoek')]: { shown: true }, [itemOf('rond')]: { hidden: true }, [itemOf('bank')]: spot(2, 7, 180) })
    expect(all.filter(isMoved).map((s) => s.piece.id)).toEqual(['bank', 'rond', 'hoek'])
    expect(find(all, 'bank').pose).toEqual({ at: [2, 7], turn: 180 })
  })

  it('measures turned rectangles, not the boxes around them', () => {
    const one = { at: [0, 0] as [number, number], turn: 45, w: 2, d: 0.2 }
    expect(overlapOf(one, { at: [0.7, -0.7], turn: 45, w: 2, d: 0.2 })).toBe(0)
    expect(overlapOf(one, { at: [0.7, 0.7], turn: 45, w: 2, d: 0.2 })).toBeGreaterThan(0.1)
  })

  it('says what a piece is in the way of, but a chair may go under its table and all may stand on a rug', () => {
    const trouble = (id: string, layout: Layout): unknown => troubleOf(find(at(layout), id), at(layout), plan)
    for (const { piece } of at()) expect(trouble(piece.id, {})).toBeNull()
    expect(trouble('bank', { [itemOf('bank')]: spot(2, 2) })).toEqual({ kind: 'piece', name: 'Eettafel' })
    expect(trouble('bank', { [itemOf('bank')]: spot(4.4, 4, 90) })).toEqual({ kind: 'door' })
    expect(trouble('bank', { [itemOf('bank')]: spot(4, 7) })).toEqual({ kind: 'wall' })
  })

  it('stays between the walls, against one when it is close, and in whole centimetres', () => {
    const { piece } = find(at(), 'bank')
    const { at: [x, y], turn } = settled(piece, { at: [-3, 5.1234], turn: 450 }, plan)
    expect([x, y, turn]).toEqual([0.47, 5.12, 90])
    expect(settled(piece, { at: [2.5, 5], turn: 0 }, plan).at).toEqual([2.5, 5])
  })

  it('finds the piece under a finger from above, also when it is turned', () => {
    const bank = find(at({ [itemOf('bank')]: spot(2, 5, 90) }), 'bank')
    expect(hitPiece(bank, 0, [2, 5.9, 5], [0, 0, -1])).toBeCloseTo(4.2)
    expect(hitPiece(bank, 0, [2.9, 5, 5], [0, 0, -1])).toBeNull()
  })
})

describe('other arrangements', () => {
  it('proposes only what fits and leaves a way through', () => {
    const list = proposals(at(), plan)
    expect(list.length).toBeGreaterThanOrEqual(3)
    expect(new Set(list.map((p) => p.id)).size).toBe(list.length)
    for (const { poses, good, less } of list) {
      const all = at().map((s) => ({ ...s, pose: poses.get(s.piece.id) ?? s.pose }))
      expect(all.some(isMoved)).toBe(true)
      for (const s of all) expect(troubleOf(s, all, plan)).toBeNull()
      expect(walkway(all, plan)).toBeGreaterThan(0)
      expect([...good, ...less].length).toBeGreaterThan(0)
    }
    expect(list.every((p) => !p.poses.has('hoek'))).toBe(true)
  })

  it('sees that a way is shut', () => {
    const wall = [0, 1, 2].map((i): Standing => ({ ...find(at(), 'bank'), piece: { ...find(at(), 'bank').piece, id: `b${String(i)}` }, pose: { at: [1 + i * 1.9, 2.6], turn: 0 } }))
    expect(walkway([], plan)).toBeGreaterThan(0.8)
    expect(walkway(wall, plan)).toBe(0)
  })

  it('has nothing to say about a room without a sofa or without measurements', () => {
    expect(proposals(at().filter((s) => s.piece.kind !== 'sofa'), plan)).toEqual([])
    expect(proposals(at(), undefined)).toEqual([])
  })
})

describe('the light of a room with moved furniture', () => {
  it('takes the pictures without the furniture, and bends only what the sun gives back', () => {
    const { room } = sampleRoom()
    const [lamp] = room.lights
    if (lamp === undefined) throw new Error('no lamp')
    const free = { ...room, lights: [{ ...lamp, free: 'lm_lamp_free' }], sky: { ...room.sky, free: 'lm_sky_free' } }
    const now = { azimuth: 150, elevation: 30, clouds: 0, curtainsOpen: true, opened: true, lamps: [1] }
    expect(lightOf(free, now).parts.map((p) => p.map)).toEqual(expect.arrayContaining(['lm_lamp', 'lm_sky', 'sun_a']))
    const { parts } = lightOf(free, { ...now, loose: true })
    expect(parts.map((p) => p.map)).toEqual(expect.arrayContaining(['lm_lamp_free', 'lm_sky_free', 'lm_top', 'sun_a']))
    expect(parts.filter((p) => p.bent === true).every((p) => p.map.startsWith('sun'))).toBe(true)
  })
})

describe('arranging furniture', () => {
  const place = vi.fn((item: string, placing: Placing): Promise<Layout> => Promise.resolve({ [item]: placing }))
  function setup() {
    const house = exampleHouse()
    const level = house.levels[0]?.id ?? ''
    const room: FurnishedRoom = { name: 'Woonkamer', level, pieces, plan }
    const scope = effectScope()
    const all = scope.run(() => {
      const arrange = useArrange(() => place)
      const context = { model: house, file: exampleDevices(), arrange } as unknown as HouseContext
      const edit = useEditing(() => context, () => ({ level: 0, room: null }))
      const open = ref<number | null>(0)
      const furniture = useFurniture(() => context, () => open.value, edit)
      furniture.rooms.value = [room]
      return { arrange, edit, furniture, open, level }
    })
    if (all === undefined) throw new Error('no scope')
    return { ...all, stop: () => { scope.stop() } }
  }
  beforeEach(() => {
    vi.useFakeTimers()
    place.mockClear()
  })
  afterEach(() => {
    vi.useRealTimers()
  })

  it('takes the chairs along with their table, as one step to undo', async () => {
    const { arrange, edit, furniture, stop } = setup()
    edit.choose('piece:eettafel')
    furniture.slide(0.5, 0)
    expect(Object.keys(arrange.layout.value).sort()).toEqual(['piece-eettafel', 'piece-stoel-1', 'piece-stoel-2'])
    expect(arrange.layout.value['piece-stoel-1']?.spot?.at).toEqual([1.9, 2, 0])
    furniture.turn(90)
    expect(arrange.layout.value['piece-stoel-1']?.spot).toMatchObject({ at: [2.5, 1.4, 0], turn: 180 })
    await vi.runAllTimersAsync()
    expect(place).toHaveBeenCalledTimes(3)
    arrange.undo()
    expect(arrange.layout.value).toEqual({})
    furniture.join(false)
    expect(followers(find(furniture.all.value, 'eettafel'), furniture.all.value)).toHaveLength(2)
    furniture.slide(0.1, 0)
    expect(Object.keys(arrange.layout.value)).toEqual(['piece-eettafel'])
    stop()
  })

  it('swaps a piece for the other one on the same spot, and takes one away', () => {
    const { arrange, edit, furniture, stop } = setup()
    edit.choose('piece:rond')
    furniture.slide(0.3, 0)
    expect(furniture.others.value.map((o) => o.id)).toEqual(['hoek'])
    furniture.swap('hoek')
    expect(edit.chosen.value).toBe('piece:hoek')
    expect(arrange.layout.value).toMatchObject({ 'piece-rond': { hidden: true }, 'piece-hoek': { shown: true, spot: { at: [2.1, 6, 0] } } })
    furniture.present('hoek', false)
    expect(edit.chosen.value).toBeNull()
    expect(furniture.all.value.filter((s) => s.there).map((s) => s.piece.id)).not.toContain('hoek')
    stop()
  })

  it('tries a proposal, compares it with the real room, and goes back', async () => {
    vi.useRealTimers()
    const { arrange, furniture, stop } = setup()
    furniture.arrange(true)
    await vi.waitFor(() => { expect(furniture.proposals.value).not.toBeNull() }, 10_000)
    const [first] = furniture.proposals.value ?? []
    if (first === undefined) throw new Error('no proposal')
    furniture.attempt(first)
    expect(furniture.tried.value).toBe(first.id)
    expect(furniture.changed.value).toBe(true)
    const trial = arrange.layout.value
    furniture.look(false)
    expect(arrange.layout.value).toEqual({})
    expect(furniture.paused.value).toBe(true)
    furniture.look(true)
    expect(arrange.layout.value).toEqual(trial)
    expect(furniture.paused.value).toBe(false)
    furniture.clear()
    expect(arrange.layout.value).toEqual({})
    expect(furniture.changed.value).toBe(false)
    expect(furniture.paused.value).toBe(false)
    stop()
  })

  it('saves the real room when it is put back, so it is still there after opening the page again', async () => {
    const { edit, furniture, stop } = setup()
    edit.choose('piece:bank')
    furniture.slide(0.2, 0)
    await vi.runAllTimersAsync()
    place.mockClear()
    furniture.look(false)
    await vi.runAllTimersAsync()
    expect(place).toHaveBeenCalledExactlyOnceWith('piece-bank', {})
    expect(furniture.changed.value).toBe(false)
    // Whoever then moves something starts from the real room, with a new trial.
    edit.choose('piece:bank')
    furniture.slide(0.1, 0)
    furniture.clear()
    expect(furniture.paused.value).toBe(false)
    stop()
  })

  it('keeps other entries of the layout as they are', () => {
    const { arrange, edit, furniture, stop } = setup()
    arrange.receive({ lamp: { hidden: true } })
    edit.choose('piece:bank')
    furniture.slide(0.2, 0)
    furniture.clear()
    expect(arrange.layout.value).toEqual({ lamp: { hidden: true } })
    stop()
  })
})
