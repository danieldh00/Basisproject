import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Bouwtokens (ADR 0034): long-lived /mcp tokens for a builder account, so its own Claude (for example a scheduled
 * task) reaches the dashboard without the OAuth connector. Owner only; creating and revoking need a recent password
 * confirmation (HTTP 423 otherwise). The token itself is only in the answer to creating, once.
 */
export const builderTokenSchema = z.object({
  id: z.uuid(),
  user_id: z.uuid(),
  user_name: z.string().max(100),
  name: z.string().max(100),
  hint: z.string().max(4),
  expires_at: z.iso.datetime().nullable(),
  last_used_at: z.iso.datetime().nullable(),
  revoked_at: z.iso.datetime().nullable(),
  created_at: z.iso.datetime().nullable(),
  active: z.boolean(),
})
export type BuilderToken = z.infer<typeof builderTokenSchema>

const listSchema = z.object({ data: z.array(builderTokenSchema).max(200) }).transform((answer) => answer.data)
const createdSchema = z.object({
  data: builderTokenSchema,
  token: z.string().startsWith('dhb_').max(200),
  mcp_url: z.url(),
})
export type CreatedBuilderToken = z.infer<typeof createdSchema>

export interface BuilderTokenInput {
  user_id: string
  name: string
  /** `JJJJ-MM-DD`, valid through that day; null = until revoked. */
  expires_at: string | null
}

export function listBuilderTokens(client: ApiClient = api): Promise<BuilderToken[]> {
  return client.request('/api/builder-tokens', { schema: listSchema })
}

export function createBuilderToken(input: BuilderTokenInput, client: ApiClient = api): Promise<CreatedBuilderToken> {
  return client.request('/api/builder-tokens', { method: 'POST', body: input, schema: createdSchema })
}

export function revokeBuilderToken(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/builder-tokens/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

/** The block for `.mcp.json` in Claude Code (or a scheduled task's repository): HTTP transport with the token as header. */
export function mcpConfig(created: Pick<CreatedBuilderToken, 'token' | 'mcp_url'>): string {
  const config = {
    mcpServers: {
      dashboard: {
        type: 'http',
        url: created.mcp_url,
        headers: { Authorization: `Bearer ${created.token}` },
      },
    },
  }
  return JSON.stringify(config, null, 2)
}
