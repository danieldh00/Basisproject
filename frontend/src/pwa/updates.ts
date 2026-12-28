import { ref } from 'vue'

import { forgetHouse } from '@/api/houseStore'
import { forgetKeptDrafts } from '@/composables/useKeptDraft'

import { claimLists, clearLists } from './lists/store'
import { endPushOfOthers } from './push'
import { forgetCook } from './recipes/cookSession'
import { formOpen } from './state'

/**
 * Silent updates (ADR 0053). The new service worker waits; on launch and when the app comes back to the front it takes
 * over and the page reloads, unless a form has unsent input: then the banner "Update beschikbaar" shows and the reload
 * waits for a tap. Nothing shows when there is no form. On the lists screens the update only takes over when the app
 * is out of view (ADR 0073): the screen never reloads in sight.
 */
export const updateWaiting = ref(false)

let waiting: ServiceWorker | null = null

/** The lists must never reload in sight (ADR 0073): a new version waits there until the app is out of view. */
function inView(): boolean {
  return document.visibilityState === 'visible' && window.location.pathname.startsWith('/pwa/lijstjes')
}

function applyIfPossible(): void {
  if (waiting === null || inView()) return
  if (formOpen.value) {
    updateWaiting.value = true
    return
  }
  waiting.postMessage({ type: 'SKIP_WAITING' })
}

/** The banner button: the user chose to update now. */
export function applyUpdate(): void {
  waiting?.postMessage({ type: 'SKIP_WAITING' })
}

export async function registerServiceWorker(): Promise<void> {
  if (!('serviceWorker' in navigator)) return
  const registration = await navigator.serviceWorker.register('/pwa/sw.js', { scope: '/pwa/' })
  const hadController = navigator.serviceWorker.controller !== null

  const track = (worker: ServiceWorker): void => {
    worker.addEventListener('statechange', () => {
      if (worker.state === 'installed' && navigator.serviceWorker.controller !== null) {
        waiting = worker
        applyIfPossible()
      }
    })
  }
  if (registration.waiting !== null && hadController) {
    waiting = registration.waiting
    applyIfPossible()
  }
  registration.addEventListener('updatefound', () => {
    if (registration.installing !== null) track(registration.installing)
  })

  let reloading = false
  navigator.serviceWorker.addEventListener('controllerchange', () => {
    if (!hadController || reloading) return
    reloading = true
    window.location.reload()
  })

  const check = (): void => {
    void registration.update().catch(() => undefined)
    applyIfPossible()
  }
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') check()
    else applyIfPossible()
  })
  window.addEventListener('online', check)
  check()
}

/** Sign-out: wipes the lists, the cooking session and the cached API answers of this person. */
export async function clearCachedData(): Promise<void> {
  clearLists()
  forgetCook()
  forgetKeptDrafts()
  await clearCachedAnswers()
}

/** Signed in: what someone else left on this device goes; the same person keeps their lists and waiting changes. */
export async function claimCachedData(userId: string): Promise<void> {
  forgetKeptDrafts(userId)
  await endPushOfOthers()
  if (!claimLists(userId)) return
  forgetHouse()
  forgetCook()
  await clearCachedAnswers()
}

/** Wipes only the API answers the service worker kept; the server has them all. */
export async function clearCachedAnswers(): Promise<void> {
  if (!('serviceWorker' in navigator)) return
  const controller = navigator.serviceWorker.controller
  controller?.postMessage({ type: 'CLEAR_DATA' })
  // Also from the page: the worker may be asleep.
  if ('caches' in window) await caches.delete('pwa-data').catch(() => false)
}
