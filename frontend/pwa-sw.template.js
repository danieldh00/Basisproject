// Service worker of the mobile app (ADR 0053). Built by the `pwa-service-worker` plugin in vite.config.ts, which fills
// in the file list and the version. Scope: /pwa/.
//
// - Shell and all app files are cached on install, so the app opens offline. A new version waits until the page
//   asks for it (SKIP_WAITING), so a form with unsent input is never reloaded under the user.
// - API answers asked for by the app (header X-Pwa-Part) are fetched network-first; offline the last answer is shown.
//   They are removed on sign-out (CLEAR_DATA). Writes are never cached or queued here; the lists keep their own write
//   queue in the page (ADR 0073).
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
    // Only what the app itself asked for; the header proves it. Who is signed in and which parts are on go without a
    // header, and without them the app has no tabs offline.
    if (!request.headers.has('X-Pwa-Part') && url.pathname !== '/api/me' && url.pathname !== '/api/pwa/config') return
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

// Web Push (RFC 8291): the server sends { title, body, url, tag }. The same tag replaces an earlier notification.
self.addEventListener('push', (event) => {
  let message = { title: 'Dashboard', body: '', url: '/pwa/', tag: 'dashboard' }
  try {
    message = { ...message, ...event.data.json() }
  } catch {
    // Not JSON: show the defaults.
  }
  const show = self.registration.showNotification(message.title, {
    body: message.body,
    tag: message.tag,
    icon: '/pwa/icons/icon-192.png',
    badge: '/pwa/icons/icon-192.png',
    data: { url: message.url },
  })
  // A push about a list also refreshes the offline copy of the lists (ADR 0073), so the phone is up to date in the shop.
  const refresh = String(message.tag).startsWith('list-') ? refreshLists() : Promise.resolve()
  event.waitUntil(Promise.all([show, refresh]))
})

async function refreshLists() {
  try {
    const request = new Request('/api/lists/content', { headers: { 'X-Pwa-Part': 'lists', Accept: 'application/json' }, credentials: 'same-origin' })
    const response = await fetch(request)
    if (response.ok) await (await caches.open(DATA)).put(request.url, response)
  } catch {
    // Offline or signed out: the copy that is there stays.
  }
}

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const target = new URL(event.notification.data && event.notification.data.url ? event.notification.data.url : '/pwa/', self.location.origin)
  // Only our own app paths; anything else opens the start screen.
  const path = target.origin === self.location.origin && target.pathname.startsWith('/pwa/') ? target.pathname + target.search : '/pwa/'
  event.waitUntil(
    (async () => {
      const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      for (const client of windows) {
        if (client.url.includes('/pwa/') && 'focus' in client) {
          await client.focus()
          if ('navigate' in client) await client.navigate(path)
          return
        }
      }
      await self.clients.openWindow(path)
    })(),
  )
})
