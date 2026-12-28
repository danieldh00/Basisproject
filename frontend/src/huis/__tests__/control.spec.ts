import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, effectScope, nextTick, shallowRef, type EffectScope } from 'vue'

import type { HouseCommand, HouseStates } from '@/api/house'

import { exampleDevices, exampleHouse, exampleList, exampleSource } from '../demo/example'
import { roomAt, snap } from '../model/arrange'
import { abilityOf, type Wish } from '../model/control'
import type { Device } from '../model/devices'
import { layoutSchema, sameLayout, type Layout } from '../model/layout'
import { placeDevices } from '../model/place'
import { corners, routes } from '../model/routes'
import { useArrange } from '../useArrange'
import { useControl } from '../useControl'

/** Switching and the edit mode (ADR 0081). */
const house = exampleHouse()
const file = exampleDevices()
const device = (id: string): Device => {
  const found = file.devices.find((d) => d.id === id)
  if (found === undefined) throw new Error(id)
  return found
}
let scope: EffectScope
beforeEach(() => {
  scope = effectScope()
})
afterEach(() => {
  scope.stop()
  vi.useRealTimers()
})
const inScope = <T>(run: () => T): T => {
  const made = scope.run(run)
  if (made === undefined) throw new Error('scope')
  return made
}

describe('what a device can do', () => {
  it('follows what Home Assistant says about it', async () => {
    const { states } = await exampleSource().states()
    expect(abilityOf(device('leeslamp'), states)).toMatchObject({ confirm: false, ready: true, on: true, warmth: { min: 2200, max: 6500 }, colour: { value: null } })
    expect(abilityOf(device('buitenlamp'), states)).toMatchObject({ on: false, brightness: null, warmth: null, colour: null })
    expect(abilityOf(device('thermostaat'), states)?.heating).toMatchObject({ goal: 20.5, step: 0.5, modes: ['off', 'heat'] })
  })

  it('is nothing for a device the server gives no controls', async () => {
    const { states } = await exampleSource().states()
    expect(abilityOf(device('koelkast'), states)).toBeNull()
  })

  it('is not ready without contact', () => {
    expect(abilityOf(device('leeslamp'), {})).toMatchObject({ ready: false, on: false })
  })
})

describe('sending a command', () => {
  const wish: Wish = { device: 'leeslamp', action: 'power', value: false }
  const sent: HouseCommand = { id: 'c1', device: 'leeslamp', action: 'power', status: 'waiting', error: null }
  async function start(deliver: (wish: Wish) => Promise<HouseCommand> = () => Promise.resolve(sent)) {
    const first = await exampleSource().states()
    const states = shallowRef<HouseStates | null>(first)
    const clock = { now: 0 }
    const control = inScope(() => useControl(() => file, computed(() => states.value), deliver, vi.fn(), () => clock.now))
    const answer = async (command: Partial<HouseCommand>): Promise<void> => {
      states.value = { ...first, commands: [{ ...sent, ...command }] }
      await nextTick()
    }
    return { control, states, first, clock, answer }
  }

  it('is busy until Home Assistant confirms, and keeps the old state meanwhile', async () => {
    const { control, answer } = await start()
    await control.send(wish)
    expect(control.busy('leeslamp')).toBe(true)
    await answer({ status: 'sent' })
    expect(control.busy('leeslamp')).toBe(true)
    expect(control.ability('leeslamp')?.on).toBe(true)
    await answer({ status: 'done' })
    expect(control.busy('leeslamp')).toBe(false)
    expect(control.problem('leeslamp')).toBeNull()
  })

  it('says what went wrong', async () => {
    const { control, answer } = await start()
    await control.send(wish)
    await answer({ status: 'failed', error: 'not_confirmed' })
    expect(control.busy('leeslamp')).toBe(false)
    expect(control.problem('leeslamp')).toContain('bevestigt de nieuwe stand niet')
  })

  it('says so when sending fails or no answer comes', async () => {
    const failing = await start(() => Promise.reject(new Error('net')))
    await failing.control.send(wish)
    expect(failing.control.problem('leeslamp')).toBe('Versturen mislukt.')

    const silent = await start()
    await silent.control.send(wish)
    silent.clock.now = 31_000
    await silent.answer({ status: 'sent' })
    expect(silent.control.problem('leeslamp')).toContain('geen antwoord')
  })

  it('sends nothing while the values are not live', async () => {
    const deliver = vi.fn(() => Promise.resolve(sent))
    const { control, states, first } = await start(deliver)
    states.value = { ...first, live: false }
    expect(control.enabled.value).toBe(false)
    await control.send(wish)
    expect(deliver).not.toHaveBeenCalled()
  })
})

describe('saving where things stand', () => {
  const spot = (x: number): Layout[string] => ({ spot: { level: 'begane-grond', at: [x, 1, 0], turn: 0 } })

  it('shows a step at once, saves small steps as one and undoes them as one', async () => {
    vi.useFakeTimers()
    let server: Layout = {}
    const place = vi.fn((item: string, placing: Layout[string]) => Promise.resolve((server = { ...server, [item]: placing })))
    const arrange = inScope(() => useArrange(() => place))
    arrange.save('oven', spot(1))
    arrange.save('oven', spot(2))
    expect(arrange.layout.value.oven).toEqual(spot(2))
    expect(arrange.saving.value).toBe(true)
    await vi.advanceTimersByTimeAsync(500)
    expect(place).toHaveBeenCalledExactlyOnceWith('oven', spot(2))
    expect(arrange.saving.value).toBe(false)

    arrange.undo()
    expect(arrange.layout.value.oven).toBeUndefined()
    await vi.advanceTimersByTimeAsync(500)
    expect(place).toHaveBeenLastCalledWith('oven', {})
    expect(arrange.canUndo.value).toBe(false)
  })

  it('goes back when saving fails, and says so', async () => {
    vi.useFakeTimers()
    const arrange = inScope(() => useArrange(() => () => Promise.reject(new Error('net'))))
    arrange.receive({ oven: spot(1) })
    arrange.save('oven', spot(2))
    await vi.advanceTimersByTimeAsync(500)
    expect(arrange.layout.value.oven).toEqual(spot(1))
    expect(arrange.problem.value).toContain('Opslaan mislukt')
  })

  it('keeps the layout it has when the server says the same in another order', async () => {
    vi.useFakeTimers()
    const first = { oven: spot(1), leeslamp: { hidden: true } }
    const same = (): Layout => ({ leeslamp: { hidden: true }, oven: { spot: { turn: 0, at: [1, 1, 0], level: 'begane-grond' } } })
    const place = vi.fn(() => Promise.resolve<Layout>({ ...same(), oven: spot(2) }))
    const arrange = inScope(() => useArrange(() => place))
    arrange.receive(first)
    expect(sameLayout(first, same())).toBe(true)
    arrange.receive(same())
    expect(arrange.layout.value).toBe(first)

    // Nor does the answer to its own step change anything again.
    arrange.save('oven', spot(2))
    const moved = arrange.layout.value
    await vi.advanceTimersByTimeAsync(500)
    expect(place).toHaveBeenCalledOnce()
    expect(arrange.layout.value).toBe(moved)

    arrange.receive({ oven: spot(3) })
    expect(arrange.layout.value).toEqual({ oven: spot(3) })
  })

  it('does not lose a step to an older layout from the server', () => {
    vi.useFakeTimers()
    const arrange = inScope(() => useArrange(() => (item, placing) => Promise.resolve({ [item]: placing })))
    arrange.save('oven', spot(2))
    arrange.receive({ oven: spot(1) })
    expect(arrange.layout.value.oven).toEqual(spot(2))
  })
})

describe('the layout', () => {
  it('goes before the house file and the automatic spot', () => {
    const level = device('leeslamp').level
    const placed = placeDevices(exampleList(), house, { leeslamp: { spot: { level, at: [1.5, 1.25, 0.4], turn: 90 } }, oven: { hidden: true } })
    expect(placed.devices.find((d) => d.id === 'leeslamp')).toMatchObject({ at: [1.5, 1.25, 0.4], turn: 90, estimated: false, placed: true })
    expect(placed.devices.find((d) => d.id === 'oven')?.hidden).toBe(true)
  })

  it('ignores a spot on a level the house no longer has', () => {
    const placed = placeDevices(exampleList(), house, { leeslamp: { spot: { level: 'kelder', at: [0, 0, 0], turn: 0 } } })
    expect(placed.devices.find((d) => d.id === 'leeslamp')?.level).toBe(device('leeslamp').level)
  })

  it('leads a stream along the corners the owner chose', () => {
    const own = placeDevices(exampleList(), house, { oven: { route: [[1, 1, 0.2], [2, 1, 0.2]] } })
    const route = routes(house, own).find((r) => r.id === 'oven')
    if (route === undefined) throw new Error('oven')
    expect(corners(route)).toEqual(expect.arrayContaining([[1, 1, 0.2], [2, 1, 0.2]]))
  })

  it('leads a stream as the house file says, unless the owner moved it', () => {
    const known = { ...house, routes: { solar: [[1, 1, -0.5]] satisfies [number, number, number][] } }
    const course = (layout: Layout) => corners(routes(known, placeDevices(exampleList(), known, layout)).find((r) => r.id === 'solar') ?? { id: '', kind: 'solar', device: null, level: 0, points: [] })
    expect(course({})).toEqual([[1, 1, -0.5]])
    expect(course({ solar: { route: [[2, 2, 0.1]] } })).toEqual([[2, 2, 0.1]])
  })

  it('reads an empty PHP array as no layout', () => {
    expect(layoutSchema.parse([])).toEqual({})
  })

  it('puts a thing for on the wall against it, in whole centimetres', () => {
    const thermostat = device('thermostaat')
    const room = house.levels.find((l) => l.id === thermostat.level)?.rooms.find((r) => r.id === thermostat.room)
    const [x, y] = room?.outline[0] ?? [0, 0]
    const [nx] = room?.outline[1] ?? [0, 0]
    const at = snap(house, thermostat, [(x + nx) / 2, y + 0.1234, 1.5]).at
    expect(at[1]).toBeCloseTo(y + 0.02, 2)
    expect(roomAt(house, thermostat.level, at)).toBe(thermostat.room)
  })
})
