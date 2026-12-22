import { z } from 'zod'

import { houseModelSchema, type HouseModel } from '@/huis/model/schema'

import { api, type ApiClient } from './http'

/**
 * Client for the live house page and its koppeling (ADR 0077). The browser never talks to Home Assistant itself and
 * never sees the token: only its last four characters. Saving and removing need a recent password confirmation (423).
 */
const utcTimestamp = z.iso.datetime()

export const houseConnectionSchema = z.object({
  base_url: z.url().refine((url) => url.startsWith('https://'), 'Onverwacht adres.'),
  entity_id: z.string().max(255),
  token_hint: z.string().max(4),
  error: z.string().max(32).nullable(),
  checked_at: utcTimestamp.nullable(),
})
export type HouseConnection = z.infer<typeof houseConnectionSchema>

export const houseLiveSchema = z.object({
  connected: z.boolean(),
  /** False when the last successful read is too old to call the value current. */
  live: z.boolean(),
  error: z.string().max(32).nullable(),
  value: z
    .object({
      name: z.string(),
      state: z.string(),
      unit: z.string().nullable(),
      changed_at: utcTimestamp,
      seen_at: utcTimestamp,
    })
    .nullable(),
})
export type HouseLive = z.infer<typeof houseLiveSchema>

const oneConnection = z.object({ data: houseConnectionSchema.nullable() }).transform((answer) => answer.data)
const oneLive = z.object({ data: houseLiveSchema }).transform((answer) => answer.data)

const errorLabels: Record<string, string> = {
  unreachable: 'Home Assistant is niet bereikbaar. Er wordt vanzelf opnieuw geprobeerd.',
  unauthorized: 'Home Assistant weigert het token. Maak een nieuw token en sla het op.',
  entity_missing: 'Deze sensor bestaat niet in Home Assistant, of het token mag hem niet lezen.',
  invalid_response: 'Home Assistant gaf een onverwacht antwoord.',
  blocked_url: 'Dit adres mag het dashboard niet gebruiken.',
}

export function houseErrorLabel(code: string | null): string | null {
  if (code === null) return null
  return errorLabels[code] ?? `Fout bij Home Assistant (${code}).`
}

export interface HouseConnectionInput {
  base_url: string
  entity_id: string
  /** Empty keeps the stored token; the server refuses that for a new address. */
  token: string
}

const connectionPath = '/api/house/connection'

export function fetchHouseConnection(client: ApiClient = api): Promise<HouseConnection | null> {
  return client.request(connectionPath, { schema: oneConnection })
}

export function saveHouseConnection(input: HouseConnectionInput, client: ApiClient = api): Promise<HouseConnection | null> {
  return client.request(connectionPath, { method: 'PUT', body: input, schema: oneConnection })
}

export function removeHouseConnection(client: ApiClient = api): Promise<HouseConnection | null> {
  return client.request(connectionPath, { method: 'DELETE', schema: oneConnection })
}

export function fetchHouseLive(client: ApiClient = api): Promise<HouseLive> {
  return client.request('/api/house/live', { schema: oneLive })
}

const modelPath = '/api/house/model'

/** The private house file (ADR 0078), or null when none is uploaded yet. */
const oneModel = z.object({ data: z.object({ uploaded_at: utcTimestamp, model: houseModelSchema }).nullable() }).transform((answer) => answer.data)
export type StoredHouse = z.infer<typeof oneModel>

export function fetchHouseModel(client: ApiClient = api): Promise<StoredHouse> {
  return client.request(modelPath, { schema: oneModel })
}

export function saveHouseModel(model: HouseModel, client: ApiClient = api): Promise<StoredHouse> {
  return client.request(modelPath, { method: 'PUT', body: { model }, schema: oneModel })
}

export function removeHouseModel(client: ApiClient = api): Promise<StoredHouse> {
  return client.request(modelPath, { method: 'DELETE', schema: oneModel })
}
