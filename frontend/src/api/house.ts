import { z } from 'zod'

import type { Wish } from '@/huis/model/control'
import { foundDevicesSchema } from '@/huis/model/devices'
import { layoutSchema, type Layout, type Placing } from '@/huis/model/layout'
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
  refused: 'Home Assistant weigert deze opdracht.',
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

/** The devices as Home Assistant lists them (ADR 0080); null without a connection. */
const oneDevices = z.object({ data: z.object({
  /** `pending`: the server is still asking Home Assistant, ask again shortly. */
  status: z.enum(['pending', 'ready', 'failed']),
  error: z.string().max(32).nullable(),
  devices: foundDevicesSchema.nullable(),
  layout: layoutSchema,
  /** When the house file was saved last; missing while the server is older than this page. */
  house_at: utcTimestamp.nullish(),
}).nullable() }).transform((answer) => answer.data)
export type HouseDeviceList = z.infer<typeof oneDevices>

export function fetchHouseDevices(client: ApiClient = api): Promise<HouseDeviceList> {
  return client.request('/api/house/devices', { schema: oneDevices })
}

/** An empty PHP array arrives as [] where an object is meant. */
const attributes = z.preprocess(
  (value) => (Array.isArray(value) ? {} : value),
  z.object({
    brightness: z.number(),
    rgb_color: z.tuple([z.number(), z.number(), z.number()]),
    color_temp_kelvin: z.number(),
    min_color_temp_kelvin: z.number(),
    max_color_temp_kelvin: z.number(),
    supported_color_modes: z.array(z.string()),
    current_temperature: z.number(),
    temperature: z.number(),
    hvac_action: z.string(),
    hvac_modes: z.array(z.string()),
    min_temp: z.number(),
    max_temp: z.number(),
    target_temp_step: z.number(),
    humidity: z.number(),
    wind_speed: z.number(),
    wind_bearing: z.number(),
    cloud_coverage: z.number(),
    pressure: z.number(),
    elevation: z.number(),
    azimuth: z.number(),
    device_class: z.string(),
  }).partial(),
)
const forecastHour = z.object({
  time: utcTimestamp,
  condition: z.string().optional(),
  temperature: z.number().optional(),
  /** Only in the forecast per day. */
  templow: z.number().optional(),
  precipitation: z.number().optional(),
  precipitation_probability: z.number().optional(),
  wind_speed: z.number().optional(),
  wind_bearing: z.number().optional(),
  cloud_coverage: z.number().optional(),
})
export type ForecastHour = z.infer<typeof forecastHour>

/** A command on its way to Home Assistant (ADR 0081); `done` only when Home Assistant reports the new state. */
const command = z.object({
  id: z.string(),
  device: z.string(),
  action: z.string(),
  status: z.enum(['waiting', 'sent', 'done', 'failed']),
  error: z.string().max(32).nullable(),
})
export type HouseCommand = z.infer<typeof command>
const oneCommand = z.object({ data: command }).transform((answer) => answer.data)

export function sendHouseCommand(wish: Wish, client: ApiClient = api): Promise<HouseCommand> {
  return client.request('/api/house/commands', { method: 'POST', body: wish, schema: oneCommand })
}

const oneLayout = z.object({ data: layoutSchema }).transform((answer) => answer.data)

/** Saves where one device or stream belongs; an empty placing gives it back its own spot. */
export function saveHousePlacing(item: string, placing: Placing, client: ApiClient = api): Promise<Layout> {
  return client.request(`/api/house/layout/${item}`, { method: 'PUT', body: placing, schema: oneLayout })
}

export const houseStatesSchema = z.object({
  connected: z.boolean(),
  live: z.boolean(),
  error: z.string().max(32).nullable(),
  seen_at: utcTimestamp.nullable(),
  states: z.record(z.string(), z.object({
    name: z.string(),
    state: z.string(),
    unit: z.string().nullable(),
    changed_at: utcTimestamp,
    /** Last time Home Assistant heard from the device, also when the value stayed the same. */
    reported_at: utcTimestamp,
    attributes,
  })),
  /** Those of the last minute, oldest first. */
  commands: z.array(command).default([]),
  forecast: z.object({ fetched_at: utcTimestamp, failed: z.boolean(), hours: z.array(forecastHour), days: z.array(forecastHour).default([]) }).nullable(),
})
export type HouseStates = z.infer<typeof houseStatesSchema>
const oneStates = z.object({ data: houseStatesSchema }).transform((answer) => answer.data)

/** Asked every two seconds, so a connection that hangs is soon known: then the page no longer says "Live". */
const LIVE_TIMEOUT_MS = 8000

export function fetchHouseStates(client: ApiClient = api): Promise<HouseStates> {
  return client.request('/api/house/states', { schema: oneStates, timeoutMs: LIVE_TIMEOUT_MS })
}

/** Whether Home Assistant has more for this period than the answer holds: `coming` = being fetched, ask again shortly; `failed` = not now. */
const newer = z.enum(['none', 'coming', 'failed']).default('none')

export const houseHistorySchema = z.object({
  /** `pending`: the server is fetching it from Home Assistant, ask again shortly. */
  status: z.enum(['pending', 'ready', 'failed']),
  newer,
  fetched_at: utcTimestamp.nullable(),
  start: utcTimestamp,
  end: utcTimestamp,
  /** For one day: every meter at the end of the last whole hour. */
  readings: z.record(z.string(), z.number()).default({}),
  series: z.record(z.string(), z.array(z.object({
    /** Seconds since 1970. */
    start: z.number(),
    change: z.number().nullable(),
    mean: z.number().nullable(),
    min: z.number().nullable(),
    max: z.number().nullable(),
  }))),
})
export type HouseHistory = z.infer<typeof houseHistorySchema>
export type HistoryPeriod = 'day' | 'week' | 'month' | 'year'
export type HistoryQuestion = { period: HistoryPeriod; date: string } | { device: string }
const oneHistory = z.object({ data: houseHistorySchema }).transform((answer) => answer.data)

export function fetchHouseHistory(question: HistoryQuestion, client: ApiClient = api): Promise<HouseHistory> {
  return client.request(`/api/house/history?${new URLSearchParams(question).toString()}`, { schema: oneHistory })
}

/** The weather, the lamps and who was at home on one day, as Home Assistant recorded them (ADR 0082). */
export const houseDaySchema = z.object({
  status: z.enum(['pending', 'ready', 'failed']),
  newer,
  fetched_at: utcTimestamp.nullable(),
  weather: z.array(z.object({
    /** Seconds since 1970. */
    at: z.number(),
    condition: z.string(),
    temperature: z.number().optional(),
    humidity: z.number().optional(),
    wind: z.number().optional(),
    bearing: z.number().optional(),
    clouds: z.number().optional(),
  })),
  /** Every change: time, on, brightness (0-255), colour temperature and colour. */
  lamps: z.record(z.string(), z.array(z.tuple([z.number(), z.boolean(), z.number().nullable(), z.number().nullable(), z.tuple([z.number(), z.number(), z.number()]).nullable()]))),
  /** Every time somebody came or went: time, at home. Days from before this was kept have none. */
  persons: z.record(z.string(), z.array(z.tuple([z.number(), z.boolean()]))).default({}),
})
export type HouseDayLog = z.infer<typeof houseDaySchema>
const oneDay = z.object({ data: houseDaySchema }).transform((answer) => answer.data)

export function fetchHouseDay(date: string, client: ApiClient = api): Promise<HouseDayLog> {
  return client.request(`/api/house/day?date=${date}`, { schema: oneDay })
}
