import { z } from 'zod'

import { point3 } from './schema'

/**
 * The device file (ADR 0079): which device stands where, and which entities of Home Assistant belong to it. Separate
 * from the house file, so a device can move without touching the house. A real file is private, like the house file.
 */
const id = z.string().regex(/^[a-z0-9-]{1,40}$/)
const name = z.string().min(1).max(60)
const entity = z.string().regex(/^(sensor|binary_sensor|switch|light|climate|person|weather|sun)\.[a-z0-9_]{1,200}$/)

export const deviceKinds = [
  'lamp', 'ceiling-lamp', 'outdoor-lamp', 'wall-switch', 'plug', 'remote', 'thermostat', 'motion', 'smoke-alarm', 'co-alarm',
  'fridge', 'freezer', 'oven', 'dishwasher', 'washer', 'boiler', 'fryer', 'server', 'grid-meter', 'gas-meter', 'water-meter', 'inverter', 'solar-panels',
] as const
export type DeviceKind = (typeof deviceKinds)[number]

const device = z.object({
  id,
  name,
  kind: z.enum(deviceKinds),
  level: id,
  room: id.optional(),
  /** Middle of the underside; height above the floor of the level. */
  at: point3,
  turn: z.number().min(-360).max(360).default(0),
  /** False once the place is measured or confirmed. */
  estimated: z.boolean().default(true),
  entities: z
    .object({
      /** On or off, a climate entity, or the one state that says what it is doing. */
      state: entity,
      power: entity,
      /** Meter that only counts up, for the history. */
      energy: entity,
      today: entity,
      temperature: entity,
      illuminance: entity,
      battery: entity,
      /** On when the device reports a fault, or danger for an alarm. */
      alarm: entity,
      fault: entity,
      batteryLow: entity,
      online: entity,
      progress: entity,
      finish: entity,
      value: entity,
    })
    .partial(),
})
export type Device = z.infer<typeof device>

const energy = z.object({
  /** Devices where the streams start, meet and turn. */
  meter: id,
  inverter: id.optional(),
  panels: id.optional(),
  /** Where "Niet gemeten" ends, in the house. */
  unmeasured: z.object({ level: id, at: point3 }).optional(),
  /** Watts, negative when feeding back. */
  power: entity,
  solarPower: entity.optional(),
  importedToday: entity.optional(),
  exportedToday: entity.optional(),
  solarToday: entity.optional(),
  gasToday: entity.optional(),
  costToday: entity.optional(),
  earnedToday: entity.optional(),
  gasCostToday: entity.optional(),
  imported: entity.optional(),
  exported: entity.optional(),
  importCost: entity.optional(),
  exportCost: entity.optional(),
  solarEnergy: entity.optional(),
  gas: entity.optional(),
  gasCost: entity.optional(),
  water: entity.optional(),
})
export type EnergyRoles = z.infer<typeof energy>

export const houseDevicesSchema = z.object({
  version: z.literal(1),
  energy: energy.optional(),
  weather: z.object({ entity, outdoor: entity.optional(), sun: entity.optional() }).optional(),
  persons: z.array(z.object({ name, entity })).max(10).default([]),
  devices: z.array(device).max(150),
})
export type HouseDevices = z.infer<typeof houseDevicesSchema>

export type Filter = 'light' | 'climate' | 'security' | 'energy'
const filters: Record<DeviceKind, Filter> = {
  lamp: 'light', 'ceiling-lamp': 'light', 'outdoor-lamp': 'light', 'wall-switch': 'light', remote: 'light', plug: 'energy',
  thermostat: 'climate', motion: 'security', 'smoke-alarm': 'security', 'co-alarm': 'security',
  fridge: 'energy', freezer: 'energy', oven: 'energy', dishwasher: 'energy', washer: 'energy', boiler: 'energy', fryer: 'energy', server: 'energy',
  'grid-meter': 'energy', 'gas-meter': 'energy', 'water-meter': 'energy', inverter: 'energy', 'solar-panels': 'energy',
}
export const filterOf = (d: Device): Filter => filters[d.kind]
/** Hangs outside: seen with the closed house, not with an open floor. */
export const isOutdoors = (d: Device): boolean => d.kind === 'outdoor-lamp'
export const filterNames: Record<Filter, string> = { light: 'Licht', climate: 'Klimaat', security: 'Veiligheid', energy: 'Energie' }
