import type { ForecastHour, HouseStates } from '@/api/house'

import type { HouseDevices } from './devices'
import { read, readNumber } from './live'

/** The weather as the source gives it. Met.no measures nothing at the house: current values are its own forecast for now. */
export interface WeatherNow {
  icon: WeatherIcon
  condition: string
  temperature: number | null
  humidity: number | null
  wind: string | null
  /** Rain this hour (or the next, when the source starts there), as text; null when the source says nothing about it. */
  rain: string | null
  /** The rest of today, hour by hour. */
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
  const fetched = data.forecast === null ? null : data.forecast.fetched_at
  return {
    icon,
    condition,
    temperature,
    humidity: a.humidity ?? null,
    wind: windText(a.wind_speed, a.wind_bearing),
    rain: rainText(current ?? rest[0]),
    hours: rest.map((h) => ({ time: h.time, hour: hourOf.format(Date.parse(h.time)), icon: describe(h.condition)[1], temperature: h.temperature ?? null, rain: h.precipitation ?? null })),
    high: known.length === 0 ? null : Math.max(...known),
    low: known.length === 0 ? null : Math.min(...known),
    staleSince: fetched !== null && (data.forecast?.failed === true || now - Date.parse(fetched) > OVERDUE_MS) ? fetched : null,
  }
}

function rainText(hour: ForecastHour | undefined): string | null {
  if (hour?.precipitation === undefined) return null
  return hour.precipitation === 0 ? 'droog' : `${amount.format(hour.precipitation)} mm`
}
