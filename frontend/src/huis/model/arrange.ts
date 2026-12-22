import type { Device } from './devices'
import { contains } from './rooms'
import type { HouseModel, Point2, Point3 } from './schema'

/** Arithmetic behind the edit mode (ADR 0081). */
const onWalls = ['wall-switch', 'thermostat', 'motion', 'co-alarm', 'plug', 'inverter', 'grid-meter']
/** Closer to a wall than this, a thing for on the wall jumps to it. */
const REACH = 0.3

export const roundTo = (value: number, step: number): number => Math.round(Math.round(value / step) * step * 1000) / 1000

/** The room a point of a level lies in. */
export function roomAt(house: HouseModel, level: string, [x, y]: Point3): string | undefined {
  return house.levels.find((l) => l.id === level)?.rooms.find((r) => contains(r.outline, [x, y]))?.id
}

/** Whole centimetres, and against the wall with its back to it when it is a thing for on the wall. */
export function snap(house: HouseModel, device: Device, [x, y, z]: Point3): { at: Point3; turn: number } {
  let best: { at: Point3; turn: number } = { at: [roundTo(x, 0.01), roundTo(y, 0.01), z], turn: device.turn }
  const room = house.levels.find((l) => l.id === device.level)?.rooms.find((r) => contains(r.outline, [x, y]))
  if (room === undefined || !onWalls.includes(device.kind)) return best
  let nearest = REACH
  room.outline.forEach((a, i) => {
    const b = room.outline[(i + 1) % room.outline.length] ?? a
    const length = Math.hypot(b[0] - a[0], b[1] - a[1])
    if (length < 0.05) return
    const [dx, dy] = [(b[0] - a[0]) / length, (b[1] - a[1]) / length]
    const along = Math.min(length, Math.max(0, (x - a[0]) * dx + (y - a[1]) * dy))
    const foot: Point2 = [a[0] + dx * along, a[1] + dy * along]
    const away = Math.hypot(x - foot[0], y - foot[1])
    if (away >= nearest) return
    nearest = away
    const middle: Point2 = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]
    const side = contains(room.outline, [middle[0] - dy * 0.05, middle[1] + dx * 0.05]) ? 1 : -1
    const [nx, ny] = [-dy * side, dx * side]
    best = { at: [roundTo(foot[0] + nx * 0.02, 0.01), roundTo(foot[1] + ny * 0.02, 0.01), z], turn: Math.round((Math.atan2(nx, -ny) * 180) / Math.PI) }
  })
  return best
}
