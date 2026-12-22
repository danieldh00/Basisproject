import type { HouseStates } from '@/api/house'

import { calmAir, type Air, type Sky } from './air'
import type { HouseDevices } from './devices'
import { read } from './live'
import type { HouseModel } from './schema'
import { MIDDLE, moonAt, sunAt } from './sky'

/** One moment of weather as a source gives it; what it does not say is left out. */
export interface WeatherSample {
  /** Milliseconds since 1970. */
  at: number
  condition?: string
  temperature?: number
  humidity?: number
  /** Kilometres per hour, and the compass direction it comes from. */
  wind?: number
  bearing?: number
  /** Percent. */
  clouds?: number
  /** Millimetres in the hour. */
  rain?: number
}

const HOUR = 3_600_000
/** After this long a wet street is dry again, and thin snow is no longer certain. */
const DRY_MS = 1.5 * HOUR
const SNOW_MS = 8 * HOUR
const clouds: Record<string, number> = {
  sunny: 0.04, 'clear-night': 0.04, partlycloudy: 0.45, cloudy: 0.9, fog: 0.8, rainy: 0.92, pouring: 1, lightning: 0.92, 'lightning-rainy': 1, snowy: 0.92, 'snowy-rainy': 0.95, hail: 0.95,
  windy: 0.35, 'windy-variant': 0.75,
}
const rains: Record<string, number> = { rainy: 0.4, pouring: 1, 'lightning-rainy': 0.8, 'snowy-rainy': 0.3, hail: 0.3 }
const snows: Record<string, number> = { snowy: 0.6, 'snowy-rainy': 0.35, hail: 0.15 }
const isSnow = (s: WeatherSample): boolean => (snows[s.condition ?? ''] ?? 0) > 0.3 && (s.temperature ?? 9) <= 1
const isWet = (s: WeatherSample): boolean => (rains[s.condition ?? ''] ?? 0) > 0

/** What a sample does to the scene. `before` is the weather leading up to it: that decides about puddles and snow on the roof. */
export function airOf(sample: WeatherSample | null, before: WeatherSample[] = []): Air {
  if (sample === null) return calmAir
  const kind = sample.condition ?? ''
  const cover = clouds[kind] ?? 0.4
  // Rain never falls from a clear sky, whatever the percentage says.
  const wet = rains[kind] ?? 0
  const snow = snows[kind] ?? 0
  const amount = sample.rain === undefined || sample.rain === 0 ? 0.5 : Math.min(1, 0.3 + sample.rain / 5)
  const recent = (span: number): WeatherSample[] => before.filter((s) => s.at <= sample.at && s.at > sample.at - span)
  const cold = (sample.temperature ?? 9) <= 1
  return {
    clouds: sample.clouds === undefined || wet > 0 || snow > 0 || kind === 'fog' ? cover : (cover + sample.clouds / 100) / 2,
    rain: wet * (0.5 + amount),
    snow: snow * (0.6 + amount * 0.8),
    wet: wet > 0 ? 1 : recent(DRY_MS).some(isWet) ? 0.55 : 0,
    // Only when it is likely: it snows and freezes, or did so shortly before and it has stayed cold.
    white: cold && (isSnow(sample) || recent(SNOW_MS).some(isSnow)) ? 0.85 : 0,
    fog: kind === 'fog' ? 0.75 : 0,
    wind: (sample.wind ?? 0) / 3.6,
    from: sample.bearing ?? 225,
    thunder: kind.startsWith('lightning'),
  }
}

/** Sun, moon and weather together. `sun` is what Home Assistant says itself, for the live moment. */
export function skyAt(house: HouseModel, at: number, air: Air, sun?: { azimuth: number; elevation: number }): Sky {
  const place = house.outside.location ?? MIDDLE
  return { sun: sun ?? sunAt(at, place), moon: moonAt(at, place), air }
}

/** The current weather from the live states. */
export function liveSample(file: HouseDevices, states: HouseStates['states'], at: number): WeatherSample | null {
  const entity = read(states, file.weather?.entity)
  if (entity === null) return null
  const { attributes: a } = entity
  return { at, condition: entity.state, temperature: a.temperature, humidity: a.humidity, wind: a.wind_speed, bearing: a.wind_bearing, clouds: a.cloud_coverage }
}

export function liveSun(file: HouseDevices, states: HouseStates['states']): { azimuth: number; elevation: number } | undefined {
  const { azimuth, elevation } = read(states, file.weather?.sun)?.attributes ?? {}
  return azimuth === undefined || elevation === undefined ? undefined : { azimuth, elevation }
}

/** The last sample at or before a moment, unless it is too old to say anything about it. */
export function sampleAt(samples: WeatherSample[], at: number, longest = 3 * HOUR): WeatherSample | null {
  let best: WeatherSample | null = null
  for (const s of samples) if (s.at <= at && (best === null || s.at > best.at)) best = s
  return best === null || at - best.at > longest ? null : best
}
