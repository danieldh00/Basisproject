import { onBeforeUnmount, ref, watch, type Ref } from 'vue'

import { ApiError } from '@/api/errors'
import { isSearchable, search, type SearchQuery, type SearchResult } from '@/api/search'

/** Waiting time after the last keystroke before a search goes out. */
export const searchDelayMs = 200

/**
 * Searches while the query changes: waits until typing pauses, cancels a request that is no longer wanted
 * and only keeps the answer to the latest query. Nothing is sent for a query that is too short.
 */
export function useSearch(query: Ref<SearchQuery>) {
  const result = ref<SearchResult | null>(null)
  const error = ref<string | null>(null)
  const busy = ref(false)
  let timer: ReturnType<typeof setTimeout> | undefined
  let controller: AbortController | null = null

  function cancel(): void {
    clearTimeout(timer)
    controller?.abort()
    controller = null
    busy.value = false
  }

  async function run(current: SearchQuery): Promise<void> {
    const own = new AbortController()
    controller = own
    busy.value = true
    try {
      const answer = await search(current, undefined, own.signal)
      if (controller === own) {
        result.value = answer
        error.value = null
      }
    } catch (e) {
      if (own.signal.aborted) return
      error.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
    } finally {
      if (controller === own) busy.value = false
    }
  }

  watch(
    query,
    (current) => {
      cancel()
      if (!isSearchable(current)) {
        result.value = null
        error.value = null
        busy.value = false
        return
      }
      timer = setTimeout(() => void run(current), searchDelayMs)
    },
    { deep: true, immediate: true },
  )

  onBeforeUnmount(cancel)

  return { result, error, busy, cancel }
}
