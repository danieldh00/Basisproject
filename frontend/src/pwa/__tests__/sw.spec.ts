import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { runInNewContext } from 'node:vm'

import { describe, expect, it, vi } from 'vitest'

/**
 * The service worker of the mobile app (ADR 0053), run against fakes: what it caches, what it never touches, how it
 * answers offline, and how a notification click is kept inside /pwa/.
 */
const template = readFileSync(join(process.cwd(), 'pwa-sw.template.js'), 'utf8')
const ORIGIN = 'https://dash.example'

interface FakeResponse {
  ok: boolean
  status: number
  body: string
  clone: () => FakeResponse
}
const response = (body: string, status = 200): FakeResponse => ({ ok: status >= 200 && status < 300, status, body, clone: () => response(body, status) })

type Listener = (event: Record<string, unknown>) => void

function boot(options: { network?: (url: string) => FakeResponse } = {}) {
  const listeners: Record<string, Listener> = {}
  const stores = new Map<string, Map<string, FakeResponse>>()
  const store = (name: string) => {
    let existing = stores.get(name)
    if (existing === undefined) {
      existing = new Map()
      stores.set(name, existing)
    }
    return existing
  }
  const caches = {
    open: (name: string) =>
      Promise.resolve({
        addAll: (urls: string[]) => {
          for (const url of urls) store(name).set(url, response(`cached ${url}`))
          return Promise.resolve()
        },
        put: (url: string, answer: FakeResponse) => {
          store(name).set(url, answer)
          return Promise.resolve()
        },
        match: (url: string) => Promise.resolve(store(name).get(url)),
        delete: (url: string) => Promise.resolve(store(name).delete(url)),
      }),
    match: (url: string) => {
      for (const entries of stores.values()) {
        const hit = entries.get(url)
        if (hit !== undefined) return Promise.resolve(hit)
      }
      return Promise.resolve(undefined)
    },
    keys: () => Promise.resolve([...stores.keys()]),
    delete: (name: string) => Promise.resolve(stores.delete(name)),
  }
  const calls = { skipWaiting: 0, claim: 0, opened: [] as string[], shown: [] as { title: string; options: Record<string, unknown> }[] }
  const windows: { url: string; focus: () => Promise<void>; navigate: (path: string) => Promise<void> }[] = []
  const self = {
    addEventListener: (type: string, listener: Listener) => {
      listeners[type] = listener
    },
    location: { origin: ORIGIN },
    skipWaiting: () => {
      calls.skipWaiting += 1
      return Promise.resolve()
    },
    clients: {
      claim: () => {
        calls.claim += 1
        return Promise.resolve()
      },
      matchAll: () => Promise.resolve(windows),
      openWindow: (path: string) => {
        calls.opened.push(path)
        return Promise.resolve()
      },
    },
    registration: {
      showNotification: (title: string, notificationOptions: Record<string, unknown>) => {
        calls.shown.push({ title, options: notificationOptions })
        return Promise.resolve()
      },
    },
  }
  const fetchFake = vi.fn((request: { url: string }) => {
    if (options.network === undefined) return Promise.reject(new Error('offline'))
    return Promise.resolve(options.network(request.url))
  })
  const code = template.replace('__VERSION__', 'test').replace('__PRECACHE__', JSON.stringify(['/pwa/', '/assets/app.js', '/pwa/manifest.webmanifest']))
  runInNewContext(code, { self, caches, fetch: fetchFake, URL })
  return { listeners, stores, calls, windows, fetchFake }
}

/** Dispatches a fetch event and returns the answer the worker gave, or null when it left the request alone. */
function dispatch(sw: ReturnType<typeof boot>, request: { method?: string; url: string; mode?: string; headers?: string[] }): Promise<FakeResponse | null> {
  const result: { answer: Promise<FakeResponse | null> | null } = { answer: null }
  sw.listeners.fetch?.({
    request: { method: 'GET', mode: 'cors', ...request, headers: { has: (name: string) => (request.headers ?? []).includes(name) } },
    respondWith: (promise: Promise<FakeResponse>) => {
      result.answer = promise
    },
  })
  return result.answer ?? Promise.resolve(null)
}

describe('service worker of the mobile app', () => {
  it('precaches the shell on install and waits for the page before taking over', async () => {
    const sw = boot()
    let done: Promise<unknown> = Promise.resolve()
    sw.listeners.install?.({ waitUntil: (promise: Promise<unknown>) => (done = promise) })
    await done

    expect([...(sw.stores.get('pwa-shell-test')?.keys() ?? [])]).toEqual(['/pwa/', '/assets/app.js', '/pwa/manifest.webmanifest'])
    expect(sw.calls.skipWaiting).toBe(0)

    sw.listeners.message?.({ data: { type: 'SKIP_WAITING' } })
    expect(sw.calls.skipWaiting).toBe(1)
  })

  it('removes old shells on activate but keeps the current shell and the data cache', async () => {
    const sw = boot()
    sw.stores.set('pwa-shell-old', new Map())
    sw.stores.set('pwa-shell-test', new Map())
    sw.stores.set('pwa-data', new Map())
    let done: Promise<unknown> = Promise.resolve()
    sw.listeners.activate?.({ waitUntil: (promise: Promise<unknown>) => (done = promise) })
    await done

    expect([...sw.stores.keys()].sort()).toEqual(['pwa-data', 'pwa-shell-test'])
    expect(sw.calls.claim).toBe(1)
  })

  it('answers a page load under /pwa from the cached shell, also offline', async () => {
    const sw = boot()
    sw.stores.set('pwa-shell-test', new Map([['/pwa/', response('shell')]]))

    const answer = await dispatch(sw, { url: `${ORIGIN}/pwa/projecten`, mode: 'navigate' })
    expect(answer?.body).toBe('shell')
  })

  it('never touches writes, other origins or the desktop API calls', async () => {
    const sw = boot()
    expect(await dispatch(sw, { method: 'POST', url: `${ORIGIN}/api/projects` })).toBeNull()
    expect(await dispatch(sw, { url: 'https://elsewhere.example/api/projects', headers: ['X-Pwa-Part'] })).toBeNull()
    expect(await dispatch(sw, { url: `${ORIGIN}/api/projects` })).toBeNull()
    expect(await dispatch(sw, { url: `${ORIGIN}/other.js` })).toBeNull()
  })

  it('fetches API answers network first and shows the last copy offline', async () => {
    let online = true
    const sw = boot({ network: () => response('fresh') })
    sw.fetchFake.mockImplementation((request: { url: string }) => (online ? Promise.resolve(response(`fresh ${request.url}`)) : Promise.reject(new Error('offline'))))
    const request = { url: `${ORIGIN}/api/projects`, headers: ['X-Pwa-Part'] }

    expect(await dispatch(sw, request)).toMatchObject({ body: `fresh ${request.url}` })
    online = false
    expect(await dispatch(sw, request)).toMatchObject({ body: `fresh ${request.url}` })
    await expect(dispatch(sw, { url: `${ORIGIN}/api/ideas`, headers: ['X-Pwa-Part'] })).rejects.toThrow('offline')
  })

  it('keeps who is signed in and which parts are on, so the tabs are there offline (B-035)', async () => {
    const sw = boot({ network: (url) => response(`fresh ${url}`) })
    for (const path of ['/api/me', '/api/pwa/config']) await dispatch(sw, { url: `${ORIGIN}${path}` })
    sw.fetchFake.mockImplementation(() => Promise.reject(new Error('offline')))
    for (const path of ['/api/me', '/api/pwa/config']) expect((await dispatch(sw, { url: `${ORIGIN}${path}` }))?.body).toBe(`fresh ${ORIGIN}${path}`)
  })

  it('does not keep an answer after the session ended', async () => {
    const sw = boot({ network: () => response('x') })
    const request = { url: `${ORIGIN}/api/projects`, headers: ['X-Pwa-Part'] }
    await dispatch(sw, request)
    expect(sw.stores.get('pwa-data')?.has(request.url)).toBe(true)

    sw.fetchFake.mockImplementation(() => Promise.resolve(response('no', 401)))
    await dispatch(sw, request)
    expect(sw.stores.get('pwa-data')?.has(request.url)).toBe(false)
  })

  it('wipes the cached data on sign-out', async () => {
    const sw = boot({ network: () => response('x') })
    await dispatch(sw, { url: `${ORIGIN}/api/projects`, headers: ['X-Pwa-Part'] })
    let done: Promise<unknown> = Promise.resolve()
    sw.listeners.message?.({ data: { type: 'CLEAR_DATA' }, waitUntil: (promise: Promise<unknown>) => (done = promise) })
    await done

    expect(sw.stores.has('pwa-data')).toBe(false)
  })

  it('shows a notification with the tag and keeps clicks inside /pwa/', async () => {
    const sw = boot()
    let done: Promise<unknown> = Promise.resolve()
    const wait = (promise: Promise<unknown>) => (done = promise)
    sw.listeners.push?.({ data: { json: () => ({ title: 'Open vraag', body: 'TAK-0001', url: '/pwa/meldingen/x', tag: 'question-x' }) }, waitUntil: wait })
    await done
    expect(sw.calls.shown[0]).toMatchObject({ title: 'Open vraag', options: { tag: 'question-x', body: 'TAK-0001', data: { url: '/pwa/meldingen/x' } } })

    sw.listeners.push?.({ data: { json: () => {
          throw new Error('not json')
        } }, waitUntil: wait })
    sw.listeners.push?.({ data: null, waitUntil: wait })
    await done
    expect(sw.calls.shown[1]?.title).toBe('Dashboard')

    const close = vi.fn()
    sw.listeners.notificationclick?.({ notification: { close, data: { url: 'https://evil.example/steal' } }, waitUntil: wait })
    await done
    sw.listeners.notificationclick?.({ notification: { close, data: { url: '/projecten' } }, waitUntil: wait })
    await done
    sw.listeners.notificationclick?.({ notification: { close, data: { url: '/pwa/recepten/x/koken?s=1&n=1500' } }, waitUntil: wait })
    await done
    expect(sw.calls.opened).toEqual(['/pwa/', '/pwa/', '/pwa/recepten/x/koken?s=1&n=1500'])
    expect(close).toHaveBeenCalledTimes(3)
  })

  it('focuses an open app window instead of opening another', async () => {
    const sw = boot()
    const focus = vi.fn(() => Promise.resolve())
    const navigate = vi.fn(() => Promise.resolve())
    sw.windows.push({ url: `${ORIGIN}/pwa/`, focus, navigate })
    let done: Promise<unknown> = Promise.resolve()
    sw.listeners.notificationclick?.({ notification: { close: vi.fn(), data: { url: '/pwa/meldingen/x' } }, waitUntil: (promise: Promise<unknown>) => (done = promise) })
    await done

    expect(focus).toHaveBeenCalled()
    expect(navigate).toHaveBeenCalledWith('/pwa/meldingen/x')
    expect(sw.calls.opened).toEqual([])
  })
})
