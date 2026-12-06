import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the projects API (P1, ADR 0014). Every answer is validated against the backend contract.
 * Times are ISO 8601 in UTC; screens show them in Europe/Amsterdam.
 */
export const projectStatuses = ['planned', 'active', 'on_hold', 'done'] as const
export const projectPriorities = ['low', 'normal', 'high'] as const

export const projectStatusSchema = z.enum(projectStatuses)
export const projectPrioritySchema = z.enum(projectPriorities)

const utcTimestamp = z.iso.datetime()

export const projectSchema = z.object({
  id: z.uuid(),
  code: z.string().regex(/^PRJ-\d{4,}$/),
  name: z.string().min(1).max(200),
  description: z.string().max(10000).nullable(),
  status: projectStatusSchema,
  priority: projectPrioritySchema,
  progress: z.number().int().min(0).max(100),
  archived_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})

export type Project = z.infer<typeof projectSchema>
export type ProjectStatus = z.infer<typeof projectStatusSchema>
export type ProjectPriority = z.infer<typeof projectPrioritySchema>

/** Fields the owner can set; on update every field is optional. */
export interface ProjectInput {
  name: string
  description?: string | null
  status?: ProjectStatus
  priority?: ProjectPriority
  progress?: number
}

const oneSchema = z.object({ data: projectSchema }).transform((answer) => answer.data)
const listSchema = z.object({ data: z.array(projectSchema) }).transform((answer) => answer.data)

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

export function listProjects(filter: { status?: ProjectStatus; archived?: boolean } = {}, client: ApiClient = api): Promise<Project[]> {
  const query = new URLSearchParams()
  if (filter.status) query.set('status', filter.status)
  if (filter.archived) query.set('archived', '1')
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

export function archiveProject(id: string, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}/archive`, { method: 'POST', schema: oneSchema })
}

export function restoreProject(id: string, client: ApiClient = api): Promise<Project> {
  return client.request(`/api/projects/${encodeURIComponent(id)}/archive`, { method: 'DELETE', schema: oneSchema })
}
