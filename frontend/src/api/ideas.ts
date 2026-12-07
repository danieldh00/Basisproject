import { z } from 'zod'

import { api, type ApiClient } from './http'
import { appendTags, tagSchema } from './tags'

/**
 * Client for the ideas API (P2, ADR 0015). Every answer is validated against the backend contract.
 * Times are ISO 8601 in UTC; screens show them in Europe/Amsterdam.
 */
export const ideaStatuses = ['new', 'exploring', 'parked', 'converted'] as const
/** Statuses the owner can pick; `converted` only comes from converting the idea into a project. */
export const settableIdeaStatuses = ['new', 'exploring', 'parked'] as const

export const ideaStatusSchema = z.enum(ideaStatuses)

const utcTimestamp = z.iso.datetime()

export const ideaSchema = z.object({
  id: z.uuid(),
  code: z.string().regex(/^IDE-\d{4,}$/),
  title: z.string().min(1).max(200),
  description: z.string().max(10000).nullable(),
  status: ideaStatusSchema,
  project: z
    .object({
      id: z.uuid(),
      code: z.string().regex(/^PRJ-\d{4,}$/),
      name: z.string().min(1).max(200),
    })
    .nullable(),
  /** By name (ADR 0024). */
  tags: z.array(tagSchema),
  converted_at: utcTimestamp.nullable(),
  archived_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})

export type Idea = z.infer<typeof ideaSchema>
export type IdeaStatus = z.infer<typeof ideaStatusSchema>
export type SettableIdeaStatus = (typeof settableIdeaStatuses)[number]

/** Fields the owner can set; on update every field is optional. */
export interface IdeaInput {
  title: string
  description?: string | null
  status?: SettableIdeaStatus
  /** The full new set of tag names; unknown names become new tags. */
  tags?: string[]
}

const oneSchema = z.object({ data: ideaSchema }).transform((answer) => answer.data)
const listSchema = z.object({ data: z.array(ideaSchema) }).transform((answer) => answer.data)

/** Dutch labels for the SPA. */
export const ideaStatusLabels: Record<IdeaStatus, string> = {
  new: 'Nieuw',
  exploring: 'Uitwerken',
  parked: 'Geparkeerd',
  converted: 'Omgezet',
}

export function listIdeas(filter: { status?: IdeaStatus; archived?: boolean; tags?: readonly string[] } = {}, client: ApiClient = api): Promise<Idea[]> {
  const query = new URLSearchParams()
  if (filter.status) query.set('status', filter.status)
  if (filter.archived) query.set('archived', '1')
  appendTags(query, filter.tags)
  const suffix = query.size > 0 ? `?${query.toString()}` : ''
  return client.request(`/api/ideas${suffix}`, { schema: listSchema })
}

export function fetchIdea(id: string, client: ApiClient = api): Promise<Idea> {
  return client.request(`/api/ideas/${encodeURIComponent(id)}`, { schema: oneSchema })
}

export function createIdea(input: IdeaInput, client: ApiClient = api): Promise<Idea> {
  return client.request('/api/ideas', { method: 'POST', body: input, schema: oneSchema })
}

export function updateIdea(id: string, input: Partial<IdeaInput>, client: ApiClient = api): Promise<Idea> {
  return client.request(`/api/ideas/${encodeURIComponent(id)}`, { method: 'PATCH', body: input, schema: oneSchema })
}

export function archiveIdea(id: string, client: ApiClient = api): Promise<Idea> {
  return client.request(`/api/ideas/${encodeURIComponent(id)}/archive`, { method: 'POST', schema: oneSchema })
}

export function restoreIdea(id: string, client: ApiClient = api): Promise<Idea> {
  return client.request(`/api/ideas/${encodeURIComponent(id)}/archive`, { method: 'DELETE', schema: oneSchema })
}

/** Creates a project from the idea; the answer is the idea, now `converted` and linked to the project. */
export function convertIdea(id: string, client: ApiClient = api): Promise<Idea> {
  return client.request(`/api/ideas/${encodeURIComponent(id)}/convert`, { method: 'POST', schema: oneSchema })
}
