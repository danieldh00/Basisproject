import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import { endPushOnSignOut } from '../push'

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
