import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

import { ApiError } from '@/api/errors'

import { offline } from './state'

const mounted = new Set<() => Promise<void>>()

/** After an own change that more than one screen shows: on a tablet the list stands beside the opened item. */
export async function reloadAll(): Promise<void> {
  await Promise.all([...mounted].map((reload) => reload()))
}

/**
 * Loads data and keeps it fresh without a refresh button: again when the app comes to the front, when the connection
 * returns and every minute while visible. Offline the service worker answers with the last stored copy, so the screen
 * keeps showing what was seen last. `reload()` is for after an own change.
 */
export function useLive<T>(load: () => Promise<T>, intervalMs = 60_000): { data: Ref<T | null>; error: Ref<string | null>; loading: Ref<boolean>; reload: () => Promise<void> } {
  const data = ref<T | null>(null) as Ref<T | null>
  const error = ref<string | null>(null)
  const loading = ref(true)
  let timer: ReturnType<typeof setInterval> | null = null
  let sequence = 0

  async function reload(): Promise<void> {
    const mine = ++sequence
    try {
      const fresh = await load()
      if (mine !== sequence) return
      data.value = fresh
      error.value = null
    } catch (caught) {
      if (mine !== sequence) return
      // Keep the data we have; only a first load without data shows the error.
      error.value = caught instanceof ApiError ? caught.userMessage : 'Laden mislukt.'
    } finally {
      if (mine === sequence) loading.value = false
    }
  }

  const onVisible = (): void => {
    if (document.visibilityState === 'visible') void reload()
  }
  const onOnline = (): void => {
    void reload()
  }

  onMounted(() => {
    void reload()
    mounted.add(reload)
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('online', onOnline)
    timer = setInterval(() => {
      if (document.visibilityState === 'visible' && !offline.value) void reload()
    }, intervalMs)
  })
  onBeforeUnmount(() => {
    sequence += 1
    mounted.delete(reload)
    document.removeEventListener('visibilitychange', onVisible)
    window.removeEventListener('online', onOnline)
    if (timer !== null) clearInterval(timer)
  })

  return { data, error, loading, reload }
}
