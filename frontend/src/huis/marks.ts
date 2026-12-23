import type { HouseContext } from './context'
import { filterOf, isOutdoors, type Filter } from './model/devices'
import type { FlowView } from './model/flow'
import { degrees, watts, type DeviceNow } from './model/live'
import { roomSize } from './model/rooms'
import type { HouseModel } from './model/schema'

/** The small texts in the 3D picture, most important first: when two touch, the later one gives way. */
export interface Mark {
  /** The same ids as the scene: `room:hal`, `device:lamp`, `stream:solar`. */
  id: string
  name: string
  detail: string | null
  tone: 'room' | 'device' | 'warning' | 'solar' | 'grid' | 'stream'
  /** Unavailable: shown pale. */
  off: boolean
}

export function marks(model: HouseModel, context: HouseContext | null, view: FlowView, filter: Filter | null, flowing: string[], editing = false, cut = false): Mark[] {
  const level = view.level === null ? undefined : model.levels[view.level]
  const result: Mark[] = []
  const devices = context?.file.devices ?? []
  const states = context?.data.devices.value ?? new Map<string, DeviceNow>()
  const energy = context?.data.energy.value
  const listed = new Set<string>()

  for (const d of devices) {
    const state = states.get(d.id)
    const warned = (state?.warnings.length ?? 0) > 0
    const here = level === undefined ? isOutdoors(d) : d.level === level.id && !isOutdoors(d)
    const picked = filter !== null && filterOf(d) === filter
    const inRoom = view.room !== null && d.room === view.room
    // No room leads to a lamp in the garden, so the closed house names it.
    const garden = level === undefined && !cut && !view.energy
    if (!d.placed || !here || (d.hidden && !editing) || (!editing && !warned && !picked && !inRoom && !garden) || (view.room !== null && !inRoom)) continue
    listed.add(d.id)
    if (editing) {
      result.push({ id: `device:${d.id}`, name: d.name, detail: d.hidden ? 'Verborgen' : null, tone: 'device', off: d.hidden })
      continue
    }
    result.push({ id: `device:${d.id}`, name: d.name, detail: context?.data.control.busy(d.id) === true ? 'Bezig…' : warned ? (state?.warnings[0] ?? null) : (state?.text ?? null), tone: warned ? 'warning' : 'device', off: state?.condition === 'unknown' })
  }
  result.sort((a, b) => Number(b.tone === 'warning') - Number(a.tone === 'warning'))

  if (!editing && view.energy && view.room === null && energy !== undefined) {
    const text = (n: number | null): string | null => (n === null ? null : watts(Math.abs(n)))
    for (const id of flowing) {
      if (id === 'grid') result.push({ id: 'stream:grid', name: (energy.grid ?? 0) < 0 ? 'Naar het net' : 'Net', detail: text(energy.grid), tone: 'grid', off: false })
      else if (id === 'solar') result.push({ id: 'stream:solar', name: 'Zon', detail: text(energy.solar), tone: 'solar', off: false })
      else if (id === 'unmeasured') result.push({ id: 'stream:unmeasured', name: 'Niet gemeten', detail: text(energy.unmeasured), tone: 'stream', off: false })
      else if (!listed.has(id)) {
        const device = devices.find((d) => d.id === id)
        result.push({ id: `device:${id}`, name: device?.name ?? id, detail: text(states.get(id)?.power ?? null), tone: 'device', off: false })
      }
    }
  }
  // Largest room first: when labels touch, the smaller room gives way.
  for (const r of [...(cut ? model.levels.flatMap((l) => l.rooms) : (level?.rooms ?? []))].sort((a, b) => roomSize(b).area - roomSize(a).area)) {
    if (r.id === view.room) continue
    const now = context?.data.rooms.value.get(r.id)
    const facts = [now?.temperature == null ? null : degrees(now.temperature), now?.power == null ? null : watts(now.power)].filter((q) => q !== null)
    result.push({ id: `room:${r.id}`, name: r.name, detail: view.room !== null || facts.length === 0 ? null : facts.join(' · '), tone: 'room', off: false })
  }
  return result
}

/** The names for someone who walks through the house: every device; the scene shows the ones within reach. */
export function nearby(context: HouseContext | null): Mark[] {
  if (context === null) return []
  const { data, file } = context
  return file.devices.filter((d) => d.placed && !d.hidden).map((d) => {
    const state = data.devices.value.get(d.id)
    const warning = state?.warnings[0]
    const detail = data.control.busy(d.id) ? 'Bezig…' : data.control.problem(d.id) !== null ? 'Niet gelukt' : (warning ?? state?.text ?? null)
    return { id: `device:${d.id}`, name: d.name, detail, tone: warning === undefined ? 'device' : 'warning', off: state?.condition === 'unknown' }
  })
}
