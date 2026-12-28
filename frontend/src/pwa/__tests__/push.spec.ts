import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import { devicePushEndpoint, endPushOfOthers, endPushOnSignOut } from '../push'

const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc'

function stubWorker(registration: unknown): void {
  Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { getRegistration: () => Promise.resolve(registration) } })
}

describe('push at sign-out', () => {
  afterEach(() => {
    Reflect.deleteProperty(navigator, 'serviceWorker')
    vi.unstubAllGlobals()
  })

  it('ends the subscription on the device and at the server', async () => {
    const unsubscribe = vi.fn(() => Promise.resolve(true))
    stubWorker({ pushManager: { getSubscription: () => Promise.resolve({ endpoint: ENDPOINT, unsubscribe }) } })
    const calls = stubFetch({ 'DELETE /api/pwa/push/subscriptions': [204] })

    await endPushOnSignOut()

    expect(unsubscribe).toHaveBeenCalledOnce()
    expect(calls).toContain('DELETE /api/pwa/push/subscriptions')
  })

  it('never stops the sign-out: no worker, no subscription or a server error', async () => {
    const calls = stubFetch({ 'DELETE /api/pwa/push/subscriptions': [500, {}] })
    await expect(endPushOnSignOut()).resolves.toBeUndefined()
    stubWorker(undefined)
    await expect(endPushOnSignOut()).resolves.toBeUndefined()
    stubWorker({ pushManager: { getSubscription: () => Promise.resolve(null) } })
    await expect(endPushOnSignOut()).resolves.toBeUndefined()
    expect(calls).toEqual([])
    stubWorker({ pushManager: { getSubscription: () => Promise.resolve({ endpoint: ENDPOINT, unsubscribe: () => Promise.resolve(true) }) } })
    await expect(endPushOnSignOut()).resolves.toBeUndefined()
  })
})

describe('push of the previous person on this device', () => {
  const state = (subscribed: boolean) => ({ data: { public_key: 'B'.repeat(87), subscribed, topics: [] } })
  const url = `GET /api/pwa/push?endpoint=${encodeURIComponent(ENDPOINT)}`

  afterEach(() => {
    Reflect.deleteProperty(navigator, 'serviceWorker')
    vi.unstubAllGlobals()
  })

  it.each([
    ['ends when the server knows it as somebody else\'s', [200, state(false)], 1],
    ['ends for someone without the push part', [403, { message: 'Uit' }], 1],
    ['stays when it is their own', [200, state(true)], 0],
    ['stays when the server does not answer', [500, {}], 0],
  ] as const)('%s', async (_name, answer, times) => {
    const unsubscribe = vi.fn(() => Promise.resolve(true))
    stubWorker({ pushManager: { getSubscription: () => Promise.resolve({ endpoint: ENDPOINT, unsubscribe }) } })
    stubFetch({ [url]: [...answer] })
    await expect(endPushOfOthers()).resolves.toBeUndefined()
    expect(unsubscribe).toHaveBeenCalledTimes(times)
  })

  it('names the subscription of this browser, or none', async () => {
    await expect(devicePushEndpoint()).resolves.toBeNull()
    stubWorker({ pushManager: { getSubscription: () => Promise.resolve({ endpoint: ENDPOINT }) } })
    await expect(devicePushEndpoint()).resolves.toBe(ENDPOINT)
  })
})
