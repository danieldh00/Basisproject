import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { resetTagsForTest } from '@/composables/useTags'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { summary as activitySummary } from '@/api/__tests__/activity-fixture'
import type { ProjectSummary } from '@/api/projects'
import { lastArchived } from '@/components/projects/archived'
import { makeProject } from '@/components/projects/__tests__/project-fixture'
import { refreshSession, resetSessionForTests } from '@/session'

import { projectRouter } from './project-routes'

/** A summary row for one project; override the figures a test cares about. */
function summaryOf(projectId: string, overrides: Partial<ProjectSummary> = {}): ProjectSummary {
  return { project_id: projectId, todo: 0, doing: 0, waiting: 0, reports_open: 0, waiting_on_you: 0, top_tasks: [], ...overrides }
}

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = projectRouter()
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: Awaited<ReturnType<typeof mountAt>>['wrapper'], text: string) =>
  wrapper.findAll('button').find((b) => b.text().startsWith(text))

describe('ProjectsView (overview)', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetTagsForTest()
    resetSessionForTests()
    lastArchived.value = null
    document.body.innerHTML = ''
  })

  it('shows an empty state with a link to create a project', async () => {
    const { wrapper } = await mountAt('/projecten', { 'GET /api/projects': [200, { data: [] }] })
    expect(wrapper.text()).toContain('Nog geen projecten.')
    expect(wrapper.find('a[href="/projecten/nieuw"]').exists()).toBe(true)
  })

  it('reports a failed load', async () => {
    const { wrapper } = await mountAt('/projecten', { 'GET /api/projects': [500, {}] })
    expect(wrapper.get('[role="alert"]').text()).toContain('Projecten laden mislukt')
  })

  it('shows per project the counts, what waits for you, the top tasks and the live version', async () => {
    const project = makeProject({ name: 'AquaTech', github_repo: 'daniel/aquatech' })
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [project] }],
      'GET /api/projects/activity': [200, { data: [{ ...activitySummary, project_id: project.id }] }],
      'GET /api/projects/summaries': [200, { data: [summaryOf(project.id, {
        todo: 4, doing: 2, waiting: 1, reports_open: 3, waiting_on_you: 1,
        top_tasks: [
          { id: '0193a1c2-7d4e-7f00-8a00-000000000a01', title: 'TAK-0007 · Prijsfactor', status: 'waiting', report: { id: '0193a1c2-7d4e-7f00-8c00-000000000001', code: 'TAK-0007', waiting_on: 'you' } },
          { id: '0193a1c2-7d4e-7f00-8a00-000000000a02', title: 'Orderpick testen', status: 'doing', report: null },
        ],
      })] }],
    })
    const row = wrapper.get('.project-row')
    expect(row.attributes('href')).toBe(`/projecten/${project.id}`)
    const text = row.text()
    for (const part of ['AquaTech', '4 te doen', '2 bezig', '1 wacht', '3 meldingen', '1 wacht op jou', 'live v0.3.0 + 4', 'Orderpick testen']) expect(text).toContain(part)
    expect(row.findAll('[role="listitem"] .tag').map((tag) => tag.text())).toEqual(['Wacht op jou', 'Bezig'])
    expect(row.findAll('[role="listitem"] .title').map((title) => title.text())).toEqual(['TAK-0007 · Prijsfactor', 'Orderpick testen'])
  })

  it('falls back to the open task count when the figures fail to load', async () => {
    const project = makeProject({ tasks_total: 5, tasks_done: 2 })
    const { wrapper } = await mountAt('/projecten', { 'GET /api/projects': [200, { data: [project] }], 'GET /api/projects/summaries': [500, {}] })
    expect(wrapper.get('.project-row').text()).toContain('3 open')
  })

  it('hides done projects until that status is chosen', async () => {
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [makeProject({ name: 'Loopt' }), makeProject({ name: 'Klaar', status: 'done' })] }],
    })
    expect(wrapper.findAll('.project-row').map((row) => row.get('.name').text())).toEqual(['Loopt'])
    const done = button(wrapper, 'Afgerond')
    expect(done?.attributes('aria-pressed')).toBe('false')
    await done?.trigger('click')
    expect(wrapper.findAll('.project-row')).toHaveLength(2)
    await button(wrapper, 'Actief')?.trigger('click')
    expect(wrapper.findAll('.project-row').map((row) => row.get('.name').text())).toEqual(['Klaar'])
  })

  it('filters on tags', async () => {
    const werk = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa', name: 'werk', color: 'blue' as const }
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [makeProject({ name: 'Met tag', tags: [werk] }), makeProject({ name: 'Zonder tag' })] }],
    })
    expect(wrapper.findAll('.project-row')).toHaveLength(2)
    await wrapper.get('.tag-filter button.chip').trigger('click')
    expect(wrapper.findAll('.project-row')).toHaveLength(1)
    expect(wrapper.get('.project-row').text()).toContain('Met tag')
  })

  it('does not show a member the GitHub activity or the owner actions', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, role: 'member' }] }))
    const project = makeProject({ github_repo: 'daniel/dashboard' })
    const { calls, wrapper } = await mountAt('/projecten', { 'GET /api/projects': [200, { data: [project] }] })
    expect(calls).not.toContain('GET /api/projects/activity')
    expect(calls).toContain('GET /api/projects/summaries')
    expect(wrapper.text()).not.toContain('Nieuw project')
  })

  it('creates a project in the panel and opens its page', async () => {
    const created = makeProject({ name: 'Nieuw', status: 'planned' })
    const { router, wrapper } = await mountAt('/projecten/nieuw', {
      'GET /api/projects': [200, { data: [] }],
      'POST /api/projects': [201, { data: created }],
      [`GET /api/projects/${created.id}`]: [200, { data: created }],
      [`GET /api/projects/${created.id}/tasks`]: [200, { data: [], sections: [], reports: {} }],
    })
    await wrapper.get('#project-name').setValue('Nieuw')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe(`/projecten/${created.id}`)
    expect(wrapper.get('h1').text()).toBe('Nieuw')
  })

  it('undoes the last archive and restores from the archive list', async () => {
    const project = makeProject({ name: 'Proxmox' })
    lastArchived.value = { ...project, archived_at: '2026-12-06T12:00:00Z' }
    const oud = makeProject({ name: 'Oude NAS', archived_at: '2026-12-06T10:00:00Z' })
    const { calls, wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [] }],
      'GET /api/projects?archived=1': [200, { data: [oud] }],
      [`DELETE /api/projects/${project.id}/archive`]: [200, { data: project }],
      [`DELETE /api/projects/${oud.id}/archive`]: [200, { data: { ...oud, archived_at: null } }],
    })
    expect(wrapper.get('[role="status"]').text()).toContain(`${project.code} is gearchiveerd.`)
    await button(wrapper, 'Ongedaan maken')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('.rows').text()).toContain('Proxmox')
    expect(wrapper.get('[role="status"]').text()).toBe('')

    await button(wrapper, 'Archief tonen')?.trigger('click')
    await flushPromises()
    await wrapper.get(`[aria-label="${oud.code} terugzetten"]`).trigger('click')
    await flushPromises()
    expect(wrapper.get('.rows').text()).toContain('Oude NAS')
    // The figures are fetched again, so the restored project gets its counts.
    expect(calls.filter((call) => call === 'GET /api/projects/summaries').length).toBeGreaterThanOrEqual(3)
  })

  it('reports a failed undo', async () => {
    const project = makeProject()
    lastArchived.value = { ...project, archived_at: '2026-12-06T12:00:00Z' }
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [] }],
      [`DELETE /api/projects/${project.id}/archive`]: [500, {}],
    })
    await button(wrapper, 'Ongedaan maken')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="status"]').text()).toContain('Terugzetten mislukt')
  })
})
