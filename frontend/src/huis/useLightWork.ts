import { computed, onBeforeUnmount, onMounted, shallowRef, type ComputedRef } from 'vue'

import type { LightJob } from '@/api/houseLight'

import { lightNote, type LightNote } from './model/lightWork'
import { useFresh } from './useFresh'

/** The house itself comes first when the page opens. */
const FIRST_MS = 3000
const BUSY_MS = 15_000
const QUIET_MS = 60_000

export interface LightWork {
  note: ComputedRef<LightNote | null>
  /** Shows the light that is ready. */
  show: () => void
}

/** Follows the light that the server computes. Once it is there, a page that nobody touches takes it by itself. */
export function useLightWork(ask: (() => Promise<LightJob[]>) | undefined, renew: () => void = () => { window.location.reload() }): LightWork {
  const jobs = shallowRef<LightJob[]>([])
  const ready = shallowRef<ReadonlySet<string>>(new Set())
  const fresh = useFresh()
  let timer: ReturnType<typeof setTimeout> | null = null
  let gone = false

  const working = (list: LightJob[]): string[] => list.filter((j) => j.state === 'running' || j.state === 'queued').map((j) => j.room)

  async function look(): Promise<void> {
    if (ask === undefined) return
    try {
      if (document.visibilityState === 'visible') {
        const next = await ask()
        const before = working(jobs.value)
        const placed = next.filter((j) => j.state === 'placed' && before.includes(j.room)).map((j) => j.room)
        if (placed.length > 0) ready.value = new Set([...ready.value, ...placed])
        jobs.value = next
      }
    } catch {
      // Only a side matter: the house says itself when the dashboard cannot be reached.
    }
    if (gone) return
    if (ready.value.size > 0 && working(jobs.value).length === 0 && document.visibilityState === 'visible' && fresh.idle()) {
      renew()
      return
    }
    timer = setTimeout(() => void look(), working(jobs.value).length > 0 || ready.value.size > 0 ? BUSY_MS : QUIET_MS)
  }

  onMounted(() => {
    if (ask !== undefined) timer = setTimeout(() => void look(), FIRST_MS)
  })
  onBeforeUnmount(() => {
    gone = true
    if (timer !== null) clearTimeout(timer)
  })
  return { note: computed(() => lightNote(jobs.value, ready.value)), show: renew }
}
