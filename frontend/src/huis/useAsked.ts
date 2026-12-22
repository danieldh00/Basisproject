import { onBeforeUnmount, shallowRef, watch, type ShallowRef } from 'vue'

const AGAIN_MS = 1200
const PATIENCE = 20
/** Something that still changes is asked again now and then. */
const REFRESH_MS = 5 * 60_000

export interface Asked<A> {
  /** Stays on the previous answer while a new one loads, so the panel does not jump. */
  data: ShallowRef<A | null>
  /** The question that `data` answers. */
  key: ShallowRef<string | null>
  status: ShallowRef<'loading' | 'ready' | 'failed'>
}

/** Asks the server for something it may still have to fetch from Home Assistant, and keeps asking until it is there. */
export function useAsked<Q, A extends { status: 'pending' | 'ready' | 'failed' }>(question: () => Q | null, load: (question: Q) => Promise<A>): Asked<A> {
  const data: Asked<A>['data'] = shallowRef(null)
  const key: Asked<A>['key'] = shallowRef(null)
  const status: Asked<A>['status'] = shallowRef('loading')
  let timer: ReturnType<typeof setTimeout> | null = null
  let turn = 0

  async function ask(mine: number, q: Q, tries: number): Promise<void> {
    let next = REFRESH_MS
    try {
      const answer = await load(q)
      if (mine !== turn) return
      if (answer.status === 'pending' && tries < PATIENCE) next = AGAIN_MS
      else status.value = answer.status === 'ready' ? 'ready' : 'failed'
      if (answer.status === 'ready') {
        data.value = answer
        key.value = JSON.stringify(q)
      }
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
  return { data, key, status }
}
