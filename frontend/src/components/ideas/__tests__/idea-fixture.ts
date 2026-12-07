import type { Idea } from '@/api/ideas'

let counter = 0

/** A valid idea as the API returns it; override what a test cares about. */
export function makeIdea(overrides: Partial<Idea> = {}): Idea {
  counter += 1
  const n = String(counter).padStart(4, '0')
  return {
    id: `0193a1c2-7d4e-7f00-8d00-00000000${n}`,
    code: `IDE-${n}`,
    title: `Idee ${n}`,
    description: null,
    status: 'new',
    project: null,
    tags: [],
    converted_at: null,
    archived_at: null,
    created_at: '2026-12-06T09:00:00Z',
    updated_at: '2026-12-06T11:40:00Z',
    ...overrides,
  }
}
