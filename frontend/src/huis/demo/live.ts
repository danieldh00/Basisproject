import type { HistoryQuestion, HouseHistory, HouseStates } from '@/api/house'

import type { HouseDevices } from '../model/devices'
import { isoDate, stepDate } from '../model/history'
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

/** The same number for the same input, so a day looks the same every time it is opened. */
function chance(text: string): number {
  let h = 2166136261
  for (const c of text) h = Math.imul(h ^ (c.codePointAt(0) ?? 0), 16777619)
  return ((h ^ (h >>> 15)) >>> 0) / 4294967296
}
const wave = (now: number, seconds: number): number => Math.sin((now / 1000 / seconds) * Math.PI * 2)
/** Sun strength 0-1 at an hour of the day. */
const sunAt = (hour: number): number => Math.max(0, Math.sin(((hour - 7) / 12) * Math.PI))

export function demoSource(file: HouseDevices, clock: () => number = Date.now): HouseSource {
  const started = clock()
  const { imported, exported, solarEnergy, gas, importCost, exportCost, gasCost } = file.energy ?? {}
  const meters = [imported, exported, solarEnergy, gas, importCost, exportCost, gasCost].filter((id) => id !== undefined)
  /** A meter that counts on slowly within the hour. */
  const reading = (id: string, at: number): number => 1000 + (chance(id) * 0.3 * (at % 3_600_000)) / 3_600_000

  function states(): HouseStates {
    const now = clock()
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
        const power = Math.max(0, (usual[d.kind] ?? 12) * (1 + 0.04 * wave(now, 9 + d.id.length)))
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
      if (e.state?.startsWith('climate.')) put(e.state, 'heat', null, { current_temperature: 20.6, temperature: 20.5, hvac_action: 'idle' })
      else if (e.state?.startsWith('light.')) {
        const on = d.id !== 'buitenlamp'
        put(e.state, on ? 'on' : 'off', null, on ? { brightness: d.kind === 'lamp' ? 150 : 215, color_temp_kelvin: d.kind === 'lamp' ? 2300 : 3000 } : {})
      } else if (d.kind === 'motion') put(e.state, wave(now, 40) > 0 ? 'on' : 'off')
      else if (e.state !== undefined) put(e.state, 'on')
    }
    const roles = file.energy
    put(roles?.solarPower, solar, 'W')
    put(roles?.power, measured + 230 - solar, 'W')
    for (const id of meters) put(id, reading(id, now), 'kWh')
    file.persons.forEach((p, i) => {
      put(p.entity, i === 0 ? 'home' : 'not_home')
    })
    put(file.weather?.entity, weather?.state ?? 'cloudy', null, { temperature: weather?.temperature, humidity: 71, wind_speed: weather?.wind, wind_bearing: 225 })
    put(file.weather?.outdoor, weather?.temperature ?? 10, '°C')
    put(file.weather?.sun, 'above_horizon', null, { elevation: 31, azimuth: 190 })
    const hour = Math.floor(now / 3_600_000) * 3_600_000
    return {
      connected: true,
      live: true,
      error: null,
      seen_at: stamp,
      states: result,
      forecast: {
        fetched_at: stamp,
        failed: false,
        hours: Array.from({ length: 24 }, (_, i) => {
          const at = hour + i * 3_600_000
          const wet = weather !== undefined && weather.rain > 0 && chance(String(at)) > 0.35
          return { time: new Date(at).toISOString(), condition: wet || i === 0 ? weather?.state : 'partlycloudy', temperature: (weather?.temperature ?? 10) + 2 * wave(at, 86_400), precipitation: i === 0 || wet ? weather?.rain : 0 }
        }),
      },
    }
  }

  function history(question: HistoryQuestion): HouseHistory {
    const now = clock()
    const answer: HouseHistory = { status: 'ready', fetched_at: new Date(now).toISOString(), start: '', end: '', readings: {}, series: {} }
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
    const share = (i: number): number => (period === 'day' ? sunAt(i) : 0.32)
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

  return { states: () => Promise.resolve(states()), history: (question) => Promise.resolve(history(question)) }
}
