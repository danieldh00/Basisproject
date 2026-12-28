import { describe, expect, it } from 'vitest'

import type { HouseHistory, HouseStates } from '@/api/house'

import { exampleDevices, exampleHouse, exampleList } from '../demo/example'
import { flows, streamFacts } from '../model/flow'
import { counted, energyHistory, periodName, reachesToday, stepDate, withThisHour } from '../model/history'
import { deviceNow, energyNow, roomNow, type DeviceNow } from '../model/live'
import { beside, overlap, settle, slideFree } from '../model/placing'
import { placeDevices } from '../model/place'
import { contains } from '../model/rooms'
import { routes, smoothPath, strength } from '../model/routes'
import { weatherNow, windText } from '../model/weather'

const file = exampleDevices()
const house = exampleHouse()
const now = Date.parse('2026-06-10T12:00:00Z')
type States = HouseStates['states']
const state = (value: string | number, attributes: States[string]['attributes'] = {}, minutesAgo = 0): States[string] => {
  const at = new Date(now - minutesAgo * 60_000).toISOString()
  return { name: 'x', state: String(value), unit: null, changed_at: at, reported_at: at, attributes }
}
const s = (k: string): string => `sensor.voorbeeld_${k}`
const device = (id: string): (typeof file.devices)[number] => {
  const found = file.devices.find((d) => d.id === id)
  if (found === undefined) throw new Error(id)
  return found
}
const all = (states: States): Map<string, DeviceNow> => new Map(file.devices.map((d) => [d.id, deviceNow(d, states, now)]))

describe('a device', () => {
  it('without a value is unavailable, never zero or off', () => {
    expect(deviceNow(device('koelkast'), {}, now)).toMatchObject({ condition: 'unknown', power: null, text: 'Niet beschikbaar' })
    expect(deviceNow(device('leeslamp'), { 'light.voorbeeld_leeslamp': state('unavailable') }, now)).toMatchObject({ condition: 'unknown', glow: null })
  })

  it('gives a lamp its own colour and brightness', () => {
    const lit = deviceNow(device('leeslamp'), { 'light.voorbeeld_leeslamp': state('on', { brightness: 51, rgb_color: [10, 20, 200] }) }, now)
    expect(lit).toMatchObject({ condition: 'on', text: '20%', glow: { colour: [10, 20, 200], level: 0.2 } })
  })

  it('warns calmly for an empty battery and for danger', () => {
    expect(deviceNow(device('afstandsbediening'), { [s('afstandsbediening_batterij')]: state(9) }, now).warnings).toEqual(['Batterij bijna leeg (9%)'])
    const smoke = device('rookmelder-keuken')
    expect(deviceNow(smoke, { 'binary_sensor.voorbeeld_rook_keuken': state('on') }, now)).toMatchObject({ text: 'Alarm', warnings: ['Rook gemeten'] })
    expect(deviceNow(smoke, { 'binary_sensor.voorbeeld_rook_keuken_batterij': state('off') }, now).condition).toBe('unknown')
  })

  it('does not show the last percentage of a machine that stands still', () => {
    const washer = (watts: number): DeviceNow => deviceNow(device('wasmachine'), { [s('wasmachine_power')]: state(watts), [s('was_voortgang')]: state(91) }, now)
    expect(washer(0).facts).toEqual([])
    expect(washer(400).facts).toEqual([{ name: 'Programma', value: '91%' }])
  })
})

describe('the energy of the house', () => {
  const base = { [s('net_power')]: state(-200), [s('zon_power')]: state(1000, {}, 4), [s('oven_power')]: state(500), [s('koelkast_power')]: state('unavailable') }

  it('adds up grid and sun, and calls the rest not measured', () => {
    expect(energyNow(file, base, now)).toMatchObject({ use: 800, toGrid: 200, fromGrid: 0, solarToHouse: 800, unmeasured: 300 })
  })

  it('does not count with an old solar value, except at night when it is zero', () => {
    const old = { ...base, [s('zon_power')]: state(1000, {}, 45) }
    expect(energyNow(file, old, now)).toMatchObject({ solar: null, use: null, unmeasured: null })
    expect(energyNow(file, { ...old, [s('net_power')]: state(300), 'sun.sun': state('below_horizon', { elevation: -20 }) }, now)).toMatchObject({ solar: 0, use: 300 })
  })

  it('adds up a room without counting a missing meter as zero', () => {
    const kitchen = file.devices.filter((d) => d.room === 'keuken')
    expect(roomNow(kitchen, all(base)).power).toBe(500)
    expect(roomNow(kitchen, all({})).power).toBeNull()
  })

  it('shows main streams outside and every measured device in a room', () => {
    const devices = all(base)
    const energy = energyNow(file, base, now)
    const view = { level: null, room: null, energy: true, shown: true }
    expect([...flows(house, file, view, energy, devices).keys()]).toEqual(['grid', 'solar', 'unmeasured', 'oven'])
    expect([...flows(house, file, { ...view, level: 0, room: 'keuken' }, energy, devices).keys()]).toEqual(['oven'])
    expect(flows(house, file, { ...view, energy: false, shown: false }, energy, devices).size).toBe(0)
  })

  it('turns the grid stream around when feeding back', () => {
    const facts = (states: States): { from: string; to: string } => streamFacts('grid', file, energyNow(file, states, now), all(states), () => null)
    expect(facts(base)).toMatchObject({ from: 'Meterkast', to: 'Stroomnet' })
    expect(facts({ ...base, [s('net_power')]: state(200) })).toMatchObject({ from: 'Stroomnet', to: 'Meterkast' })
  })
})

describe('routes', () => {
  it('start at the meter cupboard and end at the device, without jumps', () => {
    const oven = routes(house, file).find((r) => r.id === 'oven')
    const path = smoothPath(oven?.points ?? [])
    expect(path[0]?.slice(0, 2)).not.toEqual(path[path.length - 1]?.slice(0, 2))
    expect(path[path.length - 1]?.[0]).toBeCloseTo(device('oven').at[0])
    for (let i = 1; i < path.length; i++) expect(Math.hypot(...[0, 1, 2].map((k) => (path[i]?.[k] ?? 0) - (path[i - 1]?.[k] ?? 0)))).toBeLessThan(0.2)
  })

  it('keep a lamp and an oven both readable', () => {
    expect(strength(8)).toBeGreaterThan(0.1)
    expect(strength(2200)).toBeLessThanOrEqual(1)
    expect(strength(2200)).toBeGreaterThan(strength(8) * 2)
  })
})

describe('history', () => {
  const row = (start: number, change: number): HouseHistory['series'][string][number] => ({ start, change, mean: null, min: null, max: null })
  const start = Date.parse('2026-06-08T22:00:00Z') / 1000

  it('adds up a day and leaves missing hours missing', () => {
    const history: HouseHistory = {
      status: 'ready', newer: 'none', fetched_at: null, readings: {}, start: '2026-06-08T22:00:00Z', end: '2026-06-09T22:00:00Z',
      series: { [s('net_totaal')]: [row(start, 1), row(start + 3600, 0.5)], [s('terug_totaal')]: [row(start, 0), row(start + 3600, 0.2)], [s('zon_totaal')]: [row(start, 0), row(start + 3600, 0.9)] },
    }
    const day = energyHistory(file, history, 'day')
    expect(day.bars).toHaveLength(24)
    expect(day.bars[1]).toMatchObject({ fromGrid: 0.5, toGrid: 0.2 })
    expect(day.bars[1]?.fromSun).toBeCloseTo(0.7)
    expect(day.bars[2]).toMatchObject({ fromGrid: null, fromSun: null })
    expect(day.use).toBeCloseTo(2.2)
    expect(day.gas).toBeNull()
    expect(day.temperature).toBeNull()
  })

  it('leaves the use unknown when the solar meter says nothing', () => {
    const history: HouseHistory = {
      status: 'ready', newer: 'none', fetched_at: null, readings: {}, start: '2026-06-08T22:00:00Z', end: '2026-06-09T22:00:00Z',
      series: { [s('net_totaal')]: [row(start, 1)], [s('terug_totaal')]: [row(start, 0)] },
    }
    const day = energyHistory(file, history, 'day')
    expect(day.fromGrid).toBe(1)
    expect(day.use).toBeNull()
  })

  it('adds the running hour from the live meters, and never a guess after a reset', () => {
    const day: HouseHistory = { status: 'ready', newer: 'none', fetched_at: null, start: '2026-06-08T22:00:00Z', end: '2026-06-09T22:00:00Z', readings: { a: 100, b: 100, gone: 5 }, series: { a: [row(start, 1)] } }
    const live = withThisHour(day, (id) => ({ a: 100.4, b: 2 })[id] ?? null, (start + 3600 + 1800) * 1000)
    expect(counted(live, 'a')).toBeCloseTo(1.4)
    expect(live.series.a?.[1]?.start).toBe(start + 3600)
    expect(counted(live, 'b')).toBeNull()
    expect(counted(live, 'gone')).toBeNull()
    // A finished day stays as it was.
    expect(withThisHour(day, () => 200, now + 86_400_000)).toBe(day)
  })

  it('has every day of the week in which the clock changes', () => {
    const week = energyHistory(file, { status: 'ready', newer: 'none', fetched_at: null, readings: {}, start: '2026-10-18T22:00:00Z', end: '2026-10-25T23:00:00Z', series: {} }, 'week')
    expect(week.bars.map((b) => b.tick)).toEqual(['ma', 'di', 'wo', 'do', 'vr', 'za', 'zo'])
    expect(week.bars[6]?.start).toBe(Date.parse('2026-10-24T22:00:00Z') / 1000)
  })

  it('steps through periods and stops at today', () => {
    expect(stepDate('2026-03-31', 'month', -1)).toBe('2026-02-01')
    expect(periodName('2026-12-16', 'week', '2026-12-22')).toBe('14 dec t/m 20 dec')
    expect(reachesToday('2026-12-21', 'day', '2026-12-22')).toBe(false)
    expect(reachesToday('2026-12-21', 'week', '2026-12-22')).toBe(true)
  })
})

describe('weather', () => {
  const states = { 'weather.voorbeeld': state('rainy', { temperature: 11, wind_speed: 24, wind_bearing: 225 }) }
  const data: HouseStates = {
    connected: true, live: true, error: null, seen_at: null, commands: [], states,
    forecast: { fetched_at: new Date(now - 60_000).toISOString(), failed: false, days: [], hours: [{ time: '2026-06-10T12:00:00Z', temperature: 11, precipitation: 0.4 }, { time: '2026-06-10T15:00:00Z', temperature: 14 }, { time: '2026-06-11T03:00:00Z', temperature: 2 }] },
  }

  it('names only what the source gives, for the rest of today', () => {
    expect(weatherNow(file, data, now)).toMatchObject({ condition: 'Regen', wind: 'zuidwest 4', rain: '0,4 mm', high: 14, low: 11, staleSince: null })
    expect(weatherNow(file, { ...data, forecast: null }, now)).toMatchObject({ rain: null, hours: [] })
    expect(weatherNow(file, { ...data, states: {} }, now)).toBeNull()
    expect(windText(undefined, 10)).toBeNull()
  })

  it('tells how old the forecast is once updating fails', () => {
    const fetched = '2026-06-10T11:30:00Z'
    expect(weatherNow(file, { ...data, forecast: { fetched_at: fetched, failed: true, days: [], hours: [] } }, now)?.staleSince).toBe(fetched)
  })
})

describe('placing panels', () => {
  const free = { width: 1280, height: 800, top: 80, bottom: 90 }
  const left = { l: 16, t: 80, w: 272, h: 400 }

  it('never puts two panels over each other or over the object while there is room', () => {
    const { box } = beside({ x: 320, y: 300 }, { w: 296, h: 320 }, [left], free, 1)
    expect(overlap(box, left)).toBe(0)
    expect(overlap(box, { l: 300, t: 280, w: 40, h: 40 })).toBe(0)
    expect(overlap(settle({ l: 0, t: 0, w: 320, h: 600 }, [left], free), left)).toBe(0)
  })
})

describe('placing devices', () => {
  it('lets the lamps of the house file burn with the plug that feeds them, and no lamps with another plug', () => {
    const plug: ReturnType<typeof exampleList>['devices'][number] = { id: 'stekker', name: 'Stekker', kind: 'plug', area: 'Woonkamer', entities: { state: 'switch.voorbeeld_stekker' } }
    const glow = (spots: (typeof house)['levels'][number]['spots']) => {
      const [ground, ...rest] = house.levels
      if (ground === undefined) throw new Error('no level')
      const placed = placeDevices({ ...exampleList(), devices: [plug] }, { ...house, levels: [{ ...ground, spots }, ...rest] }).devices[0]
      return placed === undefined ? null : deviceNow(placed, { 'switch.voorbeeld_stekker': state('on') }, now).glow
    }
    expect(glow([{ entity: 'switch.voorbeeld_stekker', at: [[1, 1, 2]] }])).not.toBeNull()
    expect(glow([])).toBeNull()
  })

  const lamp = (id: string, area: string | null, kind: 'lamp' | 'smoke-alarm' | 'wall-switch' = 'lamp'): ReturnType<typeof exampleList>['devices'][number] => ({ id, name: id, kind, area, entities: { state: `light.${id}` } })

  it('takes the spot from the house file, else finds one in the room with the same name', () => {
    const fridge = device('koelkast')
    expect(fridge).toMatchObject({ level: 'begane-grond', room: 'keuken', at: [4.1, -0.55, 0], placed: true })
    const placed = placeDevices({ ...exampleList(), devices: [lamp('a', ' woonkamer '), lamp('b', 'Woonkamer'), lamp('c', 'WOONKAMER', 'smoke-alarm')] }, house).devices
    const room = house.levels[0]?.rooms.find((r) => r.id === 'woonkamer')
    for (const d of placed) expect(contains(room?.outline ?? [], [d.at[0], d.at[1]])).toBe(true)
    expect(Math.hypot((placed[0]?.at[0] ?? 0) - (placed[1]?.at[0] ?? 0), (placed[0]?.at[1] ?? 0) - (placed[1]?.at[1] ?? 0))).toBeGreaterThan(1)
    expect(placed[2]?.at[2]).toBe(house.levels[0]?.ceiling)
  })

  it('keeps a device in an unknown area apart, and still counts its power', () => {
    const list = exampleList()
    const cellar = placeDevices({ ...list, devices: list.devices.map((d) => (d.id === 'server' ? { ...d, area: 'Kelder' } : d)) }, { ...house, places: [] })
    expect(cellar.devices.find((d) => d.id === 'server')).toMatchObject({ placed: false, level: '' })
    expect(routes(house, cellar).some((r) => r.id === 'server')).toBe(false)
    expect(energyNow(cellar, { [s('net_power')]: state(400), [s('zon_power')]: state(0), [s('server_power')]: state(300) }, now).unmeasured).toBe(100)
  })

  it('does not count a device twice when its group is measured too', () => {
    const inside = { ...file, devices: file.devices.map((d) => (d.id === 'oven' ? { ...d, within: 'koelkast' } : d)) }
    expect(energyNow(inside, { [s('net_power')]: state(1000), [s('zon_power')]: state(0), [s('koelkast_power')]: state(600), [s('oven_power')]: state(500) }, now).unmeasured).toBe(400)
  })
})

describe('a tapped device and its panel', () => {
  const size = { width: 400, height: 800 }
  const edges = { top: 60, right: 8, bottom: 400, left: 8 }

  it('leaves the picture alone while the device is in the free part', () => {
    expect(slideFree({ x: 3, y: 5 }, { x: 200, y: 200, visible: true }, size, edges)).toEqual({ x: 3, y: 5 })
    expect(slideFree({ x: 3, y: 5 }, { x: 200, y: 700, visible: false }, size, edges)).toEqual({ x: 3, y: 5 })
  })

  it('slides just far enough when the panel would cover the device', () => {
    const { x, y } = slideFree({ x: 0, y: 5 }, { x: 200, y: 600, visible: true }, size, edges)
    expect(x).toBe(0)
    expect(600 - (y - 5)).toBe(374)
  })
})
