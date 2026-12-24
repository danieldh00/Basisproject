import type { Device, DeviceKind } from './devices'
import { consumes, counts, type DeviceNow } from './live'

/** What the overview of the house names (ADR 0101). Pure, so every rule about what counts can be tested. */
export interface Overview {
  /** What needs attention, danger first; null when that is not known, as for a past moment. */
  alerts: Device[] | null
  lamps: Device[]
  /** What else is on: the largest user first, then what has no meter. */
  others: Device[]
  /** Watts of everything that is not in `others`; null when the use of the house is not known. */
  rest: number | null
  /** Lamps without contact. That is no fault: a smart lamp behind an ordinary switch is gone whenever the switch is off. */
  silent: Device[]
}

/** Below this nothing stands out: a charger or a router is always on. */
const NOTABLE_WATTS = 50
const lampKinds: DeviceKind[] = ['lamp', 'ceiling-lamp', 'outdoor-lamp', 'wall-switch']
const alarms: DeviceKind[] = ['smoke-alarm', 'co-alarm']
/** On day and night, so that they are on is no news. */
const always: DeviceKind[] = ['fridge', 'freezer', 'server']
/** Without a meter; `on` then says enough. */
const switched: DeviceKind[] = ['plug', 'fryer', 'thermostat', 'oven', 'dishwasher', 'washer', 'boiler']

const isLamp = (d: Device): boolean => lampKinds.includes(d.kind) || d.lights === true
const inDanger = (d: Device, state: DeviceNow): boolean => alarms.includes(d.kind) && state.condition === 'on'

/** `present`: the values are live. Batteries and faults of the past are not kept, so then nothing is said about them. */
export function overviewOf(devices: Device[], now: Map<string, DeviceNow>, use: number | null, present: boolean): Overview {
  const known = devices.flatMap((d) => {
    const state = now.get(d.id)
    return state === undefined ? [] : [{ d, state }]
  })
  const watts = (id: string): number => now.get(id)?.power ?? 0
  const on = known.filter(({ state }) => state.condition === 'on').map(({ d }) => d)
  const users = known.filter(({ d, state }) => consumes(d) && !isLamp(d) && !always.includes(d.kind) && (state.power ?? 0) >= NOTABLE_WATTS).map(({ d }) => d)
  const unmetered = on.filter((d) => !isLamp(d) && switched.includes(d.kind) && d.entities.power === undefined)
  const danger = ({ d, state }: (typeof known)[number]): number => (inDanger(d, state) ? 1 : 0)
  return {
    // Smoke or carbon monoxide never waits behind an empty battery.
    alerts: present ? known.filter(({ state }) => state.warnings.length > 0).sort((a, b) => danger(b) - danger(a)).map(({ d }) => d) : null,
    lamps: on.filter(isLamp),
    others: [...users.sort((a, b) => watts(b.id) - watts(a.id)), ...unmetered],
    rest: use === null ? null : Math.max(0, use - users.filter(counts).reduce((sum, d) => sum + watts(d.id), 0)),
    silent: present ? known.filter(({ d, state }) => isLamp(d) && state.condition === 'unknown').map(({ d }) => d) : [],
  }
}

export interface OverviewLine {
  text: string
  tone: 'warning' | 'calm' | 'plain'
}

/** The one line under the title. Null when there is nothing to say, or nothing is known. */
export function lineOf({ alerts, lamps, others }: Overview, now: Map<string, DeviceNow>): OverviewLine | null {
  if (![...now.values()].some((state) => state.condition !== 'unknown')) return null
  const count = lamps.length + others.length
  const on = `${count === 0 ? 'niets' : count === 1 ? '1 ding' : `${String(count)} dingen`} aan`
  if (alerts === null) return count === 0 ? null : { text: on, tone: 'plain' }
  const [first] = alerts
  if (first === undefined) return { text: `Niets om op te letten · ${on}`, tone: 'calm' }
  const state = now.get(first.id)
  // Danger is said in words, never as a number.
  if (state !== undefined && inDanger(first, state)) return { text: `${first.name}: ${(state.warnings[0] ?? '').toLowerCase()}`, tone: 'warning' }
  return { text: `${alerts.length === 1 ? '1 aandachtspunt' : `${String(alerts.length)} aandachtspunten`} · ${on}`, tone: 'warning' }
}
