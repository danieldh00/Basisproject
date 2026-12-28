import type { Router } from 'vue-router'

/** What browsers say when a file of the build cannot be loaded, and Vite when its styles cannot. */
const MISSING = /dynamically imported module|importing a module script failed|unable to preload css/i
const KEY = 'opnieuw-geladen'

/**
 * The server updates itself while tabs stay open. A screen that such a tab had not opened yet no longer exists under its
 * old name, so the click would do nothing: then the address that was asked for is loaded as a whole page, with the new
 * version. Once per address: when that does not help either, something else is wrong and the error stays.
 */
export function reloadOnStaleBuild(router: Router, load: (address: string) => void = (address) => { window.location.assign(address) }): void {
  router.onError((error: unknown, to) => {
    if (!(error instanceof Error) || !MISSING.test(error.message) || !navigator.onLine) return
    const address = router.resolve(to).href
    try {
      if (sessionStorage.getItem(KEY) === address) return
      sessionStorage.setItem(KEY, address)
    } catch {
      return // without a memory it could go round and round
    }
    load(address)
  })
  router.afterEach((_to, _from, failure) => {
    if (failure) return
    try {
      sessionStorage.removeItem(KEY)
    } catch {
      // Nothing was kept.
    }
  })
}
