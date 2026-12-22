import type { Device, HouseDevices } from './devices'
import { roofPoint } from './roof'
import type { HouseModel, Point3 } from './schema'

/**
 * Where the power streams run (ADR 0079). An illustration, not the real cables: along the floor from the meter cupboard,
 * up or down at the cupboard, straight to the device. Every device has its own lane, so lines lie next to each other.
 */
export interface Route {
  /** `roof` is the first part of `solar`: from the panels to the inverter, only there while the roof is. */
  id: string
  kind: 'grid' | 'solar' | 'device' | 'unmeasured'
  /** The device at the far end, if there is one. */
  device: string | null
  level: number
  /** From the source to the user of the power; the grid runs from the street to the meter. */
  points: Point3[]
}

const LANE = 0.075
const ABOVE_FLOOR = 0.045

export function routes(house: HouseModel, file: HouseDevices): Route[] {
  const { energy } = file
  const devices = file.devices.filter((d) => d.placed)
  const meter = devices.find((d) => d.id === energy?.meter)
  if (energy === undefined || meter === undefined) return []
  const floorOf = (level: string): number => house.levels.find((l) => l.id === level)?.floor ?? 0
  const indexOf = (level: string): number => Math.max(0, house.levels.findIndex((l) => l.id === level))
  const spot = (d: Pick<Device, 'level' | 'at'>, up = 0): Point3 => [d.at[0], d.at[1], floorOf(d.level) + d.at[2] + up]
  const [mx, my, mz] = spot(meter, 0.2)
  const result: Route[] = []

  const street = house.outside.ground.y[1]
  const ground = floorOf(meter.level) + ABOVE_FLOOR
  result.push({ id: 'grid', kind: 'grid', device: meter.id, level: indexOf(meter.level), points: [[mx, street, ground], [mx, my + 0.12, ground], [mx, my, ground + 0.1], [mx, my, mz]] })

  const inverter = devices.find((d) => d.id === energy.inverter)
  if (inverter !== undefined) {
    const [ix, iy, iz] = spot(inverter, 0.25)
    const roof = panelRoute(house, [ix, iy, iz])
    const down: Point3[] = [[ix, iy, iz], [ix, iy, floorOf(inverter.level) + ABOVE_FLOOR], [mx + LANE, iy, floorOf(inverter.level) + ABOVE_FLOOR], [mx + LANE, my, floorOf(inverter.level) + ABOVE_FLOOR], [mx + LANE, my, mz]]
    result.push({ id: 'solar', kind: 'solar', device: inverter.id, level: indexOf(inverter.level), points: down })
    if (roof.length > 0) result.push({ id: 'roof', kind: 'solar', device: inverter.id, level: indexOf(inverter.level), points: roof })
  }

  /** From the cupboard over the floor of a level to a spot in it. */
  const across = (to: Point3, floor: number, lane: number): Point3[] => {
    const shift = lane * LANE
    const z = floor + ABOVE_FLOOR
    return [[mx - shift, my, mz], [mx - shift, my, z], [mx - shift, to[1] + shift, z], [to[0], to[1] + shift, z], [to[0], to[1], z], to]
  }
  const measured = devices.filter((d) => d.entities.power !== undefined && !['grid-meter', 'gas-meter', 'water-meter', 'inverter', 'solar-panels'].includes(d.kind))
  // The farthest device gets the outer lane, so lines do not cross on the way.
  const lanes = [...measured].sort((a, b) => a.at[1] - b.at[1])
  for (const d of measured) {
    const points = d.at[2] < -0.2
      ? across(spot(d, 0.3), floorOf(d.level) + d.at[2], lanes.indexOf(d) + 1)
      : across(spot(d, 0.25), floorOf(d.level), lanes.indexOf(d) + 1)
    result.push({ id: d.id, kind: 'device', device: d.id, level: indexOf(d.level), points })
  }
  if (energy.unmeasured !== undefined) {
    const { level, at } = energy.unmeasured
    result.push({ id: 'unmeasured', kind: 'unmeasured', device: null, level: indexOf(level), points: across([at[0], at[1], floorOf(level) + ABOVE_FLOOR + 0.01], floorOf(level), lanes.length + 2).slice(0, 5) })
  }
  return result
}

/** From the middle of the panels, down the outside of the roof, through it, to the inverter. */
function panelRoute(house: HouseModel, inverter: Point3): Point3[] {
  const { roof } = house
  const panels = roof?.panels ?? []
  const first = panels[0]
  if (roof === undefined || first === undefined) return []
  const same = panels.filter((p) => p.side === first.side)
  const mean = (pick: (p: (typeof same)[number]) => number): number => same.reduce((sum, p) => sum + pick(p), 0) / same.length
  const along = mean((p) => p.along)
  const over = 0.17
  const far = Math.min(...same.map((p) => p.x))
  const near = inverter[0]
  const start = Math.abs(far - near) > 1 ? far + 0.4 : far
  return [roofPoint(roof, first.side, start, along, over), roofPoint(roof, first.side, near, along, over), [near, inverter[1], inverter[2] + 0.35]]
}

/** Rounds the corners and puts a point every few centimetres, so a line bends softly and light runs evenly. */
export function smoothPath(points: Point3[], radius = 0.16, step = 0.06): Point3[] {
  const result: Point3[] = []
  const minus = (a: Point3, b: Point3): Point3 => [a[0] - b[0], a[1] - b[1], a[2] - b[2]]
  const plus = (a: Point3, b: Point3, k: number): Point3 => [a[0] + b[0] * k, a[1] + b[1] * k, a[2] + b[2] * k]
  const size = (a: Point3): number => Math.hypot(...a)
  const line = (a: Point3, b: Point3): void => {
    const length = size(minus(b, a))
    const n = Math.max(1, Math.ceil(length / step))
    for (let i = 0; i < n; i++) result.push(plus(a, minus(b, a), i / n))
  }
  const clean = points.filter((p, i) => i === 0 || size(minus(p, points[i - 1] ?? p)) > 0.01)
  let from = clean[0]
  if (from === undefined) return []
  for (let i = 1; i < clean.length; i++) {
    const corner = clean[i]
    const next = clean[i + 1]
    if (corner === undefined) break
    if (next === undefined) {
      line(from, corner)
      result.push(corner)
      break
    }
    const before = clean[i - 1] ?? from
    const a = minus(before, corner)
    const b = minus(next, corner)
    const cut = Math.min(radius, size(a) / 2, size(b) / 2)
    const enter = plus(corner, a, cut / size(a))
    const leave = plus(corner, b, cut / size(b))
    line(from, enter)
    for (let k = 0; k < 6; k++) {
      const t = k / 6
      result.push(plus(plus(plus([0, 0, 0], enter, (1 - t) * (1 - t)), corner, 2 * t * (1 - t)), leave, t * t))
    }
    from = leave
  }
  return result
}

/** 0 for nothing, 1 for five kilowatts or more; a lamp and an oven both stay readable. */
export function strength(power: number): number {
  return Math.min(1, Math.log10(1 + Math.abs(power) / 5) / Math.log10(1001))
}
