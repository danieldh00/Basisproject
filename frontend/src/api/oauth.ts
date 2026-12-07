import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the consent screen of the MCP connector (ADR 0019). The backend parks the OAuth request in the
 * session; this reads who asks (client name and redirect host), for which scopes, and the two tokens the
 * approve/deny form posts back (Passport's auth_token and the CSRF token). 404 = nothing pending.
 */
export const pendingAuthorizationSchema = z.object({
  client_name: z.string().min(1),
  redirect_host: z.string(),
  scopes: z.array(z.object({ id: z.string(), description: z.string() })),
  auth_token: z.string().min(1),
  csrf_token: z.string().min(1),
})

export type PendingAuthorization = z.infer<typeof pendingAuthorizationSchema>

const answerSchema = z.object({ data: pendingAuthorizationSchema }).transform((answer) => answer.data)

/** Reads the authorization request that waits for the owner's answer; rejects with a 404 ApiError when there is none. */
export function fetchPendingAuthorization(client: ApiClient = api): Promise<PendingAuthorization> {
  return client.request('/api/oauth/pending', { schema: answerSchema })
}

/**
 * The OAuth authorize URL to reopen after signing in (`/koppelen/start?terug=...`), or null when the value is
 * anything else. Only this one same-origin path is allowed, so the parameter cannot become an open redirect. A `//`
 * further on is fine: after the fixed prefix it is part of the query (an unencoded redirect_uri), never a host.
 */
export function authorizeTarget(value: unknown): string | null {
  if (typeof value !== 'string' || !value.startsWith('/oauth/authorize?') || value.includes('\\')) {
    return null
  }
  return value
}
