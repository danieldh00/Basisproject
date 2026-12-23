import { minutesOf } from './moment'
import type { HouseModel } from './schema'

/** Height of the middle of the sun when its edge comes up, in degrees. */
const SUNRISE = -0.83
const day = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Amsterdam', weekday: 'short' })

/**
 * Whether the curtains and blinds are drawn open: between sunrise and sunset, or on a working day from the time that the
 * house file gives, also when it is still dark. Only for the picture: nothing measures them.
 */
export function curtainsOpen(house: HouseModel, at: number, elevation: number): boolean {
  const up = house.curtains?.workdays
  const minutes = minutesOf(at)
  if (up === undefined || ['Sat', 'Sun'].includes(day.format(at))) return elevation > SUNRISE
  const [h = 0, m = 0] = up.split(':').map(Number)
  // In the morning the clock decides, after noon the sun.
  return minutes < 12 * 60 ? minutes >= h * 60 + m : elevation > SUNRISE
}
