import { onBeforeUnmount, shallowRef, watch, type ShallowRef } from 'vue'

import { fetchHouseHistory, type HistoryQuestion, type HouseHistory } from '@/api/house'

const AGAIN_MS = 1200
const PATIENCE = 20
/** A period that is still running, or a chart of the last 24 hours, is asked again now and then. */
const REFRESH_MS = 5 * 60_000

export type LoadHistory = (question: HistoryQuestion) => Promise<HouseHistory>
export interface HistoryState {
  /** Stays on the previous answer while a new one loads, so the panel does not jump. */
  data: ShallowRef<HouseHistory | null>
  status: ShallowRef<'loading' | 'ready' | 'failed'>
}

/** Asks for history and keeps asking until the server has fetched it from Home Assistant. */
export function useHistory(question: () => HistoryQuestion | null, load: LoadHistory = (q) => fetchHouseHistory(q)): HistoryState {
  const data: HistoryState['data'] = shallowRef(null)
  const status: HistoryState['status'] = shallowRef('loading')
  let timer: ReturnType<typeof setTimeout> | null = null
  let turn = 0

  async function ask(mine: number, q: HistoryQuestion, tries: number): Promise<void> {
    let next = REFRESH_MS
    try {
      const answer = await load(q)
      if (mine !== turn) return
      if (answer.status === 'pending' && tries < PATIENCE) next = AGAIN_MS
      else status.value = answer.status === 'ready' ? 'ready' : 'failed'
      if (answer.status === 'ready') data.value = answer
    } catch {
      if (mine !== turn) return
      status.value = 'failed'
    }
    timer = setTimeout(() => void ask(mine, q, next === AGAIN_MS ? tries + 1 : 0), next)
  }

  function stop(): void {
    turn++
    if (timer !== null) clearTimeout(timer)
    timer = null
  }

  watch(
    () => JSON.stringify(question()),
    () => {
      stop()
      const q = question()
      status.value = 'loading'
      if (q !== null) void ask(turn, q, 0)
    },
    { immediate: true },
  )
  onBeforeUnmount(stop)
  return { data, status }
}
