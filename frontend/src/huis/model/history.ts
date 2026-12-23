import type { HistoryPeriod, HouseHistory } from '@/api/house'

import type { HouseDevices } from './devices'

/** History turned into the bars and totals of the energy panel. Missing hours stay missing; nothing is filled in. */
const ZONE = 'Europe/Amsterdam'
const day = new Intl.DateTimeFormat('en-CA', { timeZone: ZONE, year: 'numeric', month: '2-digit', day: '2-digit' })
/** Date in the Netherlands as 2026-12-22. */
export const isoDate = (at: Date): string => day.format(at)

export function stepDate(date: string, period: HistoryPeriod, by: number): string {
  const [y, m, d] = date.split('-').map(Number) as [number, number, number]
  const at = new Date(Date.UTC(y, m - 1, d))
  if (period === 'day') at.setUTCDate(d + by)
  else if (period === 'week') at.setUTCDate(d + 7 * by)
  else {
    // To the first of the month: the 31st does not exist everywhere.
    at.setUTCDate(1)
    at.setUTCMonth(at.getUTCMonth() + by * (period === 'year' ? 12 : 1))
  }
  return at.toISOString().slice(0, 10)
}

const long = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, weekday: 'long', day: 'numeric', month: 'long' })
const short = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, day: 'numeric', month: 'short' })
const month = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, month: 'long', year: 'numeric' })
const weekday = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, weekday: 'short' })
const monthShort = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, month: 'short' })
const dayNumber = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, day: 'numeric' })
const hour = new Intl.DateTimeFormat('nl-NL', { timeZone: ZONE, hour: '2-digit', minute: '2-digit' })

/** The name of the chosen period, such as "Vandaag" or "14 t/m 20 dec". */
export function periodName(date: string, period: HistoryPeriod, today: string): string {
  const noon = new Date(`${date}T12:00:00Z`)
  if (period === 'day') return date === today ? 'Vandaag' : date === stepDate(today, 'day', -1) ? 'Gisteren' : long.format(noon)
  if (period === 'month') return month.format(noon)
  if (period === 'year') return date.slice(0, 4)
  const monday = stepDate(date, 'day', -((noon.getUTCDay() + 6) % 7))
  return `${short.format(new Date(`${monday}T12:00:00Z`))} t/m ${short.format(new Date(`${stepDate(monday, 'day', 6)}T12:00:00Z`))}`
}

/** Whether the period still runs, so there is no next one. */
export function reachesToday(date: string, period: HistoryPeriod, today: string): boolean {
  const next = stepDate(date, period, 1)
  if (period === 'day') return next > today
  if (period === 'week') return stepDate(next, 'day', -((new Date(`${next}T12:00:00Z`).getUTCDay() + 6) % 7)) > today
  return next > today
}

export interface Bar {
  /** Seconds since 1970. */
  start: number
  /** Below the bar; empty where there is no room for it. */
  tick: string
  /** In the readout. */
  title: string
  /** kWh, or null when Home Assistant has nothing for this step. */
  fromSun: number | null
  fromGrid: number | null
  toGrid: number | null
}
export interface EnergyHistory {
  bars: Bar[]
  use: number | null
  fromSun: number | null
  solar: number | null
  fromGrid: number | null
  toGrid: number | null
  gas: number | null
  water: number | null
  /** Electricity after what was fed back, and gas; null when one of them is missing. */
  powerCost: number | null
  gasCost: number | null
  temperature: { low: number; high: number; mean: number } | null
  /** Use per measured device, largest first. */
  devices: { id: string; name: string; use: number }[]
}

/**
 * Home Assistant adds up per whole hour. This adds the running hour: what the meters say now minus their reading at the
 * end of the last whole hour. A meter that started again in between gets no guess.
 */
export function withThisHour(history: HouseHistory, value: (id: string) => number | null, now: number): HouseHistory {
  const start = Math.floor(now / 3_600_000) * 3600
  if (start * 1000 < Date.parse(history.start) || start * 1000 >= Date.parse(history.end)) return history
  const series = { ...history.series }
  for (const [id, before] of Object.entries(history.readings)) {
    const live = value(id)
    // Money can go down, a meter cannot.
    if (live === null || (live < before && before - live > 1)) continue
    const rows = series[id] ?? []
    const change = live - before
    const running = rows.find((r) => r.start === start)
    series[id] = running === undefined
      ? [...rows, { start, change, mean: null, min: null, max: null }]
      : rows.map((r) => (r === running ? { ...r, change: (r.change ?? 0) + change } : r))
  }
  return { ...history, series }
}

/** Everything a meter counted in this history, or null when it has nothing. */
export function counted(history: HouseHistory, id: string | undefined): number | null {
  const known = (id === undefined ? [] : (history.series[id] ?? [])).flatMap((r) => (r.change === null ? [] : [r.change]))
  return known.length === 0 ? null : known.reduce((a, b) => a + b, 0)
}

export function energyHistory(file: HouseDevices, history: HouseHistory, period: HistoryPeriod): EnergyHistory {
  const roles = file.energy
  const rows = (id: string | undefined): HouseHistory['series'][string] => (id === undefined ? [] : (history.series[id] ?? []))
  const total = (id: string | undefined): number | null => counted(history, id)
  const at = (id: string | undefined, start: number): number | null => rows(id).find((r) => r.start === start)?.change ?? null

  const starts = steps(history, period)
  const bars = starts.map((start, i): Bar => {
    const taken = at(roles?.imported, start)
    const given = at(roles?.exported, start) ?? (taken === null ? null : 0)
    const sun = roles?.solarEnergy === undefined ? 0 : at(roles.solarEnergy, start)
    const date = new Date(start * 1000)
    return {
      start,
      tick: tick(date, period, i),
      title: title(date, period),
      fromSun: sun === null || given === null ? null : Math.max(0, sun - given),
      fromGrid: taken === null ? null : Math.max(0, taken),
      toGrid: given === null ? null : Math.max(0, given),
    }
  })
  const fromGrid = total(roles?.imported)
  const toGrid = total(roles?.exported)
  const solar = total(roles?.solarEnergy)
  const fromSun = solar === null || toGrid === null ? null : Math.max(0, solar - toGrid)
  const paid = total(roles?.importCost)
  const outside = rows(file.weather?.outdoor)
  const lows = outside.flatMap((r) => (r.min === null ? [] : [r.min]))
  const highs = outside.flatMap((r) => (r.max === null ? [] : [r.max]))
  const means = outside.flatMap((r) => (r.mean === null ? [] : [r.mean]))
  return {
    bars,
    // With solar panels but no reading of them the power from the grid is only a part: unknown, not a lower total.
    use: fromGrid === null || (roles?.solarEnergy !== undefined && fromSun === null) ? null : fromGrid + (fromSun ?? 0),
    fromSun,
    solar,
    fromGrid,
    toGrid,
    gas: total(roles?.gas),
    water: total(roles?.water),
    powerCost: paid === null ? null : paid - (total(roles?.exportCost) ?? 0),
    gasCost: total(roles?.gasCost),
    temperature: lows.length === 0 || highs.length === 0 || means.length === 0 ? null : { low: Math.min(...lows), high: Math.max(...highs), mean: means.reduce((a, b) => a + b, 0) / means.length },
    devices: file.devices
      .flatMap((d) => {
        const use = total(d.entities.energy)
        return use === null || use < 0.005 || d.kind === 'inverter' || d.kind === 'grid-meter' ? [] : [{ id: d.id, name: d.name, use }]
      })
      .sort((a, b) => b.use - a.use),
  }
}

/** Every step of the period, also those without data, so a gap shows as a gap. */
function steps(history: HouseHistory, period: HistoryPeriod): number[] {
  const [from, to] = [Date.parse(history.start) / 1000, Date.parse(history.end) / 1000]
  const result: number[] = []
  if (period === 'day') {
    for (let t = from; t < to; t += 3600) result.push(t)
    return result
  }
  // Days and months are not all equally long, so walk by date.
  const first = isoDate(new Date(history.start))
  for (let i = 0; i < 31; i++) {
    const start = midnight(stepDate(first, period === 'year' ? 'month' : 'day', i))
    if (start >= to) break
    result.push(start)
  }
  return result
}
/** The start of a Dutch day: 22:00 or 23:00 UTC the evening before. */
function midnight(date: string): number {
  const utc = Date.parse(`${date}T00:00:00Z`) / 1000
  return isoDate(new Date((utc - 7200) * 1000)) === date ? utc - 7200 : utc - 3600
}

function tick(at: Date, period: HistoryPeriod, i: number): string {
  if (period === 'day') return i % 6 === 0 ? hour.format(at).slice(0, 2) : ''
  if (period === 'week') return weekday.format(at)
  if (period === 'year') return monthShort.format(at).slice(0, 1)
  return i % 7 === 0 ? dayNumber.format(at) : ''
}
function title(at: Date, period: HistoryPeriod): string {
  if (period === 'day') return `${hour.format(at)} tot ${hour.format(new Date(at.getTime() + 3_600_000))}`
  return period === 'year' ? month.format(at) : long.format(at)
}
