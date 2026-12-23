import { describe, expect, it, vi } from 'vitest'

import { routeFetcher, type Routes } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { createApiClient, type ApiClient } from '../http'
import { deletePushSubscription, fetchPushState, savePushSubscription, savePushTopic } from '../push'

const endpoint = 'https://push.example/send/a?b=c&d'
const topics = [{ topic: 'questions', enabled: true }, { topic: 'lists', enabled: false }]
const state = { public_key: 'k'.repeat(87), subscribed: true, topics }

/** A client on a route table that also keeps what was sent. */
function client(routes: Routes): { api: ApiClient; sent: ReturnType<typeof vi.fn<typeof fetch>> } {
  const sent = vi.fn<typeof fetch>(routeFetcher(routes))
  return { api: createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher: sent }), sent }
}
const bodyOf = (sent: ReturnType<typeof vi.fn<typeof fetch>>): unknown => JSON.parse(sent.mock.calls[0]?.[1]?.body as string) as unknown

describe('push api', () => {
  it('asks for the state of this browser by its encoded endpoint, or without one', async () => {
    const { api } = client({
      [`GET /api/pwa/push?endpoint=${encodeURIComponent(endpoint)}`]: [200, { data: state }],
      'GET /api/pwa/push': [200, { data: { ...state, subscribed: false } }],
    })
    await expect(fetchPushState(endpoint, api)).resolves.toEqual(state)
    await expect(fetchPushState(null, api)).resolves.toMatchObject({ subscribed: false })
  })

  it('refuses an answer without a usable key', async () => {
    const { api } = client({ 'GET /api/pwa/push': [200, { data: { ...state, public_key: '' } }] })
    await expect(fetchPushState(null, api)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('saves and deletes the subscription of this browser', async () => {
    const subscription = { endpoint, keys: { p256dh: 'p', auth: 'a' } }
    const saving = client({ 'POST /api/pwa/push/subscriptions': [201, { data: { subscribed: true } }] })
    await expect(savePushSubscription(subscription, saving.api)).resolves.toBeUndefined()
    expect(bodyOf(saving.sent)).toEqual(subscription)

    const deleting = client({ 'DELETE /api/pwa/push/subscriptions': [204] })
    await expect(deletePushSubscription(endpoint, deleting.api)).resolves.toBeUndefined()
    expect(bodyOf(deleting.sent)).toEqual({ endpoint })
  })

  it('switches one kind and returns all switches', async () => {
    const { api, sent } = client({ 'PUT /api/pwa/push/topics': [200, { data: { topics } }] })
    await expect(savePushTopic('lists', false, api)).resolves.toEqual(topics)
    expect(bodyOf(sent)).toEqual({ topic: 'lists', enabled: false })
  })
})
