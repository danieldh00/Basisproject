import { Vector2, type Camera, type Scene, type WebGLRenderer } from 'three'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import type { RoomSource } from '../model/lifelike'
import type { HouseModel } from '../model/schema'
import { Lifelike } from '../scene/lifelike'
import { Rooms } from '../scene/rooms'
import { takenUniforms } from '../scene/taken'

const above = { azimuth: 0, elevation: 0, clouds: 0, sunlight: {} } as never
const eye = { x: 0, y: 0, z: 0 }

/** A room without a graphics card: there as soon as its floor is open. */
function fakeRoom(level: number) {
  let open = false
  const room = {
    group: {}, floor: level * 3, share: 0, awaited: false, fresh: false, get taken() { return room.share }, get boxes() { return room.room.boxes }, dispose: vi.fn(), prepare: () => Promise.resolve(), update: vi.fn(), arrange: vi.fn(), furnished: () => null,
    room: { level, boxes: [{ x: [0, 1], y: [0, 2], z: [0, 2.5] }] },
    open: (l: unknown) => { open = l === level },
    step: () => {
      if (room.awaited) room.fresh = true
      const goal = open ? 1 : 0
      const moved = room.share !== goal
      room.share = goal
      return moved
    },
  }
  return room
}

describe('the lifelike rooms of the house', () => {
  const built: { level: number; room: ReturnType<typeof fakeRoom> }[] = []
  const load = vi.fn<(level: number) => Promise<Map<string, never>>>()

  beforeEach(() => {
    built.length = 0
    load.mockReset().mockImplementation((level) => Promise.resolve(new Map([[String(level), 0 as never]])))
    vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    vi.spyOn(Lifelike, 'build').mockImplementation((_renderer, files) => {
      const level = Number([...files.keys()][0])
      const room = fakeRoom(level)
      built.push({ level, room })
      return Promise.resolve(room as unknown as Lifelike)
    })
  })

  function make(small: boolean, levels = [0, 1, 1, 2], asked: number[] = []) {
    const taken = { ...takenUniforms(), uCut: { value: new Vector2() } }
    const list = levels.map((level): RoomSource => ({ level, load: () => { asked.push(level); return load(level) } }))
    const rooms = new Rooms({} as unknown as WebGLRenderer, { add: vi.fn() } as unknown as Scene, {} as unknown as Camera, { levels: [] } as unknown as HouseModel, taken, small, () => Promise.resolve(list), () => undefined)
    return { rooms, taken, step: () => rooms.step(0.1, true, eye, above, true) }
  }

  it('builds the open floor first and the others after it', async () => {
    const { rooms } = make(false)
    rooms.open(1)
    await rooms.load()
    expect(built.map((b) => b.level)).toEqual([1, 1, 0, 2])
  })

  it('asks for the files ahead of time, those of the first floor first, and only once', async () => {
    const asked: number[] = []
    const { rooms } = make(false, [0, 1, 0], asked)
    rooms.fetch()
    await vi.waitFor(() => { expect(asked).toEqual([0, 0, 1]) })
    expect(built).toHaveLength(0)
    await rooms.load()
    expect(asked).toEqual([0, 0, 1])
    expect(built.map((b) => b.level)).toEqual([0, 0, 1])
  })

  it('leaves out of the house what the rooms of the open floor draw', async () => {
    const { rooms, taken, step } = make(false)
    rooms.open(1)
    await rooms.load()
    expect(step()).toBe(true)
    expect(taken.uTakenCount.value).toBe(2)
    expect(taken.uTakenLow.value[0]?.toArray()).toEqual([0, 3, -2, 1])
    expect(step()).toBe(false)
    rooms.open(null)
    step()
    expect(taken.uTakenCount.value).toBe(0)
  })

  it('makes the rooms of a floor ready before it opens', async () => {
    const { rooms, step } = make(false)
    rooms.open(0)
    await rooms.load()
    const done = vi.fn()
    void rooms.expect(1, 60_000)?.then(done)
    await Promise.resolve()
    expect(done).not.toHaveBeenCalled()
    step()
    await vi.waitFor(() => { expect(done).toHaveBeenCalledOnce() })
    expect(built.every((b) => !b.room.awaited)).toBe(true)
  })

  it('waits for the rooms of every floor before the house is cut through', async () => {
    const { rooms, step } = make(false)
    const done = vi.fn()
    // Not known yet whether there are any rooms.
    expect(rooms.expect('all', 60_000)).toBeNull()
    await rooms.load()
    void rooms.expect('all', 60_000)?.then(done)
    expect(rooms.waiting).toBe(true)
    expect(built.every((b) => b.room.awaited)).toBe(true)
    step()
    await vi.waitFor(() => { expect(done).toHaveBeenCalledOnce() })
    expect(rooms.waiting).toBe(false)
  })

  it('does not wait for a floor without rooms, and never longer than asked', async () => {
    const { rooms } = make(false, [0, 1])
    await rooms.load()
    expect(rooms.expect(2, 60_000)).toBeNull()
    await expect(rooms.expect(1, 1)).resolves.toBeUndefined()
  })

  it('keeps every floor on a small screen until its graphics card runs out of memory', async () => {
    const { rooms, step } = make(true)
    await rooms.load()
    expect(built.map((b) => b.level)).toEqual([0, 1, 1, 2])
    rooms.drop()
    built.length = 0
    rooms.open(0)
    await vi.waitFor(() => { expect(built.map((b) => b.level)).toEqual([0]) })
    step()
    rooms.open(2)
    await vi.waitFor(() => { expect(built).toHaveLength(2) })
    step()
    expect(built[0]?.room.dispose).toHaveBeenCalledOnce()
    expect(built[1]?.room.dispose).not.toHaveBeenCalled()
  })

  it('goes on without a room that cannot be fetched and does not ask for it again', async () => {
    load.mockImplementation((level) => level === 1 ? Promise.reject(new Error('weg')) : Promise.resolve(new Map([[String(level), 0 as never]])))
    const { rooms } = make(false)
    await rooms.load()
    rooms.open(1)
    await rooms.load()
    expect(built.map((b) => b.level)).toEqual([0, 2])
    expect(load).toHaveBeenCalledTimes(4)
  })

  it('builds everything again after the graphics card lost its memory', async () => {
    const { rooms } = make(false, [0, 1])
    await rooms.load()
    rooms.drop()
    expect(built.every((b) => b.room.dispose.mock.calls.length === 1)).toBe(true)
    await rooms.load()
    expect(built).toHaveLength(4)
  })
})
