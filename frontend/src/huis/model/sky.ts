/**
 * Where the sun and the moon are, from the time and the place alone. Good to about a tenth of a degree for the sun and
 * a degree for the moon: enough for light and shadows, and it works for any hour of any day without asking anyone.
 */
export interface SkyBody {
  /** Compass direction in degrees, clockwise from the north. */
  azimuth: number
  /** Degrees above the horizon. */
  elevation: number
}
export interface Moon extends SkyBody {
  /** Part of the disc that is lit, 0 to 1. */
  lit: number
  /** Growing towards full moon. */
  waxing: boolean
}
export type Place = [latitude: number, longitude: number]
/** The middle of the Netherlands, for a house file without a place: at most two degrees off. */
export const MIDDLE: Place = [52.2, 5.4]

const RAD = Math.PI / 180
const days = (at: number): number => at / 86_400_000 - 10_957.5
const wrap = (degrees: number): number => ((degrees % 360) + 360) % 360
const sin = (degrees: number): number => Math.sin(degrees * RAD)
const cos = (degrees: number): number => Math.cos(degrees * RAD)

/** From ecliptic coordinates to the sky above a place. */
function above(at: number, [latitude, longitude]: Place, lambda: number, beta: number): SkyBody {
  const d = days(at)
  const tilt = 23.439 - 0.0000004 * d
  const x = cos(beta) * cos(lambda)
  const y = cos(tilt) * cos(beta) * sin(lambda) - sin(tilt) * sin(beta)
  const z = sin(tilt) * cos(beta) * sin(lambda) + cos(tilt) * sin(beta)
  const hour = (280.46062 + 360.98564737 * d + longitude) * RAD - Math.atan2(y, x)
  const declination = Math.asin(z)
  const up = Math.asin(sin(latitude) * z + cos(latitude) * Math.cos(declination) * Math.cos(hour))
  const azimuth = Math.atan2(-Math.sin(hour), Math.tan(declination) * cos(latitude) - sin(latitude) * Math.cos(hour))
  return { azimuth: wrap(azimuth / RAD), elevation: up / RAD }
}

function sunLongitude(d: number): number {
  const g = 357.529 + 0.98560028 * d
  return 280.459 + 0.98564736 * d + 1.915 * sin(g) + 0.02 * sin(2 * g)
}

export function sunAt(at: number, place: Place): SkyBody {
  const sun = above(at, place, sunLongitude(days(at)), 0)
  // The air lifts a low sun a little, so it is still seen when it is in fact just below the horizon.
  const lift = sun.elevation > -1 ? 0.0167 / Math.tan((sun.elevation + 7.31 / (sun.elevation + 4.4)) * RAD) : 0
  return { azimuth: sun.azimuth, elevation: sun.elevation + lift }
}

export function moonAt(at: number, place: Place): Moon {
  const d = days(at)
  const anomaly = 134.963 + 13.064993 * d
  const distance = 93.272 + 13.22935 * d
  const lambda = 218.316 + 13.176396 * d + 6.289 * sin(anomaly) - 1.274 * sin(anomaly - 2 * (297.85 + 12.190749 * d)) + 0.658 * sin(2 * (297.85 + 12.190749 * d))
  const beta = 5.128 * sin(distance)
  const apart = wrap(lambda - sunLongitude(d))
  return { ...above(at, place, lambda, beta), lit: (1 - cos(apart) * cos(beta)) / 2, waxing: apart < 180 }
}

/** As a direction in the scene (x right seen from the garden, y up, z to the garden); `facing` is where the front looks. */
export function skyward({ azimuth, elevation }: SkyBody, facing: number): [number, number, number] {
  const side = azimuth - facing
  return [sin(side) * cos(elevation), sin(elevation), -cos(side) * cos(elevation)]
}
