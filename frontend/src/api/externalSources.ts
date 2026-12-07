import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for external sources (ADR 0018). The dashboard reads a mirror of each source; writes are queued changes
 * that the queue sends to the source. Every answer is validated; times are ISO 8601 in UTC.
 */
const utcTimestamp = z.iso.datetime()

export const sourceErrors = [
  'no_secret',
  'unauthorized',
  'forbidden',
  'not_found',
  'rate_limited',
  'unreachable',
  'invalid_response',
  'unsupported_contract',
  'rejected',
  'version_conflict',
] as const
export type SourceErrorCode = (typeof sourceErrors)[number]

/** Dutch texts for the error codes the backend stores (sync errors and failed changes). */
export const sourceErrorLabels: Record<SourceErrorCode, string> = {
  no_secret: 'Er is nog geen token ingesteld voor deze bron.',
  unauthorized: 'De bron weigert het token (401).',
  forbidden: 'De bron of Cloudflare Access weigert de toegang (403).',
  not_found: 'De bron heeft geen admin-API op dit adres.',
  rate_limited: 'De bron vraagt om even te wachten (te veel verzoeken).',
  unreachable: 'De bron is niet bereikbaar.',
  invalid_response: 'De bron gaf een antwoord dat niet aan het contract voldoet.',
  unsupported_contract: 'De bron gebruikt een contractversie die het dashboard niet kent.',
  rejected: 'De bron heeft de wijziging geweigerd.',
  version_conflict: 'Het record is intussen bij de bron gewijzigd.',
}

/** Unknown codes (a newer backend) still show something sensible. */
export function sourceErrorLabel(code: string | null): string | null {
  if (code === null) return null
  return (sourceErrorLabels as Record<string, string | undefined>)[code] ?? `Fout bij de bron (${code}).`
}

const errorCode = z.string().max(32)

export const collectionSummarySchema = z.object({
  name: z.string().regex(/^[A-Za-z][A-Za-z0-9_-]{0,63}$/),
  label: z.string().min(1).max(120),
  writable: z.boolean(),
  creatable: z.boolean(),
  deletable: z.boolean(),
  count: z.number().int().min(0),
  synced_at: utcTimestamp.nullable(),
})

export const fieldSchema = z.object({
  name: z.string().regex(/^[A-Za-z][A-Za-z0-9_-]{0,63}$/),
  label: z.string().min(1).max(120),
  type: z.string().max(32),
  known: z.boolean(),
  editable: z.boolean(),
  required: z.boolean(),
  maxLength: z.number().int().optional(),
  min: z.number().optional(),
  max: z.number().optional(),
  options: z.array(z.object({ value: z.union([z.string(), z.number()]), label: z.string() })).optional(),
  collection: z.string().optional(),
  schemaRef: z.string().optional(),
})

export const collectionSchema = collectionSummarySchema.extend({
  title_field: z.string().nullable(),
  contract_version: z.string().nullable(),
  fields: z.array(fieldSchema),
})

/** Token status (ADR 0020): never the token itself, only whether it is set and its last four characters. */
const credentialsSchema = z.object({
  stored: z.boolean(),
  hint: z.string().max(4).nullable(),
  access: z.boolean(),
  updated_at: utcTimestamp.nullable(),
})

const openChangesSchema = z.object({ pending: z.number().int(), conflict: z.number().int(), failed: z.number().int() })

export const sourceSchema = z.object({
  id: z.uuid(),
  name: z.string().min(1).max(80),
  base_url: z.string().max(300),
  secret_ref: z.string().max(40).nullable(),
  enabled: z.boolean(),
  contract_version: z.string().nullable(),
  app_name: z.string().nullable(),
  app_version: z.string().nullable(),
  last_sync_at: utcTimestamp.nullable(),
  sync_attempted_at: utcTimestamp.nullable(),
  sync_error: errorCode.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
  collections: z.array(collectionSummarySchema),
  open_changes: openChangesSchema,
  credentials: credentialsSchema,
})

export const changeStatuses = ['pending', 'done', 'conflict', 'failed'] as const
export const changeSchema = z.object({
  id: z.uuid(),
  collection: z.string().nullable(),
  remote_id: z.string().nullable(),
  action: z.enum(['create', 'update', 'delete']),
  payload: z.record(z.string(), z.unknown()).nullable(),
  base_version: z.number().int().nullable(),
  status: z.enum(changeStatuses),
  error: errorCode.nullable(),
  message: z.string().nullable(),
  request_id: z.uuid(),
  processed_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
})

export const recordSchema = z.object({
  remote_id: z.string().min(1).max(200),
  version: z.number().int(),
  deleted: z.boolean(),
  data: z.record(z.string(), z.unknown()),
  synced_at: utcTimestamp,
  change: changeSchema.nullable(),
})

export type ExternalSource = z.infer<typeof sourceSchema>
export type SourceCredentialsStatus = z.infer<typeof credentialsSchema>
export type CollectionSummary = z.infer<typeof collectionSummarySchema>
export type ExternalCollection = z.infer<typeof collectionSchema>
export type ExternalField = z.infer<typeof fieldSchema>
export type ExternalRecord = z.infer<typeof recordSchema>
export type ExternalChange = z.infer<typeof changeSchema>

const pageSchema = z.object({
  data: z.array(recordSchema),
  collection: collectionSchema,
  meta: z.object({
    page: z.number().int(),
    per_page: z.number().int(),
    total: z.number().int(),
    last_page: z.number().int(),
  }),
})
export type RecordPage = z.infer<typeof pageSchema>

const oneSource = z.object({ data: sourceSchema }).transform((answer) => answer.data)
const sourceList = z.object({ data: z.array(sourceSchema) }).transform((answer) => answer.data)
const oneChange = z.object({ data: changeSchema }).transform((answer) => answer.data)
const changeList = z.object({ data: z.array(changeSchema) }).transform((answer) => answer.data)
const oneRecord = z.object({ data: recordSchema }).transform((answer) => answer.data)

export interface SourceInput {
  name: string
  base_url: string
  secret_ref?: string | null
  enabled?: boolean
}

/** What the side panel sends to set a token; the Access fields both or neither. */
export interface CredentialsInput {
  token: string
  access_client_id?: string | null
  access_client_secret?: string | null
}

export interface RecordQuery {
  q?: string
  page?: number
  perPage?: number
  deleted?: boolean
  sort?: string
  dir?: 'asc' | 'desc'
}

const base = (sourceId: string): string => `/api/external-sources/${encodeURIComponent(sourceId)}`
const records = (sourceId: string, collection: string): string =>
  `${base(sourceId)}/collections/${encodeURIComponent(collection)}/records`

export function listSources(client: ApiClient = api): Promise<ExternalSource[]> {
  return client.request('/api/external-sources', { schema: sourceList })
}

export function fetchSource(id: string, client: ApiClient = api): Promise<ExternalSource> {
  return client.request(base(id), { schema: oneSource })
}

export function createSource(input: SourceInput, client: ApiClient = api): Promise<ExternalSource> {
  return client.request('/api/external-sources', { method: 'POST', body: input, schema: oneSource })
}

export function updateSource(id: string, input: Partial<SourceInput>, client: ApiClient = api): Promise<ExternalSource> {
  return client.request(base(id), { method: 'PATCH', body: input, schema: oneSource })
}

export function deleteSource(id: string, client: ApiClient = api): Promise<void> {
  return client.request(base(id), { method: 'DELETE' })
}

/** Sets or replaces the token. Answers 423 when the password has not been confirmed recently. */
export function setSourceCredentials(id: string, input: CredentialsInput, client: ApiClient = api): Promise<ExternalSource> {
  return client.request(`${base(id)}/credentials`, { method: 'PUT', body: input, schema: oneSource })
}

export function deleteSourceCredentials(id: string, client: ApiClient = api): Promise<ExternalSource> {
  return client.request(`${base(id)}/credentials`, { method: 'DELETE', schema: oneSource })
}

export function startSourceSync(id: string, client: ApiClient = api): Promise<ExternalSource> {
  return client.request(`${base(id)}/sync`, { method: 'POST', schema: oneSource })
}

export function listRecords(sourceId: string, collection: string, query: RecordQuery = {}, client: ApiClient = api): Promise<RecordPage> {
  const params = new URLSearchParams()
  if (query.q) params.set('q', query.q)
  if (query.page !== undefined) params.set('page', String(query.page))
  if (query.perPage !== undefined) params.set('per_page', String(query.perPage))
  if (query.deleted) params.set('deleted', '1')
  if (query.sort) params.set('sort', query.sort)
  if (query.dir) params.set('dir', query.dir)
  const suffix = params.size > 0 ? `?${params.toString()}` : ''
  return client.request(`${records(sourceId, collection)}${suffix}`, { schema: pageSchema })
}

export function fetchRecord(sourceId: string, collection: string, remoteId: string, client: ApiClient = api): Promise<ExternalRecord> {
  return client.request(`${records(sourceId, collection)}/${encodeURIComponent(remoteId)}`, { schema: oneRecord })
}

export function createRecord(sourceId: string, collection: string, data: Record<string, unknown>, client: ApiClient = api): Promise<ExternalChange> {
  return client.request(records(sourceId, collection), { method: 'POST', body: { data }, schema: oneChange })
}

export function updateRecord(
  sourceId: string,
  collection: string,
  remoteId: string,
  version: number,
  data: Record<string, unknown>,
  client: ApiClient = api,
): Promise<ExternalChange> {
  return client.request(`${records(sourceId, collection)}/${encodeURIComponent(remoteId)}`, {
    method: 'PUT',
    body: { version, data },
    schema: oneChange,
  })
}

export function deleteRecord(sourceId: string, collection: string, remoteId: string, version: number, client: ApiClient = api): Promise<ExternalChange> {
  return client.request(`${records(sourceId, collection)}/${encodeURIComponent(remoteId)}`, {
    method: 'DELETE',
    body: { version },
    schema: oneChange,
  })
}

export function listChanges(sourceId: string, client: ApiClient = api): Promise<ExternalChange[]> {
  return client.request(`${base(sourceId)}/changes`, { schema: changeList })
}

export function retryChange(sourceId: string, changeId: string, client: ApiClient = api): Promise<ExternalChange> {
  return client.request(`${base(sourceId)}/changes/${encodeURIComponent(changeId)}/retry`, { method: 'POST', schema: oneChange })
}

export function dismissChange(sourceId: string, changeId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${base(sourceId)}/changes/${encodeURIComponent(changeId)}`, { method: 'DELETE' })
}
