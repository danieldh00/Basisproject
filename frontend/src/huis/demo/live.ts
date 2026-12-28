import type { HistoryQuestion, HouseCommand, HouseDayLog, HouseHistory, HouseStates } from '@/api/house'

import type { HouseDevices } from '../model/devices'
import type { Wish } from '../model/control'
import { isoDate, stepDate } from '../model/history'
import type { Layout } from '../model/layout'
import { boundsOf } from '../model/moment'
import { MIDDLE, sunAt } from '../model/sky'
import type { HouseSource } from '../source'

/**
 * Invented values for the example house, in the shape the server sends them. They change by themselves: the oven comes
 * on now and then, clouds pass the panels, and the weather goes through all its types.
 */
type State = HouseStates['states'][string]
const weathers = [
  { state: 'partlycloudy', temperature: 14.2, rain: 0, wind: 18 },
  { state: 'sunny', temperature: 21.4, rain: 0, wind: 9 },
  { state: 'rainy', temperature: 9.8, rain: 1.6, wind: 34 },
  { state: 'snowy', temperature: -1.2, rain: 0.8, wind: 14 },
  { state: 'fog', temperature: 5.1, rain: 0, wind: 4 },
  { state: 'lightning-rainy', temperature: 18.3, rain: 4.2, wind: 48 },
]
const WEATHER_MS = 30_000
const units: Record<string, string> = { power: 'W', energy: 'kWh', temperature: '°C', illuminance: 'lx', battery: '%', progress: '%', value: 'm³' }

/** The device in the example that never answers, to see what a failure looks like. */
const BROKEN = 'stekker'
const ANSWER_MS = 900

/** The same number for the same input, so a day looks the same every time it is opened. */
function chance(text: string): number {
  let h = 2166136261
  for (const c of text) h = Math.imul(h ^ (c.codePointAt(0) ?? 0), 16777619)
  return ((h ^ (h >>> 15)) >>> 0) / 4294967296
}
const wave = (now: number, seconds: number): number => Math.sin((now / 1000 / seconds) * Math.PI * 2)
/** Sun strength 0-1 at an hour of the day. */
const sunny = (hour: number): number => Math.max(0, Math.sin(((hour - 7) / 12) * Math.PI))

/** The invented weather of an hour: it changes once or twice a day. */
const weatherOf = (date: string, hour: number): (typeof weathers)[number] => weathers[Math.floor(chance(`${date}${String(Math.floor(hour / 9))}`) * weathers.length)] ?? { state: 'cloudy', temperature: 10, rain: 0, wind: 10 }

const seen = (kind: string, at: number): string => (kind === 'sunny' && sunAt(at, MIDDLE).elevation < 0 ? 'clear-night' : kind)

export function demoSource(file: HouseDevices, clock: () => number = Date.now): HouseSource {
  const started = clock()
  const { imported, exported, solarEnergy, gas, importCost, exportCost, gasCost } = file.energy ?? {}
  const meters = [imported, exported, solarEnergy, gas, importCost, exportCost, gasCost].filter((id) => id !== undefined)
  /** A meter that counts on slowly within the hour. */
  const reading = (id: string, at: number): number => 1000 + (chance(id) * 0.3 * (at % 3_600_000)) / 3_600_000

  /** What was switched on this page, on top of the invented values. */
  const changed = new Map<string, Partial<Record<Wish['action'], Wish['value']>>>()
  const commands: { row: HouseCommand; wish: Wish; at: number }[] = []
  let layout: Layout = {}

  function answer(now: number): void {
    for (const c of commands) {
      if (c.row.status !== 'sent' || now - c.at < ANSWER_MS) continue
      c.row = c.wish.device === BROKEN ? { ...c.row, status: 'failed', error: 'not_confirmed' } : { ...c.row, status: 'done' }
      if (c.row.status !== 'done' || c.wish.action === 'run') continue
      const { action, value } = c.wish
      const before = changed.get(c.wish.device) ?? {}
      // A lamp shows a colour or a white, and changing either turns it on.
      const rest = action === 'colour' ? { warmth: undefined } : action === 'warmth' ? { colour: undefined } : {}
      const power = ['brightness', 'colour', 'warmth'].includes(action) ? { power: true } : {}
      changed.set(c.wish.device, { ...before, ...rest, ...power, [action]: value })
    }
  }
  const switched = (id: string, usual: boolean): boolean => {
    const own = changed.get(id)?.power
    return typeof own === 'boolean' ? own : usual
  }
  const amount = (value: Wish['value'] | undefined, usual: number): number => (typeof value === 'number' ? value : usual)

  function states(): HouseStates {
    const now = clock()
    answer(now)
    const stamp = new Date(now).toISOString()
    const result: Record<string, State> = {}
    const put = (id: string | undefined, state: number | string, unit: string | null = null, attributes: State['attributes'] = {}): void => {
      if (id === undefined) return
      result[id] = { name: id, state: typeof state === 'number' ? String(Math.round(state * 100) / 100) : state, unit, changed_at: stamp, reported_at: stamp, attributes }
    }
    const weather = weathers[Math.floor((now - started) / WEATHER_MS) % weathers.length] ?? weathers[0]
    const solar = 1500 + 900 * wave(now, 47)
    let measured = 0
    for (const d of file.devices) {
      const e = d.entities
      if (d.id === 'logeerlamp') continue
      const usual: Record<string, number> = { fridge: 62, freezer: 48, oven: wave(now, 60) > -0.2 ? 2150 : 0, washer: 410, server: 34, boiler: 0, dishwasher: 0 }
      if (e.power !== undefined && !['inverter', 'grid-meter'].includes(d.kind)) {
        const power = d.kind === 'fryer' ? (switched(d.id, false) ? 1980 : 0) : Math.max(0, (usual[d.kind] ?? 12) * (1 + 0.04 * wave(now, 9 + d.id.length)))
        measured += power
        put(e.power, power, 'W')
      }
      if (e.energy !== undefined) put(e.energy, reading(e.energy, now), 'kWh')
      put(e.temperature, 19 + chance(d.id) * 3, units.temperature)
      put(e.illuminance, 140 + 40 * wave(now, 21), units.illuminance)
      put(e.battery, d.id === 'afstandsbediening' ? 9 : 82, units.battery)
      put(e.alarm, 'off')
      put(e.fault, 'off')
      put(e.batteryLow, 'off')
      put(e.online, 'on')
      put(e.progress, 64, units.progress)
      put(e.finish, new Date(now + 37 * 60_000).toISOString())
      put(e.value, 1200 + chance(d.id) * 400, units.value)
      if (e.state?.startsWith('climate.')) {
        const own = changed.get(d.id)
        const mode = typeof own?.mode === 'string' ? own.mode : 'heat'
        const goal = amount(own?.temperature, 20.5)
        put(e.state, mode, null, { current_temperature: 20.6, temperature: goal, hvac_action: mode === 'heat' && goal > 20.6 ? 'heating' : 'idle', hvac_modes: ['off', 'heat'], min_temp: 5, max_temp: 30, target_temp_step: 0.5 })
      }
      else if (e.state?.startsWith('light.')) {
        const on = switched(d.id, d.id !== 'buitenlamp')
        const own = changed.get(d.id)
        const colour = Array.isArray(own?.colour) ? own.colour : undefined
        const modes = d.id === 'leeslamp' ? ['color_temp', 'hs'] : d.id === 'buitenlamp' ? ['onoff'] : d.kind === 'lamp' ? ['color_temp'] : ['brightness']
        const range = modes.includes('color_temp') ? { min_color_temp_kelvin: 2200, max_color_temp_kelvin: 6500 } : {}
        const bright = modes.includes('onoff') ? {} : { brightness: Math.round(amount(own?.brightness, d.kind === 'lamp' ? 59 : 84) * 2.55) }
        const light = colour !== undefined ? { rgb_color: colour } : modes.includes('color_temp') ? { color_temp_kelvin: amount(own?.warmth, 2300) } : {}
        put(e.state, on ? 'on' : 'off', null, { supported_color_modes: modes, ...range, ...(on ? { ...bright, ...light } : {}) })
      } else if (d.kind === 'motion') put(e.state, wave(now, 40) > 0 ? 'on' : 'off')
      else if (e.state !== undefined) put(e.state, switched(d.id, !['fryer', 'script'].includes(d.kind) && d.id !== BROKEN) ? 'on' : 'off')
    }
    const roles = file.energy
    put(roles?.solarPower, solar, 'W')
    put(roles?.power, measured + 230 - solar, 'W')
    for (const id of meters) put(id, reading(id, now), 'kWh')
    file.persons.forEach((p, i) => {
      put(p.entity, i === 0 ? 'home' : 'not_home')
    })
    put(file.weather?.entity, seen(weather?.state ?? 'cloudy', now), null, { temperature: weather?.temperature, humidity: 71, wind_speed: weather?.wind, wind_bearing: 225 })
    put(file.weather?.outdoor, weather?.temperature ?? 10, '°C')
    const sun = sunAt(now, MIDDLE)
    put(file.weather?.sun, sun.elevation > 0 ? 'above_horizon' : 'below_horizon', null, { elevation: sun.elevation, azimuth: sun.azimuth })
    const hour = Math.floor(now / 3_600_000) * 3_600_000
    return {
      connected: true,
      live: true,
      error: null,
      seen_at: stamp,
      states: result,
      commands: commands.filter((c) => now - c.at < 60_000).map((c) => c.row),
      forecast: {
        fetched_at: stamp,
        failed: false,
        hours: Array.from({ length: 36 }, (_, i) => {
          const at = hour + i * 3_600_000
          const wet = weather !== undefined && weather.rain > 0 && chance(String(at)) > 0.35
          return { time: new Date(at).toISOString(), condition: seen(wet || i === 0 ? (weather?.state ?? 'cloudy') : 'partlycloudy', at), temperature: (weather?.temperature ?? 10) + 2 * wave(at, 86_400), precipitation: i === 0 || wet ? weather?.rain : 0 }
        }),
        // Beyond those hours only one line per day, as a real source does.
        days: Array.from({ length: 6 }, (_, i) => {
          const date = stepDate(isoDate(new Date(now)), 'day', i)
          const kind = weatherOf(date, 12)
          return { time: new Date(boundsOf(date)[0]).toISOString(), condition: kind.state, temperature: kind.temperature + 2, templow: kind.temperature - 4, precipitation: kind.rain * 5, wind_speed: kind.wind, wind_bearing: 225 }
        }),
      },
    }
  }

  /** One day of weather and lamps; anything older than ten days was never kept. */
  function day(date: string): HouseDayLog {
    const now = clock()
    const [start, end] = boundsOf(date)
    const log: HouseDayLog = { status: 'ready', newer: 'none', fetched_at: new Date(now).toISOString(), weather: [], lamps: {}, persons: {} }
    if (date < stepDate(isoDate(new Date(now)), 'day', -10)) return log
    for (let t = start, h = 0; t < Math.min(end, now); t += 3_600_000, h++) {
      const kind = weatherOf(date, h)
      log.weather.push({ at: t / 1000, condition: seen(kind.state, t), temperature: Math.round((kind.temperature + 3 * Math.sin(((h - 9) / 24) * Math.PI * 2)) * 10) / 10, humidity: 74, wind: kind.wind, bearing: 225 })
    }
    // Both are away during the day; the second one leaves later.
    file.persons.forEach((p, i) => {
      log.persons[p.entity] = ([[start / 1000, true], [start / 1000 + (8 + i) * 3600, false], [start / 1000 + (17 + i) * 3600, true]] as [number, boolean][]).filter(([time]) => time * 1000 <= now)
    })
    for (const d of file.devices) {
      const id = d.entities.state
      if (id === undefined || !(id.startsWith('light.') || d.kind === 'wall-switch') || d.id === 'logeerlamp') continue
      const at = (hours: number): number => start / 1000 + Math.round((hours + chance(d.id + date)) * 3600)
      const on = (time: number): HouseDayLog['lamps'][string][number] => [time, true, d.kind === 'lamp' ? 150 : 215, null, null]
      log.lamps[id] = [[start / 1000, false, null, null, null] as HouseDayLog['lamps'][string][number], on(at(6)), [at(8), false, null, null, null] as HouseDayLog['lamps'][string][number], on(at(16)), [at(22), false, null, null, null] as HouseDayLog['lamps'][string][number]].filter(([time]) => time * 1000 <= now)
    }
    return log
  }

  function history(question: HistoryQuestion): HouseHistory {
    const now = clock()
    const answer: HouseHistory = { status: 'ready', newer: 'none', fetched_at: new Date(now).toISOString(), start: '', end: '', readings: {}, series: {} }
    const row = (start: number, change: number | null, mean: number | null = null, spread = 0): HouseHistory['series'][string][number] => ({ start, change, mean, min: mean === null ? null : mean - spread, max: mean === null ? null : mean + spread })
    if ('device' in question) {
      const device = file.devices.find((d) => d.id === question.device)
      const end = Math.floor(now / 300_000) * 300
      answer.start = new Date((end - 86_400) * 1000).toISOString()
      answer.end = new Date(end * 1000).toISOString()
      const id = device?.entities.power ?? device?.entities.temperature
      if (id === undefined) return answer
      const watts = device?.entities.power !== undefined
      answer.series[id] = Array.from({ length: 288 }, (_, i) => {
        const start = end - 86_400 + i * 300
        const busy = chance(`${question.device}${String(Math.floor(i / 7))}`)
        const mean = watts ? (busy > 0.6 ? 60 + busy * 120 : 4) : 19 + 1.6 * wave(start * 1000, 86_400)
        // An hour without measurement, so a gap can be seen.
        return row(start, null, i > 100 && i < 113 ? null : mean, 0.4)
      })
      return answer
    }
    const { period, date } = question
    const first = period === 'day' ? date : period === 'week' ? stepDate(date, 'day', -((new Date(`${date}T12:00:00Z`).getUTCDay() + 6) % 7)) : period === 'month' ? `${date.slice(0, 7)}-01` : `${date.slice(0, 4)}-01-01`
    const midnight = (d: string): number => {
      const utc = Date.parse(`${d}T00:00:00Z`) / 1000
      return isoDate(new Date((utc - 7200) * 1000)) === d ? utc - 7200 : utc - 3600
    }
    const until = stepDate(first, period, 1)
    answer.start = new Date(midnight(first) * 1000).toISOString()
    answer.end = new Date(midnight(until) * 1000).toISOString()
    const starts: number[] = []
    if (period === 'day') for (let t = midnight(first); t < midnight(until); t += 3600) starts.push(t)
    else for (let d = first; d < until; d = stepDate(d, period === 'year' ? 'month' : 'day', 1)) starts.push(midnight(d))
    const size = period === 'day' ? 1 : period === 'year' ? 30 * 24 : 24
    const roles = file.energy
    const add = (id: string | undefined, amount: (start: number, i: number) => number): void => {
      if (id !== undefined) answer.series[id] = starts.filter((s) => (s + (period === 'day' ? 3600 : 0)) * 1000 <= now).map((s, i) => row(s, amount(s, i)))
    }
    const share = (i: number): number => (period === 'day' ? sunny(i) : 0.32)
    const luck = (s: number, key: string): number => 0.6 + 0.8 * chance(`${key}${String(s)}`)
    const sun = (s: number, i: number): number => 1.5 * share(i) * size * luck(s, 'zon')
    const back = (s: number, i: number): number => Math.max(0, sun(s, i) - 0.45 * size * luck(s, 'huis'))
    add(roles?.solarEnergy, sun)
    add(roles?.exported, back)
    add(roles?.imported, (s, i) => Math.max(0.05 * size, 0.45 * size * luck(s, 'huis') - sun(s, i)))
    add(roles?.importCost, (s, i) => 0.28 * Math.max(0.05 * size, 0.45 * size * luck(s, 'huis') - sun(s, i)))
    add(roles?.exportCost, (s, i) => 0.09 * back(s, i))
    add(roles?.gas, (s) => 0.09 * size * luck(s, 'gas'))
    add(roles?.gasCost, (s) => 0.12 * size * luck(s, 'gas'))
    for (const d of file.devices) if (d.kind !== 'inverter' && d.kind !== 'grid-meter') add(d.entities.energy, (s) => 0.03 * size * luck(s, d.id))
    if (period === 'day') for (const id of Object.keys(answer.series)) answer.readings[id] = 1000
    const outdoor = file.weather?.outdoor
    if (outdoor !== undefined) answer.series[outdoor] = starts.filter((s) => (s + (period === 'day' ? 3600 : 0)) * 1000 <= now).map((s) => row(s, null, 9 + 4 * luck(s, 'weer'), 2))
    return answer
  }

  return {
    states: () => Promise.resolve(states()),
    day: (date) => Promise.resolve(day(date)),
    history: (question) => Promise.resolve(history(question)),
    command: (wish) => {
      const row: HouseCommand = { id: String(commands.length + 1), device: wish.device, action: wish.action, status: 'sent', error: null }
      commands.push({ row, wish, at: clock() })
      return Promise.resolve(row)
    },
    // Work of an hour, somewhere halfway.
    light: () => {
      const spent = 1500 + ((clock() - started) / 1000) % 1800
      return Promise.resolve([{ room: 'woonkamer', state: 'running', progress: spent / 3600, seconds_left: Math.round(3600 - spent), stalled: false, started_at: new Date(clock() - spent * 1000).toISOString(), finished_at: null }])
    },
    // Kept until the page is loaded again.
    place: (item, placing) => {
      layout = { ...layout, [item]: placing }
      return Promise.resolve(layout)
    },
  }
}
