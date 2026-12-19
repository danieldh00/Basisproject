// Service worker of the mobile app (ADR 0053). Built by the `pwa-service-worker` plugin in vite.config.ts, which fills
// in the file list and the version. Scope: /pwa/.
//
// - Shell and all app files are cached on install, so the app opens offline. A new version waits until the page
//   asks for it (SKIP_WAITING), so a form with unsent input is never reloaded under the user.
// - API answers asked for by the app (header X-Pwa-Part) are fetched network-first; offline the last answer is shown.
//   They are removed on sign-out (CLEAR_DATA). Writes are never cached or queued.
/* eslint-env serviceworker */
const VERSION = '__VERSION__'
const SHELL = `pwa-shell-${VERSION}`
const DATA = 'pwa-data'
const PRECACHE = __PRECACHE__

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(SHELL).then((cache) => cache.addAll(PRECACHE)))
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      for (const name of await caches.keys()) {
        if (name !== SHELL && name !== DATA) await caches.delete(name)
      }
      await self.clients.claim()
    })(),
  )
})

self.addEventListener('message', (event) => {
  const type = event.data && event.data.type
  if (type === 'SKIP_WAITING') void self.skipWaiting()
  if (type === 'CLEAR_DATA') event.waitUntil(caches.delete(DATA))
})

self.addEventListener('fetch', (event) => {
  const request = event.request
  if (request.method !== 'GET') return
  const url = new URL(request.url)
  if (url.origin !== self.location.origin) return

  if (request.mode === 'navigate' && url.pathname.startsWith('/pwa')) {
    event.respondWith(caches.match('/pwa/').then((shell) => shell || fetch(request)))
    return
  }
  if (url.pathname.startsWith('/api/')) {
    // Only what the app itself asked for; the header proves it.
    if (!request.headers.has('X-Pwa-Part') && url.pathname !== '/api/me') return
    event.respondWith(networkFirst(request))
    return
  }
  if (PRECACHE.includes(url.pathname)) {
    event.respondWith(caches.match(url.pathname).then((hit) => hit || fetch(request)))
  }
})

async function networkFirst(request) {
  const cache = await caches.open(DATA)
  try {
    const response = await fetch(request)
    if (response.ok) await cache.put(request.url, response.clone())
    else if (response.status === 401 || response.status === 403) await cache.delete(request.url)
    return response
  } catch (error) {
    const hit = await cache.match(request.url)
    if (hit) return hit
    throw error
  }
}
