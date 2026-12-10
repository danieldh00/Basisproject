import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * "Nu updaten" on Instellingen → Versie (ADR 0046). The server only asks the host to update; the host reports its
 * progress, which this client reads. Starting needs a recent password confirmation (HTTP 423 otherwise).
 */
export const updateRunSchema = z.object({
  state: z.enum(['bezig', 'geslaagd', 'mislukt', 'ongewijzigd']),
  step: z.enum(['ophalen', 'starten', 'terugzetten', 'klaar']),
  trigger: z.enum(['aanvraag', 'timer']),
  started_at: z.string().nullable(),
  finished_at: z.string().nullable(),
  message: z.string().max(300),
})
export type UpdateRun = z.infer<typeof updateRunSchema>

export const updateStateSchema = z.object({
  supported: z.boolean(),
  pending: z.boolean(),
  run: updateRunSchema.nullable(),
})
export type UpdateState = z.infer<typeof updateStateSchema>

const oneSchema = z.object({ data: updateStateSchema }).transform((answer) => answer.data)

export function fetchUpdateState(client: ApiClient = api): Promise<UpdateState> {
  return client.request('/api/app/update', { schema: oneSchema })
}

/** `force` retries images that failed before; the server only honours it after a failed run. */
export function startUpdate(force: boolean, client: ApiClient = api): Promise<UpdateState> {
  return client.request('/api/app/update', { method: 'POST', body: { force }, schema: oneSchema })
}
