import { z } from 'zod'

import { api, type ApiClient } from './http'

/** Web Push subscriptions of the signed-in user (ADR 0053). The server only accepts the push services of browsers. */
const topicsSchema = z.array(z.object({ topic: z.string(), enabled: z.boolean() }))
export type PushTopicSwitch = z.infer<typeof topicsSchema>[number]
const stateSchema = z.object({ data: z.object({ public_key: z.string().min(80), subscribed: z.boolean(), topics: topicsSchema }) }).transform((answer) => answer.data)
export type PushState = z.infer<typeof stateSchema>

/** The key to subscribe against, whether this browser (by its endpoint) is subscribed already, and the user's switches per kind. */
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

/** Switches one kind of notification on or off for the user, on all their devices (ADR 0079). Returns all switches. */
export function savePushTopic(topic: string, enabled: boolean, client: ApiClient = api): Promise<PushTopicSwitch[]> {
  return client.request('/api/pwa/push/topics', { method: 'PUT', body: { topic, enabled }, schema: z.object({ data: z.object({ topics: topicsSchema }) }) }).then((answer) => answer.data.topics)
}
