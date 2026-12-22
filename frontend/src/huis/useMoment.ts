import { computed, ref, type ComputedRef } from 'vue'

import { isoDate } from './model/history'
import { minutesOf, momentOf, type Label } from './model/moment'

export interface Moment {
  live: ComputedRef<boolean>
  /** The moment on the screen in milliseconds; the present while live. */
  at: ComputedRef<number>
  now: ComputedRef<number>
  /** The day on the screen and the real one, as 2026-12-22. */
  date: ComputedRef<string>
  today: ComputedRef<string>
  label: ComputedRef<Label>
  /** The last day with a forecast. */
  last: ComputedRef<string>
  go: (at: number) => void
  /** The same time on another day. */
  goDay: (date: string) => void
  back: () => void
}

/** This close to the present is the present. */
const NEAR_MS = 4 * 60_000

/** Which moment the page shows: the present, or one that was chosen in the time slider or the statistics. */
export function useMoment(clock: () => number, until: () => number | null): Moment {
  const chosen = ref<number | null>(null)
  const now = computed(clock)
  const today = computed(() => isoDate(new Date(now.value)))
  const at = computed(() => chosen.value ?? now.value)
  const date = computed(() => isoDate(new Date(at.value)))
  const last = computed(() => {
    const end = until()
    return end === null ? today.value : isoDate(new Date(end))
  })
  const go = (next: number): void => {
    chosen.value = Math.abs(next - now.value) < NEAR_MS ? null : next
  }
  return {
    live: computed(() => chosen.value === null),
    at,
    now,
    date,
    today,
    label: computed(() => (chosen.value === null ? 'live' : chosen.value <= now.value ? 'measured' : 'forecast')),
    last,
    go,
    goDay: (next) => {
      const day = next > last.value ? last.value : next
      // Back at today is back at the present.
      if (day === today.value) chosen.value = null
      else go(momentOf(day, minutesOf(at.value)))
    },
    back: () => {
      chosen.value = null
    },
  }
}
