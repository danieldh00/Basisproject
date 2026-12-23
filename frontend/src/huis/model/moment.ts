import type { ForecastHour, HouseDayLog, HouseHistory, HouseStates } from '@/api/house'

import type { WeatherSample } from './atmosphere'
import type { HouseDevices } from './devices'
import { stepDate } from './history'
import type { SkyBody } from './sky'

/** Another moment than now, told in the same shape as the live states, so every rule about values stays the same. */
export type Label = 'live' | 'measured' | 'forecast'
export const labelNames: Record<Label, string> = { live: 'Live', measured: 'Gemeten', forecast: 'Verwachting' }

type States = HouseStates['states']
type Entity = States[string]
const HOUR = 3_600_000
/** With less of the running hour than this, an average says nothing. */
const LEAST_MS = 5 * 60_000
const zone = 'Europe/Amsterdam'
const clock = new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })

/** Milliseconds since 1970 of a Dutch date and a number of minutes on its clock. */
export function momentOf(date: string, minutes: number): number {
  const utc = Date.parse(`${date}T00:00:00Z`) + minutes * 60_000
  // The clock is one or two hours ahead of UTC; the first guess that reads the same is right.
  const found = [2, 1].map((h) => utc - h * HOUR).find((at) => minutesOf(at) === Math.floor(minutes))
  return found ?? utc - HOUR
}
/** Minutes since midnight on the Dutch clock. */
export function minutesOf(at: number): number {
  const [h = 0, m = 0] = clock.format(at).split(':').map(Number)
  return h * 60 + m
}
/** Start and end of a Dutch day, which has 23 or 25 hours twice a year. */
export const boundsOf = (date: string): [number, number] => [momentOf(date, 0), momentOf(stepDate(date, 'day', 1), 0)]

export const logSamples = (log: HouseDayLog | null): WeatherSample[] => (log?.weather ?? []).map((w) => ({ ...w, at: w.at * 1000 }))
export const forecastSamples = (hours: ForecastHour[]): WeatherSample[] => hours.map((h) => ({
  at: Date.parse(h.time), condition: h.condition, temperature: h.temperature, wind: h.wind_speed, bearing: h.wind_bearing, clouds: h.cloud_coverage, rain: h.precipitation,
}))

/** The average power in the clock hour of `at`, from what a meter counted. */
export function averageAt(id: string | undefined, at: number, history: HouseHistory | null, now: number): number | null {
  const hour = Math.floor(at / HOUR) * HOUR
  const span = Math.min(HOUR, now - hour)
  const change = id === undefined || span < LEAST_MS ? null : (history?.series[id]?.find((r) => r.start * 1000 === hour)?.change ?? null)
  return change === null ? null : (change * 1000 * HOUR) / span
}

/**
 * What the house did at a past moment: the lamps as they were recorded, and power as the average of that hour, because
 * only the meters are kept that long. What is not known is left out, never zero or off.
 */
export function statesAt(file: HouseDevices, at: number, history: HouseHistory | null, log: HouseDayLog | null, now: number, sun: SkyBody): States {
  const states: States = {}
  const stamp = new Date(at).toISOString()
  const put = (id: string | undefined, state: string, unit: string | null, attributes: Entity['attributes'] = {}, changed = stamp): void => {
    if (id !== undefined) states[id] = { name: id, state, unit, changed_at: changed, reported_at: stamp, attributes }
  }
  const last = <R extends [number, ...unknown[]]>(rows: R[]): R | undefined => rows.reduce<R | undefined>((best, r) => (r[0] * 1000 <= at ? r : best), undefined)
  for (const [id, rows] of Object.entries(log?.persons ?? {})) {
    const row = last(rows)
    if (row !== undefined) put(id, row[1] ? 'home' : 'not_home', null, {}, new Date(row[0] * 1000).toISOString())
  }
  for (const [id, rows] of Object.entries(log?.lamps ?? {})) {
    const row = last(rows)
    if (row === undefined) continue
    const [start, on, brightness, kelvin, colour] = row
    put(id, on ? 'on' : 'off', null, {
      ...(brightness === null ? {} : { brightness }), ...(kelvin === null ? {} : { color_temp_kelvin: kelvin }), ...(colour === null ? {} : { rgb_color: colour }),
    }, new Date(start * 1000).toISOString())
  }
  // At night the inverter is off and counts nothing, which is no missing value.
  put(file.weather?.sun ?? 'sun.sun', sun.elevation > 0 ? 'above_horizon' : 'below_horizon', null, { elevation: sun.elevation, azimuth: sun.azimuth })
  const average = (id: string | undefined): number | null => averageAt(id, at, history, now)
  const watts = (id: string | undefined, value: number | null): void => {
    if (value !== null) put(id, String(value), 'W')
  }
  const roles = file.energy
  for (const d of file.devices) watts(d.entities.power, average(d.entities.energy))
  watts(roles?.solarPower, average(roles?.solarEnergy))
  const taken = average(roles?.imported)
  if (taken !== null) watts(roles?.power, taken - (average(roles?.exported) ?? 0))
  return states
}
