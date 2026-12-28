import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the status monitor (ADR 0071). The owner gets every field; a member gets only the monitors of their
 * projects, without address, mail addresses and details, so those fields are optional here. Times are ISO 8601 in UTC.
 */
const utcTimestamp = z.iso.datetime()

export const monitorStates = ['unknown', 'up', 'degraded', 'down'] as const
export type MonitorState = (typeof monitorStates)[number]

export const monitorLevels = ['error', 'critical', 'alert', 'emergency'] as const
export type MonitorLevel = (typeof monitorLevels)[number]

export const stateLabels: Record<MonitorState, string> = {
  unknown: 'Nog niet gecontroleerd',
  up: 'Werkt',
  degraded: 'Beperkt',
  down: 'Niet bereikbaar',
}

/** Dutch texts for the error codes the backend stores (the same list lives in MonitorErrors.php). */
export const errorLabels: Record<string, string> = {
  unreachable: 'De applicatie antwoordde niet.',
  timeout: 'De applicatie antwoordde niet binnen 10 seconden.',
  tls_error: 'TLS-verbinding mislukt (certificaat?).',
  unexpected_status: 'Onverwachte HTTP-status.',
  unauthorized: 'De health-API weigert het token (401).',
  forbidden: 'De health-API of firewall weigert het token (403).',
  not_found: 'Het health-adres bestaat niet (404).',
  rate_limited: 'De health-API vraagt om rustiger aan te doen (429).',
  invalid_response: 'Het antwoord volgt het health-contract niet.',
  unsupported_contract: 'Onbekende contractversie.',
  reported_down: 'De applicatie meldt zelf dat ze niet werkt.',
  blocked_url: 'Dit adres is niet toegestaan.',
  no_secret: 'Nog geen token ingesteld.',
}

export function errorLabel(code: string | null | undefined): string | null {
  if (code === null || code === undefined) return null
  return errorLabels[code] ?? `Fout (${code}).`
}

const state = z.enum(monitorStates)

export const monitorSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  kind: z.enum(['health', 'http']),
  project: z.object({ id: z.uuid(), label: z.string() }).nullable(),
  state,
  state_since: utcTimestamp.nullable(),
  last_checked_at: utcTimestamp.nullable(),
  last_ok_at: utcTimestamp.nullable(),
  last_error: z.string().nullable(),
  last_latency_ms: z.number().int().nullable(),
  app_version: z.string().nullable(),
  uptime_24h: z.number().nullable(),
  uptime_7d: z.number().nullable(),
  /** Set while the monitor is muted for maintenance; null otherwise. */
  muted_until: utcTimestamp.nullable(),
  /** When the https certificate expires; null for plain http or when it could not be read. */
  ssl_expires_at: utcTimestamp.nullable(),
  // Owner only.
  url: z.string().optional(),
  enabled: z.boolean().optional(),
  expected_status: z.number().int().optional(),
  min_level: z.enum(monitorLevels).optional(),
  notify_emails: z.array(z.string()).optional(),
  last_status: z.number().int().nullable().optional(),
  details: z.array(z.object({ name: z.string(), status: z.string(), detail: z.string().nullable() })).nullable().optional(),
  logs_error: z.string().nullable().optional(),
  token: z.object({ hint: z.string(), updated_at: utcTimestamp }).nullable().optional(),
  created_at: utcTimestamp.optional(),
})
export type Monitor = z.infer<typeof monitorSchema>

const checkSchema = z.object({
  checked_at: utcTimestamp,
  ok: z.boolean(),
  state,
  status: z.number().int().nullable(),
  latency_ms: z.number().int().nullable(),
  error: z.string().nullable(),
})

const incidentSchema = z.object({
  id: z.uuid(),
  kind: z.enum(['down', 'log', 'ssl']),
  title: z.string(),
  task_id: z.uuid().nullable(),
  occurrences: z.number().int(),
  first_seen_at: utcTimestamp,
  last_seen_at: utcTimestamp,
  resolved_at: utcTimestamp.nullable(),
})
export type MonitorIncident = z.infer<typeof incidentSchema>

export const monitorDetailSchema = monitorSchema.extend({ checks: z.array(checkSchema), incidents: z.array(incidentSchema) })
export type MonitorDetail = z.infer<typeof monitorDetailSchema>

const oneMonitor = z.object({ data: monitorSchema }).transform((answer) => answer.data)
const monitorList = z.object({ data: z.array(monitorSchema) }).transform((answer) => answer.data)
const oneDetail = z.object({ data: monitorDetailSchema }).transform((answer) => answer.data)
const queued = z.object({ queued: z.boolean() })

export interface MonitorInput {
  name: string
  kind?: 'health' | 'http'
  url: string
  project_id: string | null
  enabled: boolean
  expected_status: number
  min_level: MonitorLevel
  notify_emails: string[]
  /** ISO time to mute until (at most 30 days ahead); null lifts the mute. */
  muted_until?: string | null
}

/** What the side panel sends to set a token; the Access fields both or neither. */
export interface MonitorTokenInput {
  token: string
  access_client_id?: string | null
  access_client_secret?: string | null
}

const base = (id: string): string => `/api/monitors/${encodeURIComponent(id)}`

export function listMonitors(client: ApiClient = api): Promise<Monitor[]> {
  return client.request('/api/monitors', { schema: monitorList })
}

export function fetchMonitor(id: string, client: ApiClient = api): Promise<MonitorDetail> {
  return client.request(base(id), { schema: oneDetail })
}

export function createMonitor(input: MonitorInput, client: ApiClient = api): Promise<Monitor> {
  return client.request('/api/monitors', { method: 'POST', body: input, schema: oneMonitor })
}

export function updateMonitor(id: string, input: Partial<Omit<MonitorInput, 'kind'>>, client: ApiClient = api): Promise<Monitor> {
  return client.request(base(id), { method: 'PATCH', body: input, schema: oneMonitor })
}

export function deleteMonitor(id: string, client: ApiClient = api): Promise<void> {
  return client.request(base(id), { method: 'DELETE' })
}

/** Sets or replaces the token. Answers 423 when the password has not been confirmed recently. */
export function setMonitorToken(id: string, input: MonitorTokenInput, client: ApiClient = api): Promise<Monitor> {
  return client.request(`${base(id)}/credentials`, { method: 'PUT', body: input, schema: oneMonitor })
}

export function deleteMonitorToken(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`${base(id)}/credentials`, { method: 'DELETE' })
}

export async function checkMonitorNow(id: string, client: ApiClient = api): Promise<void> {
  await client.request(`${base(id)}/check`, { method: 'POST', schema: queued })
}

/** Worst state first, for lists and the "everything works" line. One that is switched off says nothing. */
export function worstState(monitors: readonly Monitor[]): MonitorState | null {
  const checked = monitors.filter((monitor) => monitor.enabled !== false)
  if (checked.length === 0) return null
  for (const wanted of ['down', 'degraded', 'unknown'] as const) {
    if (checked.some((monitor) => monitor.state === wanted)) return wanted
  }
  return 'up'
}

/** Whole days until the certificate expires (negative when it already has); null when unknown. */
export function sslDaysLeft(monitor: Pick<Monitor, 'ssl_expires_at'>, now: Date = new Date()): number | null {
  if (monitor.ssl_expires_at === null) return null
  return Math.floor((new Date(monitor.ssl_expires_at).getTime() - now.getTime()) / 86_400_000)
}

/** How many days left is worth a warning on screen (the backend makes a ticket at the same point). */
export const SSL_WARN_DAYS = 14
