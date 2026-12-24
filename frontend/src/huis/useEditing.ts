import { computed, ref, type ComputedRef, type Ref } from 'vue'

import type { HouseContext } from './context'
import { roomAt, roundTo, snap } from './model/arrange'
import { isCeiling, isOutdoors, type Device } from './model/devices'
import type { Placing } from './model/layout'
import { heights } from './model/place'
import { roomSize } from './model/rooms'
import { routes, type Route } from './model/routes'
import type { Point3 } from './model/schema'
import type { Editing, Move } from './scene/view'

export interface Edit {
  on: Ref<boolean>
  /** `device:lamp`, `stream:solar` or `piece:sofa`, the same ids as in the picture. */
  chosen: Ref<string | null>
  device: ComputedRef<Device | null>
  route: ComputedRef<Route | null>
  /** The streams with corners to drag. */
  routes: ComputedRef<Route[]>
  scene: ComputedRef<Pick<Editing, 'on' | 'device' | 'stream' | 'piece'>>
  start: () => void
  stop: () => void
  choose: (id: string | null) => void
  moved: (move: Exclude<Move, { kind: 'piece' }>) => void
  /** Metres in the directions of the house. */
  slide: (dx: number, dy: number, dz: number) => void
  height: (z: number) => void
  turn: (degrees: number) => void
  toLevel: (id: string) => void
  /** Gives a device without a room a spot in the middle of the open one. */
  putHere: (id: string) => void
  hide: (hidden: boolean) => void
  show: (id: string, shown: boolean) => void
  /** Back to the automatic spot or course. */
  reset: () => void
  /** Has a spot or course given by hand. */
  own: ComputedRef<boolean>
}

/** The edit mode (ADR 0081): what is chosen, and what a drag or a button does to its place. */
export function useEditing(context: () => HouseContext | null, open: () => { level: number | null; room: string | null }): Edit {
  const on = ref(false)
  const chosen = ref<string | null>(null)
  const file = computed(() => context()?.file ?? null)
  const part = (kind: string): string | null => (chosen.value?.startsWith(`${kind}:`) === true ? chosen.value.slice(kind.length + 1) : null)
  const find = (id: string | null): Device | null => file.value?.devices.find((d) => d.id === id) ?? null
  const device = computed(() => find(part('device')))
  const all = computed(() => {
    const now = context()
    return now === null ? [] : routes(now.model, now.file).filter((r) => !r.id.startsWith('roof-'))
  })
  const route = computed(() => all.value.find((r) => r.id === part('stream')) ?? null)
  const placingOf = (item: string): Placing => context()?.arrange.layout.value[item] ?? {}
  /** Keeps the other choices for this item; undefined takes one away. */
  function change(item: string, patch: { [K in keyof Placing]?: Placing[K] | undefined }): void {
    context()?.arrange.save(item, Object.fromEntries(Object.entries<unknown>({ ...placingOf(item), ...patch }).filter(([, v]) => v !== undefined)))
  }

  function put(d: Device, level: string, at: Point3, turn: number): void {
    const now = context()
    if (now === null) return
    const ground = now.model.outside.ground
    const within = (value: number, [low, high]: [number, number]): number => roundTo(Math.min(high, Math.max(low, value)), 0.01)
    const spot: Point3 = [within(at[0], ground.x), within(at[1], ground.y), within(at[2], [-3, 12])]
    const room = isOutdoors(d) ? undefined : roomAt(now.model, level, spot)
    const old = placingOf(d.id)
    // The corners of its stream lie on the floor of the old level.
    const course = level === d.level ? old.route : undefined
    change(d.id, { route: course, spot: { level, ...(room === undefined ? {} : { room }), at: spot, turn: ((((turn + 180) % 360) + 360) % 360) - 180 } })
  }
  const edit = (to: (d: Device) => { level?: string; at?: Point3; turn?: number }): void => {
    const d = device.value
    if (d === null) return
    const next = to(d)
    put(d, next.level ?? d.level, next.at ?? d.at, next.turn ?? d.turn)
  }

  return {
    on,
    chosen,
    device,
    route,
    routes: all,
    scene: computed(() => ({ on: on.value, device: part('device'), stream: part('stream'), piece: part('piece') })),
    start: () => {
      on.value = true
      chosen.value = null
    },
    stop: () => {
      on.value = false
      chosen.value = null
    },
    choose: (id) => {
      chosen.value = id
    },
    moved: (move) => {
      if (move.kind === 'device') {
        const d = find(move.id)
        if (d !== null) put(d, d.level, move.at, move.turn)
      } else if (move.kind === 'route') {
        change(move.id, { route: move.points.map(([x, y, z]): Point3 => [roundTo(x, 0.01), roundTo(y, 0.01), roundTo(z, 0.001)]).slice(0, 16) })
      } else {
        const end = file.value?.energy?.unmeasured
        if (end !== undefined) change('unmeasured', { spot: { level: end.level, at: [roundTo(move.at[0], 0.01), roundTo(move.at[1], 0.01), end.at[2]], turn: 0 } })
      }
    },
    slide: (dx, dy, dz) => {
      edit((d) => ({ at: [d.at[0] + dx, d.at[1] + dy, d.at[2] + dz] }))
    },
    height: (z) => {
      edit((d) => ({ at: [d.at[0], d.at[1], z] }))
    },
    turn: (degrees) => {
      edit((d) => ({ turn: d.turn + degrees }))
    },
    toLevel: (id) => {
      const house = context()?.model
      edit((d) => {
        const [from, to] = [house?.levels.find((l) => l.id === d.level), house?.levels.find((l) => l.id === id)]
        // What hangs on a ceiling hangs on the next one too.
        const z = isCeiling(d.kind) && from !== undefined && to !== undefined ? d.at[2] - from.ceiling + to.ceiling : d.at[2]
        return { level: id, at: [d.at[0], d.at[1], z] }
      })
    },
    putHere: (id) => {
      const [d, house, now] = [find(id), context()?.model, open()]
      const level = house?.levels[now.level ?? 0]
      if (d === null || house === undefined || level === undefined) return
      const room = level.rooms.find((r) => r.id === now.room) ?? [...level.rooms].sort((a, b) => roomSize(b).area - roomSize(a).area)[0]
      if (room === undefined) return
      const [x, y] = roomSize(room).centre
      const at: Point3 = [x, y, isCeiling(d.kind) ? level.ceiling : (heights[d.kind] ?? 0)]
      put(d, level.id, snap(house, { ...d, level: level.id }, at).at, 0)
      chosen.value = `device:${id}`
    },
    hide: (hidden) => {
      if (device.value !== null) change(device.value.id, { hidden: hidden || undefined })
    },
    show: (id, shown) => {
      change(id, { shown: shown || undefined })
    },
    reset: () => {
      if (device.value !== null) change(device.value.id, { spot: undefined, route: undefined })
      else if (route.value !== null) change(route.value.id, { route: undefined, ...(route.value.id === 'unmeasured' ? { spot: undefined } : {}) })
    },
    own: computed(() => {
      const item = device.value?.id ?? route.value?.id
      const placing = item === undefined ? {} : placingOf(item)
      return placing.route !== undefined || placing.spot !== undefined
    }),
  }
}
