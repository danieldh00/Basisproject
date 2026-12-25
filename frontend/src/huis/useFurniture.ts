import { computed, ref, shallowRef, watch, type ComputedRef, type Ref, type ShallowRef } from 'vue'

import type { HouseContext } from './context'
import type { Proposal } from './model/furnish'
import { along, followers, isMoved, itemOf, plainTurn, settled, standing, troubleOf, type FurnishedRoom, type Pose, type Standing, type Trouble } from './model/furniture'
import type { Layout, Placing } from './model/layout'
import type { Furniture } from './model/lifelike'
import { propose } from './model/propose'
import type { Edit } from './useEditing'

export interface Furnishing {
  /** The rooms with furniture that can be moved, as the scene has them. */
  rooms: ShallowRef<FurnishedRoom[]>
  /** The one on the open floor. */
  room: ComputedRef<FurnishedRoom | null>
  all: ComputedRef<Standing[]>
  chosen: ComputedRef<Standing | null>
  trouble: ComputedRef<Trouble | null>
  /** Pieces that can stand in for the chosen one. */
  others: ComputedRef<Furniture[]>
  /** Something stands otherwise than in the real room. */
  changed: ComputedRef<boolean>
  /** The real room was put back, but the trial can still be taken up again. */
  paused: ComputedRef<boolean>
  /** Puts the room back as it really is, or the trial of before. Saved like any other change, so it stays that way. */
  look: (trial: boolean) => void
  /** The furniture is being arranged, not the devices. */
  on: Readonly<Ref<boolean>>
  arrange: (on: boolean) => void
  /** Chairs go where their table goes. */
  together: Readonly<Ref<boolean>>
  join: (together: boolean) => void
  layout: ComputedRef<Layout>
  /** Null while they are worked out. */
  proposals: ShallowRef<Proposal[] | null>
  /** The proposal that is in the room now. */
  tried: ComputedRef<string | null>
  put: (id: string, pose: Pose) => void
  slide: (dx: number, dy: number) => void
  turn: (degrees: number) => void
  swap: (id: string) => void
  present: (id: string, there: boolean) => void
  attempt: (proposal: Proposal) => void
  /** Back to the room as it really is. */
  clear: () => void
}

const same = (a: Pose, b: Pose): boolean => Math.hypot(a.at[0] - b.at[0], a.at[1] - b.at[1]) < 0.006 && Math.abs(plainTurn(a.turn - b.turn)) < 0.6

/** Moving furniture (ADR 0102): tried out in the picture and kept next to the places of the devices, never in the room file. */
export function useFurniture(context: () => HouseContext | null, open: () => number | null, edit: Edit): Furnishing {
  const rooms = shallowRef<FurnishedRoom[]>([])
  /** The trial that made way for the real room; only as long as this page is open. */
  const kept = shallowRef<{ level: string; list: Standing[] } | null>(null)
  const on = ref(false)
  const together = ref(true)
  const proposals = shallowRef<Proposal[] | null>(null)
  const saved = computed(() => context()?.arrange.layout.value ?? {})
  const room = computed(() => {
    const level = context()?.model.levels[open() ?? -1]?.id
    return rooms.value.find((r) => r.level === level) ?? null
  })
  const all = computed(() => standing(room.value?.pieces ?? [], saved.value))
  const chosen = computed(() => all.value.find((s) => `piece:${s.piece.id}` === edit.chosen.value) ?? null)
  const changed = computed(() => all.value.some(isMoved))
  const paused = computed(() => !changed.value && kept.value !== null && kept.value.level === room.value?.level)
  const real = (): Standing[] => all.value.map(({ piece }) => ({ piece, pose: piece, there: !piece.spare }))

  function placing({ piece, pose, there }: Standing): Placing {
    return {
      ...(same(pose, piece) ? {} : { spot: { level: room.value?.level ?? '', at: [Math.round(pose.at[0] * 100) / 100, Math.round(pose.at[1] * 100) / 100, 0], turn: Math.round(plainTurn(pose.turn)) } }),
      ...(there || piece.spare ? {} : { hidden: true }),
      ...(there && piece.spare ? { shown: true } : {}),
    }
  }
  function save(list: Standing[]): void {
    kept.value = null
    const now = saved.value
    context()?.arrange.saveAll(list.map((s): [string, Placing] => [itemOf(s.piece.id), placing(s)]).filter(([item, p]) => JSON.stringify(p) !== JSON.stringify(now[item] ?? {})))
  }
  function put(id: string, pose: Pose): void {
    const one = all.value.find((s) => s.piece.id === id)
    if (one === undefined) return
    const next = settled(one.piece, pose, room.value?.plan)
    const rest = together.value ? followers(one, all.value).map((f) => ({ ...f, pose: along(one.pose, next, f.pose) })) : []
    save([{ ...one, pose: next }, ...rest])
  }

  // What is in the room decides what can be proposed; where it stands does not.
  const question = computed(() => (on.value && room.value !== null ? `${room.value.level} ${all.value.filter((s) => s.there).map((s) => s.piece.id).join()}` : null))
  watch(question, async (asked) => {
    proposals.value = null
    if (asked === null) return
    const answer = await propose({ all: all.value, plan: room.value?.plan }).catch((): Proposal[] => [])
    if (question.value === asked) proposals.value = answer
  })

  return {
    rooms,
    room,
    all,
    chosen,
    changed,
    paused,
    look: (next) => {
      if (next) {
        if (paused.value && kept.value !== null) save(kept.value.list)
        return
      }
      if (room.value === null || !changed.value) return
      const list = all.value
      edit.choose(null)
      save(real())
      kept.value = { level: room.value.level, list }
    },
    on,
    arrange: (next) => {
      edit.choose(null)
      on.value = next
    },
    together,
    join: (next) => {
      together.value = next
    },
    proposals,
    trouble: computed(() => (chosen.value === null ? null : troubleOf(chosen.value, all.value, room.value?.plan))),
    others: computed(() => {
      const one = chosen.value?.piece
      return one?.swap === undefined ? [] : all.value.filter((s) => !s.there && s.piece.swap === one.swap).map((s) => s.piece)
    }),
    layout: saved,
    tried: computed(() => proposals.value?.find((p) => all.value.every((s) => {
      const pose = p.poses.get(s.piece.id)
      return pose === undefined || same(pose, s.pose)
    }))?.id ?? null),
    put,
    slide: (dx, dy) => {
      const one = chosen.value
      if (one !== null) put(one.piece.id, { at: [one.pose.at[0] + dx, one.pose.at[1] + dy], turn: one.pose.turn })
    },
    turn: (degrees) => {
      const one = chosen.value
      if (one !== null) put(one.piece.id, { at: one.pose.at, turn: one.pose.turn + degrees })
    },
    swap: (id) => {
      const [one, other] = [chosen.value, all.value.find((s) => s.piece.id === id)]
      if (one === null || other === undefined) return
      save([{ ...one, there: false }, { ...other, there: true, pose: one.pose }])
      edit.choose(`piece:${id}`)
    },
    present: (id, there) => {
      const one = all.value.find((s) => s.piece.id === id)
      if (one === undefined) return
      save([{ ...one, there }])
      edit.choose(there ? `piece:${id}` : null)
    },
    attempt: (proposal) => {
      save(all.value.flatMap((s) => {
        const pose = proposal.poses.get(s.piece.id)
        return pose === undefined ? [] : [{ ...s, pose }]
      }))
    },
    clear: () => {
      save(real())
    },
  }
}
