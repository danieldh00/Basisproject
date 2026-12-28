import { onBeforeUnmount, shallowRef, watch, type ShallowRef } from 'vue'

const AGAIN_MS = 1200
const PATIENCE = 20
/** Something that still changes is asked again now and then. */
const REFRESH_MS = 5 * 60_000
/** After a failure. */
const RETRY_MS = 30_000

export interface Asked<A> {
  /** Stays on the previous answer while a new one loads, so the panel does not jump. */
  data: ShallowRef<A | null>
  /** The question that `data` answers. */
  key: ShallowRef<string | null>
  /** `loading` also while an answer is known to be behind; `failed` can come with the older answer to the same question in `data`. */
  status: ShallowRef<'loading' | 'ready' | 'failed'>
}

/** Asks the server for something it may still have to fetch from Home Assistant, and keeps asking until it is there. */
export function useAsked<Q, A extends { status: 'pending' | 'ready' | 'failed'; newer: 'none' | 'coming' | 'failed' }>(question: () => Q | null, load: (question: Q) => Promise<A>): Asked<A> {
  const data: Asked<A>['data'] = shallowRef(null)
  const key: Asked<A>['key'] = shallowRef(null)
  const status: Asked<A>['status'] = shallowRef('loading')
  let timer: ReturnType<typeof setTimeout> | null = null
  let turn = 0

  async function ask(mine: number, q: Q, tries: number): Promise<void> {
    let next = RETRY_MS
    try {
      const answer = await load(q)
      if (mine !== turn) return
      if (answer.status === 'ready') {
        data.value = answer
        key.value = JSON.stringify(q)
      }
      if (answer.status === 'ready' && answer.newer === 'none') {
        next = REFRESH_MS
        status.value = 'ready'
      } else if ((answer.status === 'pending' || answer.newer === 'coming') && tries < PATIENCE) {
        // An answer that was complete a moment ago stays as it is while the newest minutes are fetched.
        next = AGAIN_MS
      } else {
        status.value = 'failed'
      }
    } catch {
      if (mine !== turn) return
      status.value = 'failed'
    }
    timer = setTimeout(() => void ask(mine, q, next === REFRESH_MS ? 0 : tries + 1), next)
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
