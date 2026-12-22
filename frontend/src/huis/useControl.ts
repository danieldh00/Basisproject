import { computed, reactive, ref, watch, type ComputedRef, type Ref } from 'vue'

import { ApiError } from '@/api/errors'
import { houseErrorLabel, type HouseCommand, type HouseStates } from '@/api/house'

import { abilityOf, type Ability, type Action, type Wish } from './model/control'
import type { HouseDevices } from './model/devices'

export interface HouseControl {
  /** What the device can do; null when it has no controls, or while the page shows another moment. */
  ability: (id: string) => Ability | null
  /** Controls work: the values are live and the page shows the present. */
  enabled: ComputedRef<boolean>
  /** A command for this device is on its way and Home Assistant has not confirmed it yet. */
  busy: (id: string) => boolean
  /** What was asked, until it is confirmed or fails. */
  wished: (id: string, action: Action) => Wish['value'] | undefined
  problem: (id: string) => string | null
  send: (wish: Wish) => Promise<void>
}

interface Sent { wish: Wish; id: string | null; at: number; turn: number }
/** Longer than the server waits, so its own answer normally comes first. */
const GIVE_UP_MS = 30_000
const labels: Record<string, string> = {
  expired: 'Home Assistant reageerde niet op tijd. Er is niets geschakeld.',
  not_confirmed: 'De opdracht is verstuurd, maar Home Assistant bevestigt de nieuwe stand niet. Kijk of het apparaat reageert.',
}

/**
 * Sends commands and follows them (ADR 0081). The page keeps showing the old state until Home Assistant reports the new
 * one; what the user asked is only shown as "bezig".
 */
export function useControl(file: () => HouseDevices, states: ComputedRef<HouseStates | null>, deliver: (wish: Wish) => Promise<HouseCommand>, look: () => void, now: () => number = Date.now, present: Ref<boolean> = ref(true)): HouseControl {
  let turns = 0
  const sent = reactive(new Map<string, Sent>())
  const problems = reactive(new Map<string, string>())
  const enabled = computed(() => states.value?.live === true && present.value)
  const abilities = computed(() => new Map(file().devices.map((d) => [d.id, abilityOf(d, states.value?.live === true ? states.value.states : {})])))
  const keyOf = (wish: Wish): string => `${wish.device}:${wish.action}`

  async function send(wish: Wish): Promise<void> {
    if (!enabled.value) return
    const key = keyOf(wish)
    const mine: Sent = { wish, id: null, at: now(), turn: ++turns }
    problems.delete(wish.device)
    sent.set(key, mine)
    try {
      const { id } = await deliver(wish)
      // A newer wish for the same thing may have replaced this one meanwhile.
      if (sent.get(key)?.turn === mine.turn) sent.set(key, { ...mine, id })
      look()
    } catch (e) {
      if (sent.get(key)?.turn !== mine.turn) return
      sent.delete(key)
      problems.set(wish.device, e instanceof ApiError ? e.userMessage : 'Versturen mislukt.')
    }
  }

  watch(states, (next) => {
    const known = new Map((next?.commands ?? []).map((c) => [c.id, c]))
    for (const [key, mine] of [...sent]) {
      const command = mine.id === null ? undefined : known.get(mine.id)
      if (command?.status === 'done') sent.delete(key)
      else if (command?.status === 'failed') {
        sent.delete(key)
        problems.set(mine.wish.device, labels[command.error ?? ''] ?? houseErrorLabel(command.error) ?? 'De opdracht is mislukt.')
      } else if (now() - mine.at > GIVE_UP_MS) {
        sent.delete(key)
        problems.set(mine.wish.device, 'Er kwam geen antwoord. Kijk of het apparaat reageert.')
      }
    }
  })

  return {
    ability: (id) => (present.value ? (abilities.value.get(id) ?? null) : null),
    enabled,
    busy: (id) => [...sent.values()].some((s) => s.wish.device === id),
    wished: (id, action) => sent.get(`${id}:${action}`)?.wish.value,
    problem: (id) => problems.get(id) ?? null,
    send,
  }
}
