import { z } from 'zod'

import { api, type ApiClient } from './http'
import { projectStatusSchema } from './projects'
import { ideaStatusSchema } from './ideas'
import { appendTags, tagSchema } from './tags'

/**
 * Client for the global search over projects, tasks and ideas (ADR 0024). Results per kind, best match
 * first; `more` says the kind has more results than the limit.
 */
export const searchKinds = ['projects', 'tasks', 'ideas'] as const
export type SearchKind = (typeof searchKinds)[number]

/** The backend needs at least this many characters, unless tags are given. */
export const minSearchLength = 2

const projectHitSchema = z.object({
  id: z.uuid(),
  code: z.string().regex(/^PRJ-\d{4,}$/),
  name: z.string(),
  status: projectStatusSchema,
  archived: z.boolean(),
  tags: z.array(tagSchema),
})

const taskHitSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  done: z.boolean(),
  project: z.object({ id: z.uuid(), code: z.string().regex(/^PRJ-\d{4,}$/), name: z.string() }),
})

const ideaHitSchema = z.object({
  id: z.uuid(),
  code: z.string().regex(/^IDE-\d{4,}$/),
  title: z.string(),
  status: ideaStatusSchema,
  archived: z.boolean(),
  tags: z.array(tagSchema),
})

const page = <T extends z.ZodType>(item: T) => z.object({ items: z.array(item), more: z.boolean() })

export const searchResultSchema = z.object({
  projects: page(projectHitSchema),
  tasks: page(taskHitSchema),
  ideas: page(ideaHitSchema),
})

export type SearchResult = z.infer<typeof searchResultSchema>
export type ProjectHit = z.infer<typeof projectHitSchema>
export type TaskHit = z.infer<typeof taskHitSchema>
export type IdeaHit = z.infer<typeof ideaHitSchema>

export interface SearchQuery {
  q: string
  tags?: readonly string[]
  kinds?: readonly SearchKind[]
  archived?: boolean
  limit?: number
}

const answerSchema = z.object({ data: searchResultSchema }).transform((answer) => answer.data)

export function search(query: SearchQuery, client: ApiClient = api, signal?: AbortSignal): Promise<SearchResult> {
  const params = new URLSearchParams()
  // A term that is too short is left out (the API refuses it); with tags the search goes on without it.
  if (codePoints(query.q.trim()) >= minSearchLength) params.set('q', query.q.trim())
  appendTags(params, query.tags)
  for (const kind of query.kinds ?? []) params.append('types[]', kind)
  if (query.archived) params.set('archived', '1')
  if (query.limit !== undefined) params.set('limit', String(query.limit))
  return client.request(`/api/search?${params.toString()}`, { schema: answerSchema, signal })
}


/** Counts code points, like PHP's mb_strlen behind the API's min:2 (an emoji is one, not two UTF-16 units). */
function codePoints(text: string): number {
  return Array.from(text).length
}
/** Whether a query is worth sending: a long enough term or at least one tag. */
export function isSearchable(query: Pick<SearchQuery, 'q' | 'tags'>): boolean {
  return codePoints(query.q.trim()) >= minSearchLength || (query.tags?.length ?? 0) > 0
}
