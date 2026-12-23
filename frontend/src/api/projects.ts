import { z } from 'zod'

import { api, type ApiClient } from './http'
import { appendTags, tagSchema } from './tags'

/**
 * Client for the projects API (P1, ADR 0014). Every answer is validated against the backend contract.
 * Times are ISO 8601 in UTC; screens show them in Europe/Amsterdam.
 */
export const projectStatuses = ['planned', 'active', 'on_hold', 'done'] as const
export const projectPriorities = ['low', 'normal', 'high'] as const

/** Why the last GitHub sync failed (ADR 0017); codes from the backend enum GithubSyncError. */
export const githubSyncErrors = ['no_token', 'unauthorized', 'not_found', 'rate_limited', 'unreachable', 'invalid_response', 'task_limit'] as const

/** owner/name, the same rule as the backend (Project::GITHUB_REPO_PATTERN). */
export const githubRepoPattern = /^[A-Za-z0-9][A-Za-z0-9-]{0,38}\/[A-Za-z0-9._-]{1,100}$/

export const projectStatusSchema = z.enum(projectStatuses)
export const projectPrioritySchema = z.enum(projectPriorities)

const utcTimestamp = z.iso.datetime()

export const projectSchema = z.object({
  id: z.uuid(),
  code: z.string().regex(/^PRJ-\d{4,}$/),
  name: z.string().min(1).max(200),
  description: z.string().max(10000).nullable(),
  status: projectStatusSchema,
  /** The status follows recent activity (last 14 days) until it is set by hand (ADR 0056). */
  status_auto: z.boolean(),
  /** Claude may approve a tested request through MCP (ADR 0094); the default keeps answers stored by an older version readable. */
  claude_may_approve: z.boolean().default(false),
  priority: projectPrioritySchema,
  /** Done/total of the tasks once the project has tasks (ADR 0016), else the value set by hand. */
  progress: z.number().int().min(0).max(100),
  /** The hand-set value; it counts again once the project has no tasks. */
  manual_progress: z.number().int().min(0).max(100),
  progress_from_tasks: z.boolean(),
  tasks_done: z.number().int().min(0),
  /** Open tasks with status "Bezig" on the task board (ADR 0031). */
  tasks_doing: z.number().int().min(0),
  tasks_total: z.number().int().min(0),
  github_repo: z.string().regex(githubRepoPattern).nullable(),
  github_synced_at: utcTimestamp.nullable(),
  /** Last run, also a failed one. */
  github_sync_attempted_at: utcTimestamp.nullable(),
  github_sync_error: z.enum(githubSyncErrors).nullable(),
  /** By name (ADR 0024). */
  tags: z.array(tagSchema),
  archived_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})

export type Project = z.infer<typeof projectSchema>
export type ProjectStatus = z.infer<typeof projectStatusSchema>
export type ProjectPriority = z.infer<typeof projectPrioritySchema>
export type GithubSyncError = (typeof githubSyncErrors)[number]

export const githubSyncErrorLabels: Record<GithubSyncError, string> = {
  no_token: 'Er is nog geen GitHub-koppeling. Stel die in onder Koppelingen.',
  unauthorized: 'Het GitHub-token is ongeldig of heeft geen toegang tot deze repository.',
  not_found: 'Repository niet gevonden, of de koppeling mag hem niet lezen. Voeg hem toe aan de GitHub App-installatie.',
  rate_limited: 'GitHub-limiet bereikt; het volgende rondje probeert het opnieuw.',
  unreachable: 'GitHub was niet bereikbaar; het volgende rondje probeert het opnieuw.',
  invalid_response: 'GitHub gaf een onverwacht antwoord.',
  task_limit: 'Dit project heeft het maximum aantal taken bereikt.',
}

/** Accepts `owner/name` or a pasted GitHub URL and returns `owner/name`, or null when empty. */
export function normalizeGithubRepo(input: string): string | null {
  const trimmed = input.trim().replace(/^https?:\/\/(www\.)?github\.com\//i, '').replace(/(\.git)?\/?$/, '')
  return trimmed === '' ? null : trimmed
}

/** Fields the owner can set; on update every field is optional. */
export interface ProjectInput {
  name: string
  description?: string | null
  status?: ProjectStatus
  /** true: the status follows the activity; the server ignores nothing, so send no status then. */
  status_auto?: boolean
  priority?: ProjectPriority
  progress?: number
  github_repo?: string | null
  /** The full new set of tag names; unknown names become new tags. */
  tags?: string[]
}

const oneSchema = z.object({ data: projectSchema }).transform((answer) => answer.data)
const listSchema = z.object({ data: z.array(projectSchema) }).transform((answer) => answer.data)

/**
 * A percentage says something for work that ends. An active project with tasks keeps going, so its done/total
 * share is misleading (ADR 0056): show the task counts instead. Hand-set progress without tasks always shows.
 */
export function showsProgress(project: Pick<Project, 'status' | 'tasks_total'>): boolean {
  return project.tasks_total === 0 || project.status !== 'active'
}

/** Dutch labels for the SPA. */
export const projectStatusLabels: Record<ProjectStatus, string> = {
  planned: 'Gepland',
  active: 'Actief',
  on_hold: 'Wacht',
  done: 'Afgerond',
}

export const projectPriorityLabels: Record<ProjectPriority, string> = {
  low: 'Laag',
  normal: 'Normaal',
  high: 'Hoog',
}

export function listProjects(filter: { status?: ProjectStatus; archived?: boolean; tags?: readonly string[] } = {}, client: ApiClient = api): Promise<Project[]> {
  const query = new URLSearchParams()
  if (filter.status) query.set('status', filter.status)
  if (filter.archived) query.set('archived', '1')
  appendTags(query, filter.tags)
  const suffix = query.size > 0 ? `?${query.toString()}` : ''
  return client.request(`/api/projects${suffix}`, { schema: listSchema })
}

export function fetchProject(id: string, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}`, { schema: oneSchema })
}

export function createProject(input: ProjectInput, client: ApiClient = api): Promise<Project> {
  return client.request('/api/projects', { method: 'POST', body: input, schema: oneSchema })
}

export function updateProject(id: string, input: Partial<ProjectInput>, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}`, { method: 'PATCH', body: input, schema: oneSchema })
}

/** Switches "Claude mag goedkeuren via MCP" (ADR 0094). Owner only; answers 423 without a recent password confirmation. */
export function setClaudeApproval(id: string, enabled: boolean, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}/claude-approval`, { method: 'PUT', body: { enabled }, schema: oneSchema })
}

export function archiveProject(id: string, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}/archive`, { method: 'POST', schema: oneSchema })
}

/** Queues a GitHub sync (202); the answer is the project as it is now, before the sync ran. */
export function startGithubSync(id: string, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}/github-sync`, { method: 'POST', schema: oneSchema })
}

export function restoreProject(id: string, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}/archive`, { method: 'DELETE', schema: oneSchema })
}

/** Status of an open task in the projects overview (ADR 0036); done tasks are not in it. */
export const summaryTaskStatusSchema = z.enum(['todo', 'doing', 'waiting'])

/** One project's line in the projects overview (ADR 0036): open tasks per status, reports and the top open tasks. */
export const projectSummarySchema = z.object({
  project_id: z.uuid(),
  todo: z.number().int().min(0),
  doing: z.number().int().min(0),
  waiting: z.number().int().min(0),
  reports_open: z.number().int().min(0),
  /** Open questions on reports this user filed: they have to answer. */
  waiting_on_you: z.number().int().min(0),
  top_tasks: z
    .array(
      z.object({
        id: z.uuid(),
        title: z.string().min(1).max(500),
        status: summaryTaskStatusSchema,
        report: z.object({ id: z.uuid(), code: z.string().regex(/^TAK-\d{4,}$/), waiting_on: z.enum(['you', 'reporter']).nullable() }).nullable(),
      }),
    )
    .max(3),
})
export type ProjectSummary = z.infer<typeof projectSummarySchema>

const summaryListSchema = z.object({ data: z.array(projectSummarySchema).max(500) }).transform((answer) => answer.data)

/** Task figures per visible project, keyed by project id (ADR 0036). */
export async function listProjectSummaries(client: ApiClient = api): Promise<Map<string, ProjectSummary>> {
  const list = await client.request('/api/projects/summaries', { schema: summaryListSchema })
  return new Map(list.map((summary) => [summary.project_id, summary]))
}
