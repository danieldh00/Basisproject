import type { Device } from './devices'
import { consumes, watts, type DeviceNow } from './live'

export interface Fact {
  /** The device to fly to, or `lights` for the list of lamps. */
  id: string
  text: string
  warning: boolean
}

/** Below this nothing stands out: a charger or a router is always on. */
const NOTABLE_WATTS = 50
const lamps = ['lamp', 'ceiling-lamp', 'outdoor-lamp']
const alarms = ['smoke-alarm', 'co-alarm']

/** The one line of the overview, most important first. Nothing to report gives no line. */
export function summary(devices: Device[], now: Map<string, DeviceNow>): Fact[] {
  const known = devices.flatMap((d) => {
    const state = now.get(d.id)
    return state === undefined ? [] : [{ d, state }]
  })
  const facts: Fact[] = []
  // Smoke or carbon monoxide never waits behind an empty battery.
  const danger = ({ d, state }: (typeof known)[number]): number => (alarms.includes(d.kind) && state.condition === 'on' ? 1 : 0)
  const troubled = known.filter(({ state }) => state.warnings.length > 0).sort((a, b) => danger(b) - danger(a))
  for (const { d, state } of troubled.slice(0, 2)) facts.push({ id: d.id, text: `${d.name}: ${(state.warnings[0] ?? '').replace(/ \(.*\)$/, '').toLowerCase()}`, warning: true })

  const most = known.filter(({ d, state }) => consumes(d) && (state.power ?? 0) >= NOTABLE_WATTS).sort((a, b) => (b.state.power ?? 0) - (a.state.power ?? 0))[0]
  if (most !== undefined && !facts.some((f) => f.id === most.d.id)) facts.push({ id: most.d.id, text: `${most.d.name} ${watts(most.state.power ?? 0)}`, warning: false })

  const on = known.filter(({ d, state }) => state.condition === 'on' && lamps.includes(d.kind))
  const [only] = on
  if (only !== undefined) facts.push(on.length === 1 ? { id: only.d.id, text: `${only.d.name} aan`, warning: false } : { id: 'lights', text: `${String(on.length)} lampen aan`, warning: false })
  return facts
}
