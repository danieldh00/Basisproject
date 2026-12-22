import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Lists (Lijstjes, ADR 0073): the snapshot of everything a phone needs, the offline write queue and the settings that
 * need a connection. Every write answers with the new snapshot.
 */
const itemSchema = z.object({
  id: z.uuid(),
  name: z.string().max(200),
  note: z.string().max(2000),
  store: z.string().max(60).nullable(),
  status: z.enum(['open', 'done']),
  position: z.number(),
  due_date: z.string().max(10).nullable(),
  completed_at: z.string().nullable(),
  version: z.number().int(),
})
export type ListItem = z.infer<typeof itemSchema>

const listSchema = z.object({
  id: z.uuid(),
  name: z.string().max(80),
  position: z.number().int(),
  templates_enabled: z.boolean(),
  stores_enabled: z.boolean(),
  owner_id: z.uuid(),
  can_manage: z.boolean(),
  shared_with: z.array(z.uuid()),
  open_count: z.number().int(),
  done_count: z.number().int(),
})
export type ListInfo = z.infer<typeof listSchema>

const productSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  aliases: z.array(z.string()),
  store: z.string().nullable(),
  pack: z.unknown().nullable(),
})

export const snapshotSchema = z.object({
  lists: z.array(listSchema),
  items: z.record(z.string(), z.array(itemSchema)),
  stores: z.record(z.string(), z.array(z.object({ id: z.uuid(), name: z.string() }))),
  templates: z.record(z.string(), z.array(z.object({ id: z.uuid(), name: z.string(), items: z.array(z.string()) }))),
  history: z.record(z.string(), z.array(z.object({ name: z.string(), count: z.number().int(), last_used: z.string() }))),
  products: z.record(z.string(), z.array(productSchema)),
  synced_at: z.string(),
})
export type ListSnapshot = z.infer<typeof snapshotSchema>

/** One change made on the phone; it carries only what it changes (see ListWriter). */
export type MutationBody =
  | { type: 'create_list'; list_id: string; name: string }
  | { type: 'rename_list'; list_id: string; name: string }
  | { type: 'delete_list'; list_id: string }
  | { type: 'clear_completed'; list_id: string }
  | { type: 'add_item'; item_id: string; list_id: string; name: string; note?: string; store?: string | null; due_date?: string | null }
  | { type: 'update_item'; item_id: string; name?: string; note?: string; store?: string | null; due_date?: string | null; status?: 'open' | 'done' }
  | { type: 'remove_item'; item_id: string }
  | { type: 'move_item'; item_id: string; after_id: string | null }
export type Mutation = { id: string } & MutationBody

const dataSchema = z.object({ data: snapshotSchema }).transform((answer) => answer.data)
const syncSchema = z.object({
  results: z.array(z.object({ id: z.uuid(), status: z.enum(['ok', 'dropped']), reason: z.string().optional() })),
  data: snapshotSchema,
})

export function fetchLists(client: ApiClient = api): Promise<ListSnapshot> {
  return client.request('/api/lists/content', { schema: dataSchema })
}

export function syncLists(mutations: Mutation[], client: ApiClient = api): Promise<z.infer<typeof syncSchema>> {
  return client.request('/api/lists/sync', { method: 'POST', body: { mutations }, schema: syncSchema })
}

export function saveListOrder(ids: string[], client: ApiClient = api): Promise<ListSnapshot> {
  return client.request('/api/lists/order', { method: 'PUT', body: { ids }, schema: dataSchema })
}

/** Both switches always travel together. */
export function saveListSettings(list: string, settings: { templates_enabled: boolean; stores_enabled: boolean }, client: ApiClient = api): Promise<ListSnapshot> {
  return client.request(`/api/lists/${list}/settings`, { method: 'PUT', body: settings, schema: dataSchema })
}

export function addListStore(list: string, name: string, client: ApiClient = api): Promise<ListSnapshot> {
  return client.request(`/api/lists/${list}/stores`, { method: 'POST', body: { name }, schema: dataSchema })
}

export function removeListStore(list: string, store: string, client: ApiClient = api): Promise<ListSnapshot> {
  return client.request(`/api/lists/${list}/stores/${store}`, { method: 'DELETE', schema: dataSchema })
}

export function addListTemplate(list: string, name: string, items: string[], client: ApiClient = api): Promise<ListSnapshot> {
  return client.request(`/api/lists/${list}/templates`, { method: 'POST', body: { name, items }, schema: dataSchema })
}

export function removeListTemplate(list: string, template: string, client: ApiClient = api): Promise<ListSnapshot> {
  return client.request(`/api/lists/${list}/templates/${template}`, { method: 'DELETE', schema: dataSchema })
}

export function saveListMembers(list: string, userIds: string[], client: ApiClient = api): Promise<ListSnapshot> {
  return client.request(`/api/lists/${list}/members`, { method: 'PUT', body: { user_ids: userIds }, schema: dataSchema })
}

/** Who gets every list of the owner, new ones included. */
export function saveDefaultSharing(userIds: string[], client: ApiClient = api): Promise<ListSnapshot> {
  return client.request('/api/lists/sharing', { method: 'PUT', body: { user_ids: userIds }, schema: dataSchema })
}

export interface ListPerson {
  id: string
  name: string
  all_lists: boolean
}

export function fetchListPeople(client: ApiClient = api): Promise<ListPerson[]> {
  return client.request('/api/lists/people', { schema: z.object({ data: z.array(z.object({ id: z.uuid(), name: z.string(), all_lists: z.boolean() })) }).transform((answer) => answer.data) })
}

const ingredientsSchema = z
  .object({
    data: z.object({
      list: z.uuid(),
      added: z.array(z.string()),
      reopened: z.array(z.string()),
      skipped: z.array(z.object({ name: z.string(), existing: z.string() })),
      stores: z.record(z.string(), z.string()),
      matches: z.record(z.string(), z.object({ product_id: z.string().nullable(), store: z.string().nullable() })),
    }),
  })
  .transform((answer) => answer.data)
export type IngredientsResult = z.infer<typeof ingredientsSchema>

/** "Naar lijstje": the ingredients of a recipe onto a list. */
export function sendIngredients(list: string, items: { name: string; quantity: number | null; unit: string | null }[], source: string | null, client: ApiClient = api): Promise<IngredientsResult> {
  return client.request(`/api/lists/${list}/ingredients`, { method: 'POST', body: { source, items }, schema: ingredientsSchema })
}

/** Imports the JSON of the add-on's export-lijstjes.js (owner only); answers one line per list. */
export function importLists(exported: unknown, replace: boolean, client: ApiClient = api): Promise<string[]> {
  return client.request('/api/lists/import', {
    method: 'POST',
    body: { export: exported, replace },
    schema: z.object({ data: z.object({ report: z.array(z.string()) }) }).transform((answer) => answer.data.report),
  })
}
