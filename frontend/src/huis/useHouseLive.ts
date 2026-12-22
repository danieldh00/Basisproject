import { onBeforeUnmount, onMounted, ref, shallowRef, type Ref, type ShallowRef } from 'vue'

import { ApiError } from '@/api/errors'

const INTERVAL_MS = 2000
/** While a command is on its way. */
const BUSY_MS = 500

/**
 * Live values, asked again two seconds after each answer. A hidden page asks nothing (then the server also stops
 * calling Home Assistant) and asks at once when it is visible again. After a failure the last value stays, with `live`
 * off, so an old value is never shown as current.
 */
export function useHouseLive<T extends { live: boolean }>(load: () => Promise<T>, busy: () => boolean = () => false): { data: ShallowRef<T | null>; error: Ref<string | null>; look: () => void } {
  const data: ShallowRef<T | null> = shallowRef(null)
  const error = ref<string | null>(null)
  let timer: ReturnType<typeof setTimeout> | null = null
  let loading = false
  let stopped = false

  async function tick(): Promise<void> {
    if (timer !== null) clearTimeout(timer)
    timer = null
    if (loading || stopped || document.visibilityState !== 'visible') return
    loading = true
    try {
      data.value = await load()
      error.value = null
    } catch (caught) {
      error.value = caught instanceof ApiError ? caught.userMessage : 'Laden mislukt.'
      if (data.value !== null) data.value = { ...data.value, live: false }
    } finally {
      loading = false
      schedule()
    }
  }

  function schedule(): void {
    if (!stopped) timer = setTimeout(() => void tick(), busy() ? BUSY_MS : INTERVAL_MS)
  }

  const onVisible = (): void => void tick()

  onMounted(() => {
    document.addEventListener('visibilitychange', onVisible)
    void tick()
  })
  onBeforeUnmount(() => {
    stopped = true
    document.removeEventListener('visibilitychange', onVisible)
    if (timer !== null) clearTimeout(timer)
  })

  return { data, error, look: onVisible }
}
