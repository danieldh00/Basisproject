import type { Project } from '@/api/projects'

let counter = 0

/** A valid project as the API returns it; override what a test cares about. */
export function makeProject(overrides: Partial<Project> = {}): Project {
  counter += 1
  const n = String(counter).padStart(4, '0')
  return {
    id: `0193a1c2-7d4e-7f00-8a00-00000000${n}`,
    code: `PRJ-${n}`,
    name: `Project ${n}`,
    description: null,
    status: 'active',
    status_auto: false,
    claude_may_approve: false,
    priority: 'normal',
    progress: 0,
    manual_progress: 0,
    progress_from_tasks: false,
    tasks_done: 0,
    tasks_doing: 0,
    tasks_total: 0,
    github_repo: null,
    github_synced_at: null,
    github_sync_attempted_at: null,
    github_sync_error: null,
    tags: [],
    archived_at: null,
    created_at: '2026-12-06T09:00:00Z',
    updated_at: '2026-12-06T11:40:00Z',
    ...overrides,
  }
}
