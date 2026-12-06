import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the backend's status endpoint (GET /api/status).
 * Used as a smoke test that the SPA can reach the API through the shared origin.
 */
export const apiStatusSchema = z.object({
  status: z.literal('ok'),
  version: z.string(),
})

export type ApiStatus = z.infer<typeof apiStatusSchema>

export function fetchStatus(client: ApiClient = api): Promise<ApiStatus> {
  return client.request('/api/status', { schema: apiStatusSchema })
}
