import type { Device, HouseDevices } from './devices'
import { roofPoint } from './roof'
import type { HouseModel, Point3 } from './schema'

/**
 * Where the power streams run (ADR 0080). An illustration, not the real cables: along the floor from the meter cupboard,
 * up or down at the cupboard, straight to the device. Every device has its own lane, so lines lie next to each other.
 */
export interface Route {
  /** `roof-0`, `roof-1`: the first part of `solar`, one from every row of panels to the roof; only there while the roof is. `attic`: from the roof to the inverter. */
  id: string
  kind: 'grid' | 'solar' | 'device' | 'unmeasured'
  /** The device at the far end, if there is one. */
  device: string | null
  level: number
  /** From the source to the user of the power; the grid runs from the street to the meter. */
  points: Point3[]
}

const LANE = 0.075
/** Between two lines in the bundle at the meter; so narrow that all of them stay inside the cupboard. */
const BUNDLE = 0.028
const ABOVE_FLOOR = 0.045
/** Above the panels, so the line lies on them. */
const OVER = 0.17

export function routes(house: HouseModel, file: HouseDevices): Route[] {
  const { energy } = file
  // A meter that was put away still is where the streams start.
  const devices = file.devices.filter((d) => d.placed && (!d.hidden || d.id === energy?.meter || d.id === energy?.inverter))
  const meter = devices.find((d) => d.id === energy?.meter)
  if (energy === undefined || meter === undefined) return []
  const floorOf = (level: string): number => house.levels.find((l) => l.id === level)?.floor ?? 0
  const indexOf = (level: string): number => Math.max(0, house.levels.findIndex((l) => l.id === level))
  const spot = (d: Pick<Device, 'level' | 'at'>, up = 0): Point3 => [d.at[0], d.at[1], floorOf(d.level) + d.at[2] + up]
  const [mx, my, mz] = spot(meter, 0.2)
  const result: Route[] = []

  const street = house.outside.ground.y[1]
  const ground = floorOf(meter.level) + ABOVE_FLOOR
  result.push({ id: 'grid', kind: 'grid', device: meter.id, level: indexOf(meter.level), points: [[mx, street - 0.1, ground - 0.5], [mx, street - 0.1, ground], [mx, my + 0.12, ground], [mx, my, ground + 0.1], [mx, my, mz]] })

  const inverter = devices.find((d) => d.id === energy.inverter)
  if (inverter !== undefined) {
    const [ix, iy, iz] = spot(inverter, 0.25)
    const down: Point3[] = [[ix, iy, iz], [ix, iy, floorOf(inverter.level) + ABOVE_FLOOR], [mx + LANE, iy, floorOf(inverter.level) + ABOVE_FLOOR], [mx + LANE, my, floorOf(inverter.level) + ABOVE_FLOOR], [mx + LANE, my, mz]]
    result.push({ id: 'solar', kind: 'solar', device: inverter.id, level: indexOf(inverter.level), points: down })
    const inside = attic(house, [ix, iy, iz])
    if (inside !== null) result.push({ id: 'attic', kind: 'solar', device: inverter.id, level: indexOf(inverter.level), points: inside })
    panelRoutes(house, ix).forEach((points, i) => {
      result.push({ id: `roof-${String(i)}`, kind: 'solar', device: inverter.id, level: indexOf(inverter.level), points })
    })
  }

  /** From the cupboard over the floor of a level to a spot in it. */
  const across = (to: Point3, floor: number, lane: number): Point3[] => {
    const x = mx - lane * BUNDLE
    // Always on the side of the meter, so no line leaves the house on its way.
    const y = to[1] + Math.sign(my - to[1]) * Math.min(lane * LANE, Math.abs(my - to[1]))
    const z = floor + ABOVE_FLOOR
    return [[mx, my, mz], [x, my, mz - 0.12], [x, my, z], [x, y, z], [to[0], y, z], [to[0], to[1], z], to]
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
    result.push({ id: 'unmeasured', kind: 'unmeasured', device: null, level: indexOf(level), points: across([at[0], at[1], floorOf(level) + ABOVE_FLOOR + 0.01], floorOf(level), lanes.length + 2).slice(0, 6) })
  }
  // The owner's own corners; both ends stay with what they belong to.
  return result.map((route) => {
    const own = file.routes[route.id]
    const [first, last] = [route.points[0], route.points[route.points.length - 1]]
    return own === undefined || first === undefined || last === undefined ? route : { ...route, points: [first, ...own, last] }
  })
}

/** The corners of a stream that can be dragged: everything between its two ends, without points on top of each other. */
export function corners(route: Route): Point3[] {
  return route.points.slice(1, -1).filter((p, i, all) => i === 0 || Math.hypot(...p.map((v, k) => v - (all[i - 1]?.[k] ?? v))) > 0.15)
}

/** Where the rows of panels come together: on the panels, close to the edge nearest to `x`; null without panels. */
function meeting(house: HouseModel, x: number): { side: 'back' | 'front'; x: number; along: number; rows: Map<number, number[]> } | null {
  const { roof } = house
  const side = roof?.panels[0]?.side
  if (roof === undefined || side === undefined) return null
  const rows = new Map<number, number[]>()
  for (const p of roof.panels.filter((q) => q.side === side)) {
    const row = [...rows.keys()].find((along) => Math.abs(along - p.along) < p.height / 2) ?? p.along
    rows.set(row, [...(rows.get(row) ?? []), p.x])
  }
  const xs = [...rows.values()].flat()
  return { side, x: Math.min(Math.max(...xs), Math.max(Math.min(...xs), x)), along: [...rows.keys()].reduce((a, b) => a + b, 0) / rows.size, rows }
}

/** Through the roof right under the panels, level through the attic, and to the inverter; null without a roof above it. */
function attic(house: HouseModel, [x, y, z]: Point3): Point3[] | null {
  const { roof } = house
  const meet = meeting(house, x)
  if (roof === undefined || meet === null) return null
  const top = roofPoint(roof, meet.side, meet.x, meet.along, OVER)
  const height = Math.min(top[2] - roof.thickness - 0.35, z + 0.4)
  if (!Number.isFinite(height)) return null
  return [top, [top[0], top[1], height], [x, top[1], height], [x, y, height], [x, y, z]]
}

/** From every row of panels over its own panels to one side, and along that side to where they come together. */
function panelRoutes(house: HouseModel, x: number): Point3[][] {
  const { roof } = house
  const meet = meeting(house, x)
  if (roof === undefined || meet === null) return []
  return [...meet.rows].map(([along, row]) => {
    const far = row.reduce((a, b) => (Math.abs(b - meet.x) > Math.abs(a - meet.x) ? b : a))
    const points = [roofPoint(roof, meet.side, far, along, OVER), roofPoint(roof, meet.side, meet.x, along, OVER), roofPoint(roof, meet.side, meet.x, meet.along, OVER)]
    return points.filter((p, i) => i === 0 || Math.hypot(...p.map((v, k) => v - (points[i - 1]?.[k] ?? v))) > 0.05)
  })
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
