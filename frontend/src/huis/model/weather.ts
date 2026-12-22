import type { ForecastHour, HouseDayLog, HouseStates } from '@/api/house'

import { sampleAt, type WeatherSample } from './atmosphere'
import type { HouseDevices } from './devices'
import { boundsOf, forecastSamples, logSamples, type Label } from './moment'
import { read, readNumber } from './live'

/** The weather as the source gives it. Met.no measures nothing at the house: current values are its own forecast for now. */
export interface WeatherNow {
  label: Label
  /** False when the source has nothing about this moment. */
  known: boolean
  /** The source only says something about the whole day, not about this hour. */
  whole: boolean
  icon: WeatherIcon
  condition: string
  temperature: number | null
  humidity: number | null
  wind: string | null
  /** Rain this hour (or the next, when the source starts there), as text; null when the source says nothing about it. */
  rain: string | null
  /** The rest of today, or the whole of another day, hour by hour. */
  hours: { time: string; hour: string; icon: WeatherIcon; temperature: number | null; rain: number | null }[]
  high: number | null
  low: number | null
  /** Time of the last forecast, when a newer one could not be fetched or is overdue. */
  staleSince: string | null
}
export type WeatherIcon = 'sun' | 'moon' | 'partly' | 'cloud' | 'fog' | 'rain' | 'storm' | 'snow' | 'wind' | 'unknown'

const conditions: Record<string, [string, WeatherIcon]> = {
  sunny: ['Zonnig', 'sun'],
  'clear-night': ['Helder', 'moon'],
  partlycloudy: ['Half bewolkt', 'partly'],
  cloudy: ['Bewolkt', 'cloud'],
  fog: ['Mist', 'fog'],
  rainy: ['Regen', 'rain'],
  pouring: ['Zware regen', 'rain'],
  lightning: ['Onweer', 'storm'],
  'lightning-rainy': ['Onweer met regen', 'storm'],
  snowy: ['Sneeuw', 'snow'],
  'snowy-rainy': ['Natte sneeuw', 'snow'],
  hail: ['Hagel', 'snow'],
  windy: ['Winderig', 'wind'],
  'windy-variant': ['Winderig en bewolkt', 'wind'],
  exceptional: ['Bijzonder weer', 'unknown'],
}
const describe = (condition: string | undefined): [string, WeatherIcon] => conditions[condition ?? ''] ?? ['Onbekend', 'unknown']

const directions = ['noord', 'noordoost', 'oost', 'zuidoost', 'zuid', 'zuidwest', 'west', 'noordwest']
const beaufort = [1, 6, 12, 20, 29, 39, 50, 62, 75, 89, 103, 117]
export function windText(speed: number | undefined, bearing: number | undefined): string | null {
  if (speed === undefined) return null
  const force = beaufort.findIndex((limit) => speed < limit)
  const from = bearing === undefined ? '' : `${directions[Math.round(bearing / 45) % 8] ?? ''} `
  return `${from}${String(force === -1 ? 12 : force)}`
}

const zone = 'Europe/Amsterdam'
const dayOf = new Intl.DateTimeFormat('en-CA', { timeZone: zone })
const hourOf = new Intl.DateTimeFormat('nl-NL', { timeZone: zone, hour: '2-digit' })
const amount = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 })
const OVERDUE_MS = 45 * 60_000

export function weatherNow(file: HouseDevices, data: HouseStates, now: number): WeatherNow | null {
  const entity = read(data.states, file.weather?.entity)
  if (entity === null) return null
  const { attributes: a } = entity
  const [condition, icon] = describe(entity.state)
  const today = dayOf.format(now)
  const hours = data.forecast?.hours ?? []
  const current = hours.find((h) => Date.parse(h.time) <= now && now < Date.parse(h.time) + 3_600_000)
  const rest = hours.filter((h) => dayOf.format(Date.parse(h.time)) === today && Date.parse(h.time) + 3_600_000 > now)
  const outdoor = readNumber(data.states, file.weather?.outdoor)
  const temperature = a.temperature ?? outdoor
  const known = [...rest.flatMap((h) => (h.temperature === undefined ? [] : [h.temperature])), ...(temperature === null ? [] : [temperature])]
  return {
    label: 'live',
    known: true,
    whole: false,
    icon,
    condition,
    temperature,
    humidity: a.humidity ?? null,
    wind: windText(a.wind_speed, a.wind_bearing),
    rain: rainText(current ?? rest[0]),
    hours: rest.map((h) => hourRow(h)),
    high: known.length === 0 ? null : Math.max(...known),
    low: known.length === 0 ? null : Math.min(...known),
    staleSince: stale(data, now),
  }
}

const HOUR = 3_600_000
const hourRow = (h: ForecastHour): WeatherNow['hours'][number] => ({ time: h.time, hour: hourOf.format(Date.parse(h.time)), icon: describe(h.condition)[1], temperature: h.temperature ?? null, rain: h.precipitation ?? null })

function stale(data: HouseStates | null, now: number): string | null {
  const fetched = data?.forecast?.fetched_at ?? null
  return fetched !== null && (data?.forecast?.failed === true || now - Date.parse(fetched) > OVERDUE_MS) ? fetched : null
}

/** The weather at another moment: recorded before now, forecast after it. `log` is the day of that moment. */
export function sampleOf(data: HouseStates | null, log: HouseDayLog | null, at: number, now: number): { sample: WeatherSample | null; before: WeatherSample[]; whole: boolean } {
  const recorded = logSamples(log)
  if (at <= now) return { sample: sampleAt(recorded, at), before: recorded, whole: false }
  const hours = forecastSamples(data?.forecast?.hours ?? [])
  const sample = sampleAt(hours, at, HOUR)
  if (sample !== null) return { sample, before: [...recorded, ...hours], whole: false }
  const day = data?.forecast?.days.find((d) => dayOf.format(Date.parse(d.time)) === dayOf.format(at))
  return { sample: day === undefined ? null : { ...forecastSamples([day])[0], at, rain: undefined }, before: [], whole: day !== undefined }
}

export function weatherAt(data: HouseStates | null, log: HouseDayLog | null, at: number, now: number): WeatherNow {
  const past = at <= now
  const { sample, whole } = sampleOf(data, log, at, now)
  const [condition, icon] = sample === null ? ['Geen gegevens', 'unknown' as const] : describe(sample.condition)
  const date = dayOf.format(at)
  const [start, end] = boundsOf(date)
  const forecast = (data?.forecast?.hours ?? []).filter((h) => dayOf.format(Date.parse(h.time)) === date && Date.parse(h.time) + HOUR > now)
  const recorded = logSamples(log)
  const measured: WeatherNow['hours'] = []
  for (let t = start; t < Math.min(end, now); t += HOUR) {
    const then = sampleAt(recorded, Math.min(t + HOUR / 2, now))
    if (then !== null) measured.push({ time: new Date(t).toISOString(), hour: hourOf.format(t), icon: describe(then.condition)[1], temperature: then.temperature ?? null, rain: null })
  }
  // The running hour is in both; what was recorded wins.
  const last = measured[measured.length - 1]?.time ?? ''
  const hours = [...measured, ...forecast.filter((h) => Date.parse(h.time) > (last === '' ? 0 : Date.parse(last))).map(hourRow)]
  const day = data?.forecast?.days.find((d) => dayOf.format(Date.parse(d.time)) === date)
  const known = hours.flatMap((h) => (h.temperature === null ? [] : [h.temperature]))
  // A few hours of a coming day say nothing about its warmest moment.
  const few = hours.length < 20 && start > now
  const high = few ? (day?.temperature ?? null) : known.length === 0 ? null : Math.max(...known)
  const low = few ? (day?.templow ?? null) : known.length === 0 ? null : Math.min(...known)
  return {
    label: past ? 'measured' : 'forecast',
    known: sample !== null,
    whole,
    icon,
    condition,
    temperature: whole ? null : (sample?.temperature ?? null),
    humidity: sample?.humidity ?? null,
    wind: windText(sample?.wind, sample?.bearing),
    rain: past ? null : rainText(whole ? day : { time: '', precipitation: sample?.rain }),
    hours,
    high,
    low,
    staleSince: past ? null : stale(data, now),
  }
}

function rainText(hour: ForecastHour | undefined): string | null {
  if (hour?.precipitation === undefined) return null
  return hour.precipitation === 0 ? 'droog' : `${amount.format(hour.precipitation)} mm`
}
