import type { Idea, IdeaStatus } from '@/api/ideas'

/** Status filter on the ideas list; `all` shows everything that is not archived. */
export type IdeaFilter = IdeaStatus | 'all'

export function filterIdeas(ideas: readonly Idea[], filter: IdeaFilter): Idea[] {
  return filter === 'all' ? [...ideas] : ideas.filter((idea) => idea.status === filter)
}

/** A changed idea keeps its place; a new one goes on top (the list is newest first). */
export function upsertIdea(ideas: readonly Idea[], idea: Idea): Idea[] {
  return ideas.some((i) => i.id === idea.id) ? ideas.map((i) => (i.id === idea.id ? idea : i)) : [idea, ...ideas]
}

export function removeIdea(ideas: readonly Idea[], id: string): Idea[] {
  return ideas.filter((i) => i.id !== id)
}
