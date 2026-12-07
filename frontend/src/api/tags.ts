import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for tags on projects and ideas (ADR 0024). A tag is made by giving a project or idea a new name
 * (their `tags` field); this client lists, renames, recolours and deletes them.
 */
export const tagColors = ['gray', 'orange', 'blue', 'green', 'purple', 'red'] as const
export type TagColor = (typeof tagColors)[number]

/** Same rule as the backend (TagName): after normalizeTagName(), a letter or digit, then letters, digits, hyphens. */
export const tagNamePattern = /^[\p{L}\p{N}][\p{L}\p{N}-]{0,29}$/u
export const maxTagsPerItem = 10

/** The tag as it appears on a project or idea. */
export const tagSchema = z.object({
  id: z.uuid(),
  // Only the length is checked here: the input rule (tagNamePattern) is for typing, an odd name from the server must not break a whole list.
  name: z.string().min(1).max(30),
  color: z.enum(tagColors),
})

/** The tag in the management list, with how often it is used. */
export const tagUsageSchema = tagSchema.extend({
  project_count: z.number().int().min(0),
  idea_count: z.number().int().min(0),
})

export type Tag = z.infer<typeof tagSchema>
export type TagUsage = z.infer<typeof tagUsageSchema>

export const tagColorLabels: Record<TagColor, string> = {
  gray: 'Grijs',
  orange: 'Oranje',
  blue: 'Blauw',
  green: 'Groen',
  purple: 'Paars',
  red: 'Rood',
}

/** The backend's normalisation: NFC, trim, drop a leading #, lower case, whitespace to one hyphen. */
export function normalizeTagName(input: string): string {
  return input.normalize('NFC').trim().replace(/^#+/, '').trim().replace(/\s+/gu, '-').toLowerCase()
}

const oneSchema = z.object({ data: tagUsageSchema }).transform((answer) => answer.data)
const listSchema = z.object({ data: z.array(tagUsageSchema) }).transform((answer) => answer.data)

export function listTags(client: ApiClient = api): Promise<TagUsage[]> {
  return client.request('/api/tags', { schema: listSchema })
}

export function updateTag(id: string, input: { name?: string; color?: TagColor }, client: ApiClient = api): Promise<TagUsage> {
  return client.request(`/api/tags/${encodeURIComponent(id)}`, { method: 'PATCH', body: input, schema: oneSchema })
}

export function deleteTag(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/tags/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

/** Adds `tags[]=…` for each name, the shape the list and search endpoints expect. */
export function appendTags(query: URLSearchParams, tags: readonly string[] | undefined): void {
  for (const tag of tags ?? []) query.append('tags[]', tag)
}

/** Keeps the items that carry every given tag name; no names keeps everything. */
export function withAllTags<T extends { tags: readonly Tag[] }>(items: readonly T[], names: readonly string[]): T[] {
  if (names.length === 0) return [...items]
  return items.filter((item) => names.every((name) => item.tags.some((tag) => tag.name === name)))
}
