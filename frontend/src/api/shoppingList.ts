import { z } from 'zod'

import { ApiError } from './errors'
import { api, type ApiClient } from './http'

/**
 * Shopping list integration (ADR 0063): the owner links the list app (address and token in Instellingen →
 * Koppelingen) and sends recipe ingredients to one of its lists. Owner only; changing the settings needs a recent
 * password confirmation (HTTP 423). The token never comes back, only its last four characters.
 */
const statusSchema = z
  .object({ data: z.object({ configured: z.boolean(), url: z.string().max(300).nullable(), token_hint: z.string().max(4).nullable() }) })
  .transform((answer) => answer.data)
export type ShoppingListStatus = z.infer<typeof statusSchema>

export interface ShoppingItem {
  name: string
  quantity: number | null
  unit: string | null
}

export function fetchShoppingListStatus(client: ApiClient = api): Promise<ShoppingListStatus> {
  return client.request('/api/shopping-list', { schema: statusSchema })
}

/** Saves the address; without a token the stored one stays. */
export function saveShoppingList(input: { url: string; token: string | null }, client: ApiClient = api): Promise<ShoppingListStatus> {
  return client.request('/api/shopping-list', { method: 'PUT', body: { url: input.url, ...(input.token === null ? {} : { token: input.token }) }, schema: statusSchema })
}

export function removeShoppingList(client: ApiClient = api): Promise<ShoppingListStatus> {
  return client.request('/api/shopping-list', { method: 'DELETE', schema: statusSchema })
}

const queuedSchema = z.object({ data: z.object({ token: z.uuid() }) }).transform((answer) => answer.data.token)

/** The server cannot reach the list app itself: a queue worker does and the answer is polled by token. */
export const pollSettings = { everyMs: 1000, maxTries: 30 }

const pollSchema = z.object({ data: z.object({ status: z.enum(['pending', 'done']), data: z.unknown().optional() }) })

async function queued<T extends z.ZodType>(start: Promise<string>, done: T, client: ApiClient): Promise<z.infer<T>> {
  const token = await start
  for (let attempt = 0; attempt < pollSettings.maxTries; attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, attempt === 0 ? Math.min(pollSettings.everyMs, 500) : pollSettings.everyMs))
    const answer = await client.request(`/api/shopping-list/results/${token}`, { schema: pollSchema })
    if (answer.data.status === 'done') {
      const parsed = done.safeParse(answer.data.data)
      if (!parsed.success) {
        throw new ApiError('Unexpected shopping list answer', 502, 'De boodschappenlijst gaf een onverwacht antwoord.')
      }
      return parsed.data
    }
  }
  throw new ApiError('timeout', 504, 'De boodschappenlijst gaf geen antwoord. Probeer het later opnieuw.')
}

const listRowsSchema = z.array(z.object({ entity_id: z.string().max(200), name: z.string().max(200), open_count: z.number().int() })).max(100)
const sendDataSchema = z.object({ added: z.number().int(), reopened: z.number().int(), skipped: z.array(z.string().max(200)).max(100),
  /** Shop per count of added items; empty when the list app does not know shops yet. */
  /** PHP encodes an empty map as `[]`, so an empty array counts as no shops. */
  stores: z.preprocess((value) => (Array.isArray(value) && value.length === 0 ? {} : value), z.record(z.string().max(100), z.number().int()).default({})),
})

export type ShoppingListChoice = z.infer<typeof listRowsSchema>[number]
export type SendResult = z.infer<typeof sendDataSchema>

export function fetchShoppingLists(client: ApiClient = api): Promise<ShoppingListChoice[]> {
  return queued(client.request('/api/shopping-list/lists', { method: 'POST', schema: queuedSchema }), listRowsSchema, client)
}

export function sendToShoppingList(input: { list: string; source: string; items: ShoppingItem[] }, client: ApiClient = api): Promise<SendResult> {
  return queued(client.request('/api/shopping-list/items', { method: 'POST', body: input, schema: queuedSchema }), sendDataSchema, client)
}

/** Loads everything of the list app into the dashboard (ADR 0073): the worker fetches and imports, one line per list comes back. */
export function importFromShoppingList(replace: boolean, client: ApiClient = api): Promise<string[]> {
  return queued(client.request('/api/shopping-list/import', { method: 'POST', body: { replace }, schema: queuedSchema }), z.array(z.string().max(500)).max(100), client)
}
