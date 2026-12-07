import type { SearchResult } from '@/api/search'

export const projectId = '0193a1c2-7d4e-7f00-8a00-000000000001'
export const ideaId = '0193a1c2-7d4e-7f00-8d00-000000000001'

/** One hit per kind, the project tagged "hobby". */
export function makeResult(overrides: Partial<SearchResult> = {}): SearchResult {
  return {
    projects: {
      items: [{ id: projectId, code: 'PRJ-0003', name: 'Looptracker', status: 'active', archived: false, tags: [{ id: '0193a1c2-7d4e-7f00-8e00-000000000001', name: 'hobby', color: 'green' }] }],
      more: false,
    },
    tasks: {
      items: [{ id: '0193a1c2-7d4e-7f00-8b00-000000000001', title: 'Looproute exporteren', done: true, project: { id: projectId, code: 'PRJ-0003', name: 'Looptracker' } }],
      more: false,
    },
    ideas: { items: [{ id: ideaId, code: 'IDE-0007', title: 'Loopschema delen', status: 'new', archived: true, tags: [] }], more: true },
    ...overrides,
  }
}
