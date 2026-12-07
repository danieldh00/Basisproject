import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * The Cloudflare Access check in front of the app (ADR 0027). Owner only. Changing it needs a recent password
 * confirmation (HTTP 423 otherwise); switching it on again only works when the request comes through Access.
 */
export const accessStateSchema = z.object({
  configured: z.boolean(),
  enabled: z.boolean(),
  through_access: z.boolean(),
  updated_at: z.iso.datetime().nullable(),
})
export type AccessState = z.infer<typeof accessStateSchema>

const oneSchema = z.object({ data: accessStateSchema }).transform((answer) => answer.data)

export function getAccessState(client: ApiClient = api): Promise<AccessState> {
  return client.request('/api/access', { schema: oneSchema })
}

export function setAccessCheck(enabled: boolean, client: ApiClient = api): Promise<AccessState> {
  return client.request('/api/access', { method: 'PUT', body: { enabled }, schema: oneSchema })
}
