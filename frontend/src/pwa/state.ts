import { computed, onBeforeUnmount, reactive, readonly, ref, watch } from 'vue'

import { fetchPwaConfig, type PwaPartName } from '@/api/pwa'

import { clientFor } from './client'

/** What the signed-in user may open (from the server); empty until loaded. */
const config = reactive<{ loaded: boolean; enabled: boolean; parts: readonly PwaPartName[] }>({ loaded: false, enabled: false, parts: [] })
export const pwaConfig = readonly(config)

export async function loadConfig(): Promise<void> {
  const fresh = await fetchPwaConfig(clientFor(null))
  config.enabled = fresh.enabled
  config.parts = fresh.parts
  config.loaded = true
}

export function resetConfig(): void {
  config.loaded = false
  config.enabled = false
  config.parts = []
}

export function hasPart(part: PwaPartName): boolean {
  return config.parts.includes(part)
}

/** Tabs and the start route follow the server's answer. */
export const firstPart = computed<Exclude<PwaPartName, 'push' | 'lists'> | null>(() => config.parts.find((part): part is Exclude<PwaPartName, 'push' | 'lists'> => part !== 'push' && part !== 'lists') ?? null)

/** The browser is offline: writes are switched off, never queued (a queued write could run twice). */
export const offline = ref(typeof navigator !== 'undefined' && !navigator.onLine)
if (typeof window !== 'undefined') {
  window.addEventListener('online', () => {
    offline.value = false
  })
  window.addEventListener('offline', () => {
    offline.value = true
  })
}

/** Number of forms with unsent input; an update waits for them (see updates.ts). */
const dirty = ref(0)
export const formOpen = computed(() => dirty.value > 0)
export function markDirty(isDirty: boolean, wasDirty: boolean): void {
  if (isDirty && !wasDirty) dirty.value += 1
  else if (!isDirty && wasDirty) dirty.value = Math.max(0, dirty.value - 1)
}

/** Marks a form as having unsent input while `source()` is true; an update waits for it (updates.ts). */
export function useDirty(source: () => boolean): void {
  let current = false
  watch(
    source,
    (now) => {
      markDirty(now, current)
      current = now
    },
    { immediate: true },
  )
  onBeforeUnmount(() => {
    markDirty(false, current)
    current = false
  })
}
