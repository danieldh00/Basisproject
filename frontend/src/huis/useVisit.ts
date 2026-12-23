import { computed, ref, watch, type ComputedRef, type Ref } from 'vue'

import type { HouseContext } from './context'
import { isOutdoors, type Filter } from './model/devices'
import type { HouseModel } from './model/schema'
import type { HouseView } from './scene/view'
import type { Edit } from './useEditing'
import type { Panels } from './usePanels'

/** Where the visitor is, as plain values. */
export interface Place {
  level: Ref<number | null>
  room: Ref<string | null>
  /** The house cut through, seen from the left or the right. */
  cut: Ref<-1 | 1 | null>
  side: Ref<'back' | 'front'>
  /** The energy view: the house is see-through. */
  energy: Ref<boolean>
  filter: Ref<Filter | null>
}
export interface Visit {
  /** What the scene has to show. */
  view: ComputedRef<HouseView>
  isOpen: (id: string) => boolean
  goTo: (level: number | null) => void
  toggleCut: () => void
  otherSide: () => void
  turnRound: () => void
  openRoom: (level: number, id: string) => void
  openDevice: (id: string) => void
  /** What the line with facts leads to. */
  openFact: (id: string) => void
  look: (id: string) => void
  startEditing: () => void
  /** A tap in the picture. */
  tap: (id: string | null) => void
  /** A tap on a name, or on nothing. */
  pick: (id: string | null) => void
  close: (id: string) => void
  back: () => void
}
export const newPlace = (): Place => ({ level: ref(null), room: ref(null), cut: ref(null), side: ref('back'), energy: ref(false), filter: ref(null) })

/**
 * Walking through the house: from outside to a level, a room or a device, with the panels that belong to it.
 * `stay`: the camera must not move for this device. `makeRoom`: a panel is about to take space at the edge.
 */
export function useVisit(place: Place, model: () => HouseModel, context: () => HouseContext | null, panels: Panels, edit: Edit, act: { stay: (id: string) => void; makeRoom: () => void }): Visit {
  const { level, room, cut, side, energy, filter } = place
  /** The device the camera went to, as long as its panel is open. */
  const near = ref<string | null>(null)
  const { makeRoom } = act

  const isOpen = (id: string): boolean => (edit.on.value ? edit.chosen.value === id : false) || panels.open.value.includes(id)
  const levelOf = (id: string): number => Math.max(0, model().levels.findIndex((l) => l.rooms.some((r) => r.id === id)))
  /** Panels next to an object of another view only stay when they are pinned. */
  function leave(keep: string | null = null): void {
    for (const id of panels.open.value) if (id.includes(':') && id !== keep && !panels.pinned(id)) panels.hide(id)
  }
  function goTo(next: number | null): void {
    leave()
    cut.value = null
    level.value = next
    room.value = null
  }
  function toggleCut(): void {
    leave()
    level.value = null
    room.value = null
    cut.value = cut.value === null ? -1 : null
  }
  function otherSide(): void {
    cut.value = cut.value === -1 ? 1 : -1
  }
  function turnRound(): void {
    side.value = side.value === 'back' ? 'front' : 'back'
  }
  function openRoom(at: number, id: string): void {
    cut.value = null
    level.value = at
    room.value = id
    makeRoom()
    panels.show(`room:${id}`)
  }
  function openDevice(id: string): void {
    const device = context()?.file.devices.find((d) => d.id === id)
    if (device === undefined) return
    const at = model().levels.findIndex((l) => l.id === device.level)
    const inside = model().levels[at]?.rooms.some((r) => r.id === device.room) ?? false
    // In the energy view of the whole house the picture stays: the stream is what was tapped.
    if (cut.value !== null) cut.value = null
    if (device.placed && !(energy.value && level.value === null)) {
      level.value = isOutdoors(device) || at < 0 ? null : at
      room.value = inside ? (device.room ?? null) : null
    }
    makeRoom()
    panels.show(`device:${id}`)
    near.value = device.placed && level.value !== null ? id : null
  }
  function openFact(id: string): void {
    if (id !== 'lights') {
      openDevice(id)
      return
    }
    filter.value = 'light'
    panels.show('list')
  }
  /** A device tapped in the picture: its panel opens and the picture stays as it is. */
  function openHere(id: string): void {
    near.value = null
    act.stay(id)
    makeRoom()
    panels.show(`device:${id}`)
  }
  /** Shows where a device is, without its panel. */
  function look(id: string): void {
    const device = context()?.file.devices.find((d) => d.id === id)
    if (device === undefined) return
    edit.choose(`device:${id}`)
    const at = model().levels.findIndex((l) => l.id === device.level)
    const next = isOutdoors(device) || at < 0 ? null : at
    if (next !== level.value) goTo(next)
  }
  function startEditing(): void {
    cut.value = null
    for (const id of panels.open.value) if (id.includes(':')) panels.hide(id)
    room.value = null
    filter.value = null
    edit.start()
    panels.show('place')
  }
  // Closing the panel, in whatever way, ends the edit mode.
  watch(() => panels.open.value.includes('place'), (there) => {
    if (!there) edit.stop()
  })
  /** A lamp in the picture: the first tap opens its panel, the next ones switch it. */
  function tap(id: string | null): void {
    const device = id?.startsWith('device:') === true ? id.slice(7) : null
    const control = context()?.data.control
    if (!edit.on.value && device !== null && control !== undefined && isOpen(id ?? '') && control.enabled.value) {
      const ability = control.ability(device)
      if (ability !== null && ability.on !== null && !ability.confirm && ability.ready) {
        if (!control.busy(device)) void control.send({ device, action: 'power', value: !ability.on })
        return
      }
    }
    pick(id)
  }
  function pick(id: string | null): void {
    if (edit.on.value) {
      if (id === null || !id.startsWith('room:')) edit.choose(id)
      else room.value = id.slice(5)
      return
    }
    if (id === null) {
      leave()
      room.value = null
      return
    }
    const [kind, object = ''] = id.split(':')
    if (panels.open.value.includes(id) && !panels.pinned(id)) close(id)
    else if (kind === 'device') openHere(object)
    else if (kind === 'room') openRoom(level.value ?? levelOf(object), object)
    else if (context()?.file.devices.some((d) => d.id === object)) openHere(object)
    else panels.show(id)
  }
  function close(id: string): void {
    panels.hide(id)
    if (id === `room:${room.value ?? ''}`) room.value = null
  }
  function back(): void {
    if (edit.chosen.value !== null) {
      edit.choose(null)
      return
    }
    if (panels.back()) return
    if (room.value !== null) room.value = null
    else {
      cut.value = null
      level.value = null
    }
  }

  const device = computed(() => (near.value !== null && isOpen(`device:${near.value}`) ? near.value : null))
  const view = computed<HouseView>(() => ({ level: level.value, room: room.value, cut: cut.value, device: device.value }))
  return { view, isOpen, goTo, toggleCut, otherSide, turnRound, openRoom, openDevice, openFact, look, startEditing, tap, pick, close, back }
}
