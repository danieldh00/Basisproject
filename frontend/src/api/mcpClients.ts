import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * AI apps (OAuth clients such as the Claude connector) that can use the dashboard through /mcp on the owner's behalf
 * (ADR 0019, Instellingen → AI-koppeling, ADR 0025). Revoking needs a recent password confirmation (HTTP 423
 * otherwise).
 */
export const connectedClientSchema = z.object({
  id: z.uuid(),
  name: z.string().max(255),
  redirect_host: z.string().max(255).nullable(),
  connected_at: z.iso.datetime(),
  last_token_at: z.iso.datetime(),
})
export type ConnectedClient = z.infer<typeof connectedClientSchema>

const listSchema = z.object({ data: z.array(connectedClientSchema).max(500) }).transform((answer) => answer.data)

export function listConnectedClients(client: ApiClient = api): Promise<ConnectedClient[]> {
  return client.request('/api/mcp/clients', { schema: listSchema })
}

export function revokeConnectedClient(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/mcp/clients/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
