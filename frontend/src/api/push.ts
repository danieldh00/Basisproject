import { z } from 'zod'

import { api, type ApiClient } from './http'

/** Web Push subscriptions of the signed-in user (ADR 0053). The server only accepts the push services of browsers. */
const stateSchema = z.object({ data: z.object({ public_key: z.string().min(80), subscribed: z.boolean() }) }).transform((answer) => answer.data)
export type PushState = z.infer<typeof stateSchema>

/** The key to subscribe against, and whether this browser (by its endpoint) is subscribed already. */
export function fetchPushState(endpoint: string | null, client: ApiClient = api): Promise<PushState> {
  const query = endpoint === null ? '' : `?endpoint=${encodeURIComponent(endpoint)}`
  return client.request(`/api/pwa/push${query}`, { schema: stateSchema })
}

export function savePushSubscription(subscription: { endpoint: string; keys: { p256dh: string; auth: string } }, client: ApiClient = api): Promise<void> {
  return client.request('/api/pwa/push/subscriptions', { method: 'POST', body: subscription, schema: z.object({ data: z.object({ subscribed: z.literal(true) }) }) }).then(() => undefined)
}

export function deletePushSubscription(endpoint: string, client: ApiClient = api): Promise<void> {
  return client.request('/api/pwa/push/subscriptions', { method: 'DELETE', body: { endpoint } })
}
