import { isCeiling, isVirtual, type Device, type FoundDevice, type FoundDevices, type HouseDevices } from './devices'
import { contains, roomSize } from './rooms'
import type { Layout } from './layout'
import type { HouseModel, Point2, Point3 } from './schema'

/**
 * Gives every device of Home Assistant a spot in the house (ADR 0080). Its room is the area with the same name. The
 * exact spot is where the owner put it (ADR 0081), or what the house file says, otherwise it follows from what the device is: a smoke alarm on the
 * ceiling, a switch on the wall, a fridge against it. A device in an unknown area is "nog te plaatsen".
 */
export const heights: Partial<Record<Device['kind'], number>> = {
  'wall-switch': 1.05, thermostat: 1.5, motion: 2, 'co-alarm': 1.5, plug: 0.3, 'grid-meter': 0.9, 'gas-meter': 0.4, 'water-meter': 0.3, inverter: 1.2, fryer: 0.9, lamp: 0.6, remote: 0.6,
}
/** From the wall to the middle of the thing. */
const depths: Partial<Record<Device['kind'], number>> = { 'wall-switch': 0.01, thermostat: 0.01, motion: 0.02, 'co-alarm': 0.02, plug: 0.02, inverter: 0.1, 'grid-meter': 0.08 }

const plain = (text: string): string => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim()
type Spot = Pick<Device, 'level' | 'room' | 'at' | 'turn' | 'estimated' | 'placed'>

export function placeDevices(found: FoundDevices, house: HouseModel, layout: Layout = {}): HouseDevices {
  const rooms = house.levels.flatMap((level) => level.rooms.map((room) => ({ level, room })))
  const taken: Device[] = []
  const lit = new Set(house.levels.flatMap((l) => l.spots.map((s) => s.entity)))
  const chosen = (d: FoundDevice): HouseModel['places'][number] | undefined => house.places.find((p) => Object.values(d.entities).includes(p.entity))

  const put = (item: string): NonNullable<Layout[string]['spot']> | undefined => {
    const own = layout[item]?.spot
    return house.levels.some((l) => l.id === own?.level) ? own : undefined
  }

  function spot(d: FoundDevice): Spot {
    if (isVirtual(d)) return { level: '', room: undefined, at: [0, 0, 0], turn: 0, estimated: false, placed: false }
    const own = put(d.id)
    if (own !== undefined) return { level: own.level, room: own.room, at: own.at, turn: own.turn, estimated: false, placed: true }
    const place = chosen(d)
    if (place !== undefined) return { level: place.level, room: place.room, at: place.at, turn: place.turn, estimated: place.estimated, placed: true }
    const ground = house.levels[0]
    if (d.kind === 'outdoor-lamp' && ground !== undefined) {
      const points = ground.rooms.flatMap((r) => r.outline)
      const back = Math.min(...points.map(([, y]) => y))
      return { level: ground.id, room: undefined, at: [roomSize({ outline: points.filter(([, y]) => y - back < 0.5) }).centre[0], back - 0.3, 2], turn: 0, estimated: true, placed: true }
    }
    const home = d.area === null ? undefined : rooms.find(({ room }) => plain(room.name) === plain(d.area ?? ''))
    if (home === undefined) return { level: '', room: undefined, at: [0, 0, 0], turn: 0, estimated: true, placed: false }
    const others = taken.filter((t) => t.level === home.level.id && t.room === home.room.id)
    const { at, turn } = isCeiling(d.kind) ? overhead(home.room.outline, home.level.ceiling, others) : along(home.room.outline, d.kind, others)
    return { level: home.level.id, room: home.room.id, at, turn, estimated: true, placed: true }
  }

  // Devices with a spot of their own first, so the others keep out of their way.
  const fixed = (d: FoundDevice): number => Number(put(d.id) !== undefined || chosen(d) !== undefined)
  for (const d of [...found.devices].sort((a, b) => fixed(b) - fixed(a))) {
    taken.push({ ...d, kind: chosen(d)?.kind ?? d.kind, hidden: layout[d.id]?.hidden === true, shown: layout[d.id]?.shown === true, lights: d.entities.state !== undefined && lit.has(d.entities.state), ...spot(d) })
  }
  const order = new Map(found.devices.map((d, i) => [d.id, i]))
  taken.sort((a, b) => (order.get(a.id) ?? 0) - (order.get(b.id) ?? 0))
  const routes = { ...house.routes, ...Object.fromEntries(Object.entries(layout).flatMap(([item, placing]) => (placing.route === undefined ? [] : [[item, placing.route]]))) }
  const energy = found.energy === undefined ? undefined : { ...found.energy, unmeasured: put('unmeasured') ?? house.unmeasured ?? largest(house) }
  return { ...found, energy, devices: taken, routes }
}

/** Where "Niet gemeten" ends when the house file does not say: the middle of the largest room downstairs. */
function largest(house: HouseModel): { level: string; at: Point3 } | undefined {
  const ground = house.levels[0]
  const room = [...(ground?.rooms ?? [])].sort((a, b) => roomSize(b).area - roomSize(a).area)[0]
  if (ground === undefined || room === undefined) return undefined
  const [x, y] = roomSize(room).centre
  return { level: ground.id, at: [x, y, 0] }
}

/** How far from what is already there; things under each other on one wall may be close. */
const space = (at: Point3, others: Device[]): number => Math.min(3, ...others.map((o) => Math.hypot(o.at[0] - at[0], o.at[1] - at[1], (o.at[2] - at[2]) * 0.6)))
const best = (options: { at: Point3; turn: number }[], others: Device[]): { at: Point3; turn: number } | undefined =>
  options.reduce<{ at: Point3; turn: number } | undefined>((a, b) => (a === undefined || space(b.at, others) > space(a.at, others) + 0.01 ? b : a), undefined)

function overhead(outline: Point2[], ceiling: number, others: Device[]): { at: Point3; turn: number } {
  const { centre: [x, y], width, depth } = roomSize({ outline })
  const steps: Point2[] = [[0, 0], [0.25, 0.2], [-0.25, -0.2], [0.25, -0.2], [-0.25, 0.2]]
  const options = steps.map(([a, b]): Point2 => [x + a * width, y + b * depth]).filter((p, i) => i === 0 || contains(outline, p)).map(([a, b]) => ({ at: [a, b, ceiling] as Point3, turn: 0 }))
  return best(options, others.filter((o) => isCeiling(o.kind))) ?? { at: [x, y, ceiling], turn: 0 }
}

/** Against a wall with its back to it, as far as possible from the rest; the longest wall first. */
function along(outline: Point2[], kind: Device['kind'], others: Device[]): { at: Point3; turn: number } {
  const z = heights[kind] ?? 0
  const depth = depths[kind] ?? 0.34
  const edges = outline.map((a, i) => {
    const b = outline[(i + 1) % outline.length] ?? a
    return { a, b, length: Math.hypot(b[0] - a[0], b[1] - a[1]) }
  }).filter((e) => e.length > 0.3).sort((p, q) => q.length - p.length)
  const options = edges.flatMap(({ a, b, length }) => {
    const [dx, dy] = [(b[0] - a[0]) / length, (b[1] - a[1]) / length]
    const middle: Point2 = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]
    const side = contains(outline, [middle[0] - dy * 0.05, middle[1] + dx * 0.05]) ? 1 : -1
    const [nx, ny] = [-dy * side, dx * side]
    const count = Math.max(1, Math.floor(length / 0.7))
    return Array.from({ length: count }, (_, i) => {
      const t = ((i + 0.5) / count) * length
      return { at: [a[0] + dx * t + nx * depth, a[1] + dy * t + ny * depth, z] as Point3, turn: Math.round((Math.atan2(nx, -ny) * 180) / Math.PI) }
    })
  })
  const [x, y] = roomSize({ outline }).centre
  return best(options, others) ?? { at: [x, y, z], turn: 0 }
}
