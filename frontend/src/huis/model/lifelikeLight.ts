import type { LifelikeRoom } from './lifelike'

type Colour = [number, number, number]

export interface RoomMoment {
  /** The sun, in degrees. */
  azimuth: number
  elevation: number
  /** How much of the sky is covered, 0 to 1. */
  clouds: number
  curtainsOpen: boolean
  /** The house is cut through: every floor is open from the side, and none from above. */
  cut?: boolean
  /** Seen from above, without its ceiling. */
  opened: boolean
  /** Seen through the stairwell of the floor above, which covers the rest of it. */
  below?: boolean
  /** How strong each lamp is, 0 to 1, in the order of the room file. */
  lamps: number[]
  /** Furniture stands somewhere else than in the room file. */
  loose?: boolean
}
export interface RoomLight {
  /** Which pictures of light are added up, and how strongly per colour. */
  parts: { map: string; strength: Colour; /** Only worked out for the furniture in its own place: taken as bright as the sky makes it now. */ bent?: boolean }[]
  /** The same for what is reflected. */
  mirrored: { map: string; strength: Colour }[]
  /** The sun itself, that draws the bright patches. */
  sun: Colour
  /** How bright the room is on the whole. */
  level: number
  exposure: number
  /** Light that is always there, so nothing is pitch dark where a wall is left out. */
  least: number
  /** What each lamp gives, as the eye sees it. */
  lamps: number[]
  /** What comes through each window. */
  windows: number[]
  /** 0 at night, 1 by day. */
  day: number
}

const RAD = Math.PI / 180
/** Below this the eye does not adapt further: a room with its lamps off is darker than one with a dimmed lamp. */
const NIGHT = 0.02
/** What is left of the light from above when only a stairwell lets it in. */
const STAIRWELL = 0.2
const part = (a: number, b: number, t: number): number => a + (b - a) * Math.min(1, Math.max(0, t))
const blend = (a: Colour, b: Colour, t: number): Colour => [part(a[0], b[0], t), part(a[1], b[1], t), part(a[2], b[2], t)]
const times = (c: Colour, k: number): Colour => [c[0] * k, c[1] * k, c[2] * k]
const white: Colour = [1, 1, 1]
/** Linear colours of the sky at dusk, and of a low and a high sun. */
const DUSK: Colour = [0.27, 0.381, 1]
const LOW: Colour = [1, 0.361, 0.112]
const HIGH: Colour = [1, 0.896, 0.776]

const way = (azimuth: number, elevation: number): Colour => [Math.sin(azimuth * RAD) * Math.cos(elevation * RAD), Math.sin(elevation * RAD), Math.cos(azimuth * RAD) * Math.cos(elevation * RAD)]

/** The four worked-out places of the sun that are closest, and how much each of them counts. */
export function nearest(places: LifelikeRoom['sun'], azimuth: number, elevation: number): { index: number; share: number }[] {
  const [x, y, z] = way(azimuth, elevation)
  const all = places.map((p, index) => {
    const [a, b, c] = way(p.azimuth, p.elevation)
    return { index, far: Math.acos(Math.min(1, Math.max(-1, a * x + b * y + c * z))) / RAD }
  }).sort((a, b) => a.far - b.far).slice(0, 4)
  const counts = all.map(({ far }) => Math.max(0, 1 - far / 42) ** 2 / (far + 1.5) ** 1.5)
  const sum = counts.reduce((a, b) => a + b, 0)
  // Where nothing was worked out the sun does not shine into the room.
  const known = part(0, 1, (45 - (all[0]?.far ?? 90)) / 25)
  return all.map(({ index }, i) => ({ index, share: sum > 0 ? ((counts[i] ?? 0) / sum) * known : 0 })).filter((n) => n.share > 0)
}

/** Works out how the pictures of light are added up at this moment. */
export function lightOf(room: LifelikeRoom, now: RoomMoment): RoomLight {
  const { elevation, azimuth, curtainsOpen } = now
  const covered = Math.min(1, Math.max(0, now.clouds))
  const day = part(0, 1, (elevation + 7) / 15)
  const sky = curtainsOpen ? 0.0035 + day ** 2.2 * part(0.35, 1, elevation / 35) * (1 - 0.35 * covered) : 0
  // Behind clouds the light has no colour of its own.
  const tint = blend(DUSK, white, (elevation + 4) / 9)
  const power = elevation > 0 && curtainsOpen ? part(0, 95, (elevation + 0.3) / 9) * (1 - 0.97 * covered ** 1.6) : 0
  const warm = blend(LOW, HIGH, part(0, 1, elevation / 16) ** 0.6)
  const suns = power > 0 ? nearest(room.sun, azimuth, elevation) : []
  const lamps = room.lights.map((_, i) => Math.max(0, now.lamps[i] ?? 0) ** 1.8)
  // In the cut house the ceilings are there: at night a room without a lamp is dark, with just enough left to be read.
  const cut = now.cut === true
  const top = now.opened ? 0.5 * (cut ? 0.7 * day : 0.09 + 0.91 * day) * (now.below === true ? STAIRWELL : 1) : 0

  const mapOf = (l: { map: string; free?: string | undefined }): string => (now.loose === true ? (l.free ?? l.map) : l.map)

  const sunMean = suns.reduce((sum, n) => sum + n.share * (room.sun[n.index]?.mean ?? 0), 0) * (power / 10)
  const rest = sky * room.sky.mean + top * room.top.mean + sunMean + 0.0001
  const level = room.lights.reduce((sum, l, i) => sum + (lamps[i] ?? 0) * l.mean, rest)
  // The eye follows a dimmed lamp only in part, or dimming would hardly show.
  const adapted = room.lights.reduce((sum, l, i) => sum + Math.max(0, now.lamps[i] ?? 0) ** 0.9 * l.mean, rest)
  // What is reflected follows the sky, and the sun on the floor adds to it.
  const mirroredSky = sky + top * 0.25 + (sunMean / Math.max(room.sky.mean, 0.001)) * 0.6
  return {
    parts: [
      ...room.lights.map((l, i) => ({ map: mapOf(l), strength: times(white, (lamps[i] ?? 0) * l.scale) })),
      { map: mapOf(room.sky), strength: times(tint, sky * room.sky.scale) },
      { map: mapOf(room.top), strength: times(blend(white, tint, 0.35), top * room.top.scale) },
      ...suns.flatMap((n) => {
        const place = room.sun[n.index]
        return place === undefined ? [] : [{ map: place.map, strength: times(warm, n.share * (power / 10) * place.scale), ...(now.loose === true ? { bent: true } : {}) }]
      }),
    ].filter((p) => p.strength.some((s) => s > 0)),
    mirrored: [
      ...room.lights.map((l, i) => ({ map: l.env, strength: times(white, (lamps[i] ?? 0) * l.shine) })),
      { map: room.sky.env, strength: times(tint, mirroredSky * room.sky.shine) },
    ].filter((p) => p.strength.some((s) => s > 0)),
    sun: times(warm, power),
    level,
    // The eye adapts, but not all the way: the evening stays the evening.
    exposure: (0.62 / Math.max(NIGHT, adapted) ** 0.74) * (now.opened ? part(1.1, 1.45, day) : 1),
    least: now.opened ? level * (cut ? 0.07 + 0.15 * day : 0.22) : 0,
    lamps,
    windows: room.sky.windows.map((w) => sky * 24 + (azimuth >= w.sun[0] && azimuth < w.sun[1] ? sunMean * 60 : 0)),
    day,
  }
}
