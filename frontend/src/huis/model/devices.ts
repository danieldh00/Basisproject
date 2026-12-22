import { z } from 'zod'

import type { Point3 } from './schema'

/**
 * The devices of the house (ADR 0080). Home Assistant tells which there are, in which area, and which entities belong to
 * them; `placeDevices` gives each a spot in the house.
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
  /** Name of the area in Home Assistant. */
  area: z.string().max(255).nullable(),
  /** Measured by the meter of this other device too. */
  within: id.optional(),
  entities: z
    .object({
      /** On or off, a climate entity, or the one state that says what it is doing. */
      state: entity,
      power: entity,
      /** Meter that only counts up, for the history. */
      energy: entity,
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
export type FoundDevice = z.infer<typeof device>
export interface Device extends FoundDevice {
  /** Empty when the device is not placed. */
  level: string
  room: string | undefined
  /** Middle of the underside; height above the floor of the level. */
  at: Point3
  turn: number
  /** False once the place is measured or confirmed. */
  estimated: boolean
  /** False when Home Assistant names an area this house does not have. */
  placed: boolean
}

const energy = z.object({
  /** Devices where the streams start, meet and turn. */
  meter: id,
  inverter: id.optional(),
  panels: id.optional(),
  /** Where "Niet gemeten" ends, in the house. */
  /** Watts, negative when feeding back. */
  power: entity,
  solarPower: entity.optional(),
  imported: entity.optional(),
  exported: entity.optional(),
  importCost: entity.optional(),
  exportCost: entity.optional(),
  solarEnergy: entity.optional(),
  gas: entity.optional(),
  gasCost: entity.optional(),
  water: entity.optional(),
})
/** `unmeasured`: where "Niet gemeten" ends, in the house. */
export type EnergyRoles = z.infer<typeof energy> & { unmeasured?: { level: string; at: Point3 } | undefined }

export const foundDevicesSchema = z.object({
  version: z.literal(1),
  energy: energy.optional(),
  weather: z.object({ entity, outdoor: entity.optional(), sun: entity.optional() }).optional(),
  persons: z.array(z.object({ name, entity })).max(10).default([]),
  devices: z.array(device).max(150),
})
export type FoundDevices = z.infer<typeof foundDevicesSchema>
export type HouseDevices = Omit<FoundDevices, 'devices' | 'energy'> & { devices: Device[]; energy?: EnergyRoles | undefined }

export type Filter = 'light' | 'climate' | 'security' | 'energy'
const filters: Record<DeviceKind, Filter> = {
  lamp: 'light', 'ceiling-lamp': 'light', 'outdoor-lamp': 'light', 'wall-switch': 'light', remote: 'light', plug: 'energy',
  thermostat: 'climate', motion: 'security', 'smoke-alarm': 'security', 'co-alarm': 'security',
  fridge: 'energy', freezer: 'energy', oven: 'energy', dishwasher: 'energy', washer: 'energy', boiler: 'energy', fryer: 'energy', server: 'energy',
  'grid-meter': 'energy', 'gas-meter': 'energy', 'water-meter': 'energy', inverter: 'energy', 'solar-panels': 'energy',
}
export const filterOf = (d: Device): Filter => filters[d.kind]
export const isCeiling = (kind: DeviceKind): boolean => kind === 'ceiling-lamp' || kind === 'smoke-alarm'
/** Hangs outside: seen with the closed house, not with an open floor. */
export const isOutdoors = (d: Device): boolean => d.kind === 'outdoor-lamp'
export const filterNames: Record<Filter, string> = { light: 'Licht', climate: 'Klimaat', security: 'Veiligheid', energy: 'Energie' }
