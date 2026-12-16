import { z } from 'zod'

import { api, type ApiClient } from './http'
import { githubSyncErrors } from './projects'

/**
 * Client for the GitHub activity per project (ADR 0022): CI state on the default branch, open pull requests, latest
 * commits and the live version (latest release plus the commits after it). The queue fetches it every 10 minutes;
 * these calls only read what is stored. Times are ISO 8601 in UTC.
 */
const utcTimestamp = z.iso.datetime()
/**
 * Text of at most `limit` characters as the backend counts them (code points, like mb_substr); `.max()` would count
 * UTF-16 units, so an emoji would count twice.
 */
const chars = (limit: number) => z.string().refine((text) => Array.from(text).length <= limit, `Langer dan ${String(limit)} tekens.`)
const githubUrl = z.url().refine((url) => url.startsWith('https://github.com/'), 'Onverwacht adres voor GitHub.')

export const ciStates = ['success', 'failure', 'pending', 'none'] as const
export type CiState = (typeof ciStates)[number]

/** Parts GitHub refused for lack of a permission. */
export const activityParts = ['commits', 'pulls', 'ci', 'release'] as const

export const activitySummarySchema = z.object({
  project_id: z.uuid(),
  github_repo: chars(140),
  ci_state: z.enum(ciStates).nullable(),
  open_pulls: z.number().int().min(0).nullable(),
  release_tag: chars(255).nullable(),
  commits_since_release: z.number().int().min(0).nullable(),
  unavailable: z.array(z.enum(activityParts)),
  error: z.enum(githubSyncErrors).nullable(),
  fetched_at: utcTimestamp.nullable(),
})
export type ActivitySummary = z.infer<typeof activitySummarySchema>

/** Why the repository snapshot for Claude is cut off (ADR 0052). */
export const snapshotTruncatedReasons = ['tree', 'paths', 'features', 'size'] as const

export const snapshotTruncatedLabels: Record<(typeof snapshotTruncatedReasons)[number], string> = {
  tree: 'GitHub levert niet alle bestanden aan',
  paths: 'de repo heeft meer dan 5000 bestanden',
  features: 'er zijn meer featurebestanden dan de limiet',
  size: 'de featurebestanden zijn samen te groot',
}

/** The repository snapshot Claude reads over MCP; null until it was read once. */
export const repoSnapshotSchema = z.object({
  feature_count: z.number().int().min(0).nullable(),
  truncated: z.boolean(),
  truncated_reason: z.enum(snapshotTruncatedReasons).nullable(),
  error: z.enum(githubSyncErrors).nullable(),
  fetched_at: utcTimestamp.nullable(),
})
export type RepoSnapshot = z.infer<typeof repoSnapshotSchema>

export const activitySchema = activitySummarySchema.extend({
  repo_snapshot: repoSnapshotSchema.nullable(),
  default_branch: chars(255).nullable(),
  ci_url: githubUrl.nullable(),
  ci_at: utcTimestamp.nullable(),
  pulls: z
    .array(
      z.object({
        number: z.number().int().min(1),
        title: chars(200),
        draft: z.boolean(),
        author: chars(100).nullable(),
        at: utcTimestamp,
        url: githubUrl,
      }),
    )
    .max(5),
  commits: z
    .array(
      z.object({
        sha: z.string().regex(/^[0-9a-f]{40}$/),
        message: chars(200),
        author: chars(100).nullable(),
        at: utcTimestamp,
        url: githubUrl,
      }),
    )
    .max(5),
  release_url: githubUrl.nullable(),
  release_at: utcTimestamp.nullable(),
  attempted_at: utcTimestamp.nullable(),
})
export type ProjectActivity = z.infer<typeof activitySchema>

export const ciStateLabels: Record<CiState, string> = {
  success: 'CI groen',
  failure: 'CI faalt',
  pending: 'CI loopt',
  none: 'geen CI',
}

/** Same cap as the board in the backend (ListProjectsController::LIMIT). */
const BOARD_LIMIT = 500
const summaryList = z.object({ data: z.array(activitySummarySchema).max(BOARD_LIMIT) }).transform((answer) => answer.data)
const oneActivity = z.object({ data: activitySchema.nullable() }).transform((answer) => answer.data)

/** Short activity of all active projects with a repository, keyed by project id, for the board. */
export async function listActivity(client: ApiClient = api): Promise<Map<string, ActivitySummary>> {
  const rows = await client.request('/api/projects/activity', { schema: summaryList })
  return new Map(rows.map((row) => [row.project_id, row]))
}

/** Full activity of one project; null while nothing was fetched yet. */
export function fetchActivity(projectId: string, client: ApiClient = api): Promise<ProjectActivity | null> {
  return client.request(`/api/projects/${encodeURIComponent(projectId)}/activity`, { schema: oneActivity })
}

/** "v0.3.0", "v0.3.0 + 4" (commits after the release) or null without a release. */
export function liveVersion(activity: Pick<ActivitySummary, 'release_tag' | 'commits_since_release'>): string | null {
  if (activity.release_tag === null) return null
  const ahead = activity.commits_since_release ?? 0
  return ahead > 0 ? `${activity.release_tag} + ${String(ahead)}` : activity.release_tag
}

/** The backend reads at most this many open pull requests per project (one page). */
export const OPEN_PULLS_LIMIT = 100

/** Open pull requests as text; a full page means there may be more ("100+"). */
export function openPullsText(count: number): string {
  return count >= OPEN_PULLS_LIMIT ? `${String(OPEN_PULLS_LIMIT)}+` : String(count)
}
