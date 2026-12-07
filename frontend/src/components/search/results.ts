import type { RouteLocationRaw } from 'vue-router'

import type { SearchKind, SearchResult } from '@/api/search'
import type { Tag } from '@/api/tags'

/** One search hit as the result lists show it: what to show and where it leads. */
export interface Hit {
  key: string
  kind: SearchKind
  code: string
  label: string
  /** Second line: the project of a task, "gearchiveerd", or nothing. */
  meta: string | null
  done: boolean
  tags: readonly Tag[]
  to: RouteLocationRaw
}

export interface HitGroup {
  kind: SearchKind
  title: string
  hits: Hit[]
  more: boolean
}

export const kindTitles: Record<SearchKind, string> = { projects: 'Projecten', tasks: 'Taken', ideas: 'Ideeën' }

/** Turns the API answer into groups in a fixed order, leaving out empty kinds. */
export function toGroups(result: SearchResult): HitGroup[] {
  const groups: HitGroup[] = [
    {
      kind: 'projects',
      title: kindTitles.projects,
      more: result.projects.more,
      hits: result.projects.items.map((project) => ({
        key: `projects:${project.id}`,
        kind: 'projects',
        code: project.code,
        label: project.name,
        meta: project.archived ? 'Gearchiveerd' : null,
        done: false,
        tags: project.tags,
        to: { name: 'project', params: { id: project.id } },
      })),
    },
    {
      kind: 'tasks',
      title: kindTitles.tasks,
      more: result.tasks.more,
      hits: result.tasks.items.map((task) => ({
        key: `tasks:${task.id}`,
        kind: 'tasks',
        code: task.project.code,
        label: task.title,
        meta: task.project.name,
        done: task.done,
        tags: [],
        to: { name: 'project', params: { id: task.project.id } },
      })),
    },
    {
      kind: 'ideas',
      title: kindTitles.ideas,
      more: result.ideas.more,
      hits: result.ideas.items.map((idea) => ({
        key: `ideas:${idea.id}`,
        kind: 'ideas',
        code: idea.code,
        label: idea.title,
        meta: idea.archived ? 'Gearchiveerd' : null,
        done: false,
        tags: idea.tags,
        to: { name: 'idea', params: { id: idea.id } },
      })),
    },
  ]
  return groups.filter((group) => group.hits.length > 0)
}

/** Splits a text around the (case-insensitive) occurrences of a term, for highlighting. */
export function splitOnTerm(text: string, term: string): { text: string; match: boolean }[] {
  const needle = term.trim().toLocaleLowerCase('nl')
  if (needle === '') return [{ text, match: false }]
  const haystack = text.toLocaleLowerCase('nl')
  // Lower-casing can change the length (such as 'İ'); then the indexes no longer fit the text.
  if (haystack.length !== text.length) return [{ text, match: false }]
  const parts: { text: string; match: boolean }[] = []
  let from = 0
  for (let at = haystack.indexOf(needle); at !== -1; at = haystack.indexOf(needle, from)) {
    if (at > from) parts.push({ text: text.slice(from, at), match: false })
    parts.push({ text: text.slice(at, at + needle.length), match: true })
    from = at + needle.length
  }
  if (from < text.length) parts.push({ text: text.slice(from), match: false })
  return parts
}
