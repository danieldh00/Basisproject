import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * The installed and the latest available version of the app itself (ADR 0044, Instellingen → Versie). The latest
 * version is read from GitHub by the server's queue, so it can be missing (`latest` null) or carry the reason the last
 * check failed.
 */
const releaseSchema = z.object({ tag: z.string().max(255), url: z.url().max(500), at: z.iso.datetime({ offset: true }) })
const headSchema = z.object({ sha: z.string().regex(/^[0-9a-f]{40}$/), url: z.url().max(500), at: z.iso.datetime({ offset: true }) })

export const appVersionSchema = z.object({
  installed: z.string().max(100),
  commit: z.string().nullable(),
  channel: z.enum(['release', 'master', 'unknown']),
  mcp: z.string().max(50),
  latest: z
    .object({
      release: releaseSchema.nullable(),
      head: headSchema.nullable(),
      checked_at: z.iso.datetime({ offset: true }),
      error: z.string().max(50).nullable(),
    })
    .nullable(),
  update_available: z.boolean().nullable(),
  /** The stack on the server (PostgreSQL, tunnel) is another one than this version was tested with; null when that cannot be said. */
  stack_outdated: z.boolean().nullable().default(null),
})
export type AppVersion = z.infer<typeof appVersionSchema>

export function fetchAppVersion(client: ApiClient = api): Promise<AppVersion> {
  return client.request('/api/app/version', { schema: z.object({ data: appVersionSchema }).transform((answer) => answer.data) })
}

/** Queues a fresh check of the latest version (ADR 0050); the answer arrives later via fetchAppVersion. */
export function requestVersionCheck(client: ApiClient = api): Promise<void> {
  return client.request('/api/app/version/check', { method: 'POST', schema: z.object({ data: z.object({ queued: z.boolean() }) }) }).then(() => undefined)
}
