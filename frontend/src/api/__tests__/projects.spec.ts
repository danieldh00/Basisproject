import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { archiveProject, createProject, fetchProject, listProjects, normalizeGithubRepo, restoreProject, showsProgress, startGithubSync, updateProject, type Project } from '../projects'

const project: Project = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000010',
  code: 'PRJ-0001',
  name: 'Dashboard bouwen',
  description: null,
  status: 'active',
  status_auto: false,
  claude_may_approve: false,
  priority: 'high',
  progress: 40,
  manual_progress: 40,
  progress_from_tasks: false,
  tasks_done: 0,
  tasks_doing: 0,
  tasks_total: 0,
  github_repo: null,
  github_synced_at: null,
  github_sync_attempted_at: null,
  github_sync_error: null,
  tags: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000a1', name: 'werk', color: 'blue' }],
  archived_at: null,
  created_at: '2026-12-06T10:00:00Z',
  updated_at: '2026-12-06T11:00:00Z',
}
const id = project.id

describe('projects api', () => {
  it('lists projects with optional status and archive filters', async () => {
    const client = fakeApi({
      'GET /api/projects': [200, { data: [project] }],
      'GET /api/projects?status=active&archived=1': [200, { data: [] }],
    })
    await expect(listProjects({}, client)).resolves.toEqual([project])
    await expect(listProjects({ status: 'active', archived: true }, client)).resolves.toEqual([])
  })

  it('reads, creates, updates, archives and restores one project', async () => {
    const archived = { ...project, archived_at: '2026-12-06T12:00:00Z' }
    const client = fakeApi({
      [`GET /api/projects/${id}`]: [200, { data: project }],
      'POST /api/projects': [201, { data: project }],
      [`PATCH /api/projects/${id}`]: [200, { data: { ...project, progress: 80 } }],
      [`POST /api/projects/${id}/archive`]: [200, { data: archived }],
      [`DELETE /api/projects/${id}/archive`]: [200, { data: project }],
    })
    await expect(fetchProject(id, client)).resolves.toEqual(project)
    await expect(createProject({ name: 'Dashboard bouwen' }, client)).resolves.toEqual(project)
    await expect(updateProject(id, { progress: 80 }, client)).resolves.toMatchObject({ progress: 80 })
    await expect(archiveProject(id, client)).resolves.toEqual(archived)
    await expect(restoreProject(id, client)).resolves.toEqual(project)
  })

  it.each([
    ['an unknown status', { status: 'busy' }],
    ['progress above 100', { progress: 101 }],
    ['a malformed code', { code: 'P-1' }],
    ['a non-UTC timestamp', { created_at: '2026-12-06 10:00' }],
    ['a missing field', { priority: undefined }],
  ])('rejects an answer with %s', async (_label, change) => {
    const client = fakeApi({ [`GET /api/projects/${id}`]: [200, { data: { ...project, ...change } }] })
    await expect(fetchProject(id, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('starts a GitHub sync', async () => {
    const linked = { ...project, github_repo: 'daniel/dashboard' }
    const client = fakeApi({ [`POST /api/projects/${id}/github-sync`]: [202, { data: linked }] })
    await expect(startGithubSync(id, client)).resolves.toEqual(linked)
  })

  it.each([
    ['daniel/dashboard', 'daniel/dashboard'],
    ['  https://github.com/daniel/dashboard  ', 'daniel/dashboard'],
    ['https://www.github.com/daniel/dashboard.git', 'daniel/dashboard'],
    ['github.com/x/y/', 'github.com/x/y'],
    ['   ', null],
  ])('normalizes the repository %j', (input, expected) => {
    expect(normalizeGithubRepo(input)).toBe(expected)
  })
})

describe('showsProgress', () => {
  it('hides the percentage of an active project with tasks, shows it elsewhere', () => {
    expect(showsProgress({ status: 'active', tasks_total: 261 })).toBe(false)
    expect(showsProgress({ status: 'active', tasks_total: 0 })).toBe(true)
    expect(showsProgress({ status: 'planned', tasks_total: 5 })).toBe(true)
    expect(showsProgress({ status: 'done', tasks_total: 5 })).toBe(true)
  })
})
