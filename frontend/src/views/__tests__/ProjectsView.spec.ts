import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { resetTagsForTest } from '@/composables/useTags'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { summary } from '@/api/__tests__/activity-fixture'
import ProjectPanel from '@/components/projects/ProjectPanel.vue'
import { makeProject } from '@/components/projects/__tests__/project-fixture'
import { refreshSession, resetSessionForTests } from '@/session'

import ProjectsView from '../ProjectsView.vue'

const uuid = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/g

/** Every project the routes mention gets an empty task list, unless the test sets one. */
function withEmptyTasks(routes: Routes): Routes {
  const ids = new Set(JSON.stringify(routes).match(uuid) ?? [])
  const tasks: Routes = {}
  for (const id of ids) tasks[`GET /api/projects/${id}/tasks`] = [200, { data: [], sections: [], reports: {} }]
  return { ...tasks, ...routes }
}

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(withEmptyTasks(routes))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/tags', name: 'tags', component: { template: '<p>tags</p>' } },
      {
        path: '/projecten',
        name: 'projects',
        component: ProjectsView,
        children: [
          { path: 'nieuw', name: 'project-new', component: ProjectPanel },
          { path: ':id', name: 'project', component: ProjectPanel, props: true },
          { path: ':id/taken', name: 'project-tasks', component: ProjectPanel, props: true },
        ],
      },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

describe('ProjectsView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetTagsForTest()
    resetSessionForTests()
    document.body.innerHTML = ''
  })

  it('does not show a member the GitHub activity, which is for the owner only', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, role: 'member' }] }))
    const project = makeProject({ name: 'Dashboard', github_repo: 'daniel/dashboard' })
    const { calls, wrapper } = await mountAt(`/projecten/${project.id}`, {
      'GET /api/projects': [200, { data: [project] }],
    })
    expect(wrapper.get('#paneel-titel').text()).toBe(project.code)
    expect(calls).not.toContain(`GET /api/projects/${project.id}/activity`)
    expect(calls).not.toContain('GET /api/projects/activity')
  })

  it('shows the board, and an empty state with a link to create one', async () => {
    const { wrapper } = await mountAt('/projecten', { 'GET /api/projects': [200, { data: [] }] })
    expect(wrapper.text()).toContain('Nog geen projecten.')
    expect(wrapper.findAll('section.column')).toHaveLength(4)
  })

  it('reports a failed load', async () => {
    const { wrapper } = await mountAt('/projecten', { 'GET /api/projects': [500, {}] })
    expect(wrapper.get('[role="alert"]').text()).toContain('Projecten laden mislukt')
  })

  it('opens a project from the board without fetching it again, and focuses the panel', async () => {
    const project = makeProject({ name: 'Thuisnetwerk' })
    const { calls, router, wrapper } = await mountAt('/projecten', { 'GET /api/projects': [200, { data: [project] }] })
    await router.push({ name: 'project', params: { id: project.id } })
    await flushPromises()

    expect(document.activeElement?.id).toBe('paneel-titel')
    expect(wrapper.get('#paneel-titel').text()).toBe(`${project.code} bewerken`)
    expect(wrapper.get('[aria-current="true"]').text()).toContain('Thuisnetwerk')
    // The activity call failed (404 in this table): the board shows without badges.
    expect(calls).toEqual(['GET /api/projects/activity', 'GET /api/projects', 'GET /api/tags'])
  })

  it('shows the GitHub activity on the card', async () => {
    const project = makeProject({ name: 'Dashboard', github_repo: 'daniel/dashboard' })
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [project] }],
      'GET /api/projects/activity': [200, { data: [{ ...summary, project_id: project.id }] }],
    })
    expect(wrapper.get('.project-card').text()).toContain('CI faalt')
    expect(wrapper.get('.project-card').text()).toContain('live v0.3.0 + 4')
  })

  it('fetches a linked project that is not on the board and says when it is archived', async () => {
    const archived = makeProject({ archived_at: '2026-12-06T10:00:00Z' })
    const { wrapper } = await mountAt(`/projecten/${archived.id}`, {
      'GET /api/projects': [200, { data: [] }],
      [`GET /api/projects/${archived.id}`]: [200, { data: archived }],
    })
    expect(wrapper.text()).toContain('Dit project is gearchiveerd.')
    expect(wrapper.findAll('button').some((b) => b.text() === 'Archiveren')).toBe(false)
  })

  it('reports an unknown project', async () => {
    const id = '0193a1c2-7d4e-7f00-8a00-00000000ffff'
    const { wrapper } = await mountAt(`/projecten/${id}`, { 'GET /api/projects': [200, { data: [] }] })
    expect(wrapper.get('aside [role="alert"]').text()).toBe('Niet gevonden.')
  })

  it('opens a created project in the panel', async () => {
    const created = makeProject({ name: 'Nieuw', status: 'planned' })
    const { router, wrapper } = await mountAt('/projecten/nieuw', {
      'GET /api/projects': [200, { data: [] }],
      'POST /api/projects': [201, { data: created }],
    })
    await wrapper.get('#project-name').setValue('Nieuw')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.fullPath).toBe(`/projecten/${created.id}`)
    expect(wrapper.get('section.column').text()).toContain('Nieuw')
  })

  it('archives with undo, and reports a failed archive', async () => {
    const project = makeProject({ name: 'Proxmox' })
    const archived = { ...project, archived_at: '2026-12-06T12:00:00Z' }
    const routes: Routes = {
      'GET /api/projects': [200, { data: [project] }],
      [`POST /api/projects/${project.id}/archive`]: [200, { data: archived }],
      [`DELETE /api/projects/${project.id}/archive`]: [200, { data: project }],
    }
    const { router, wrapper } = await mountAt(`/projecten/${project.id}`, routes)
    await wrapper.findAll('button').find((b) => b.text() === 'Archiveren')?.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('projects')
    expect(wrapper.get('[role="status"]').text()).toContain(`${project.code} is gearchiveerd.`)
    expect(wrapper.text()).not.toContain('Proxmox')

    await wrapper.findAll('button').find((b) => b.text() === 'Ongedaan maken')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Proxmox')
    expect(wrapper.get('[role="status"]').text()).toBe('')
  })

  it('shows an error when archiving fails', async () => {
    const project = makeProject()
    const { wrapper } = await mountAt(`/projecten/${project.id}`, {
      'GET /api/projects': [200, { data: [project] }],
      [`POST /api/projects/${project.id}/archive`]: [500, {}],
    })
    await wrapper.findAll('button').find((b) => b.text() === 'Archiveren')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('aside [role="alert"]').text()).toContain('Archiveren mislukt')
  })

  it('lists archived projects and restores one onto the board', async () => {
    const archived = makeProject({ name: 'Oude NAS', status: 'done', archived_at: '2026-12-06T10:00:00Z' })
    const restored = { ...archived, archived_at: null }
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [] }],
      'GET /api/projects?archived=1': [200, { data: [archived] }],
      [`DELETE /api/projects/${archived.id}/archive`]: [200, { data: restored }],
    })
    await wrapper.findAll('button').find((b) => b.text() === 'Archief tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('.archive').text()).toContain('Oude NAS')

    await wrapper.get(`[aria-label="${archived.code} terugzetten"]`).trigger('click')
    await flushPromises()
    expect(wrapper.get('.archive').text()).toContain('Er zijn geen gearchiveerde projecten.')
    expect(wrapper.findAll('section.column')[3]?.text()).toContain('Oude NAS')
  })

  it('reports a failed restore and a failed archive list', async () => {
    const archived = makeProject({ archived_at: '2026-12-06T10:00:00Z' })
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [] }],
      'GET /api/projects?archived=1': [200, { data: [archived] }],
      [`DELETE /api/projects/${archived.id}/archive`]: [500, {}],
    })
    await wrapper.findAll('button').find((b) => b.text() === 'Archief tonen')?.trigger('click')
    await flushPromises()
    await wrapper.get(`[aria-label="${archived.code} terugzetten"]`).trigger('click')
    await flushPromises()
    expect(wrapper.get('.archive [role="alert"]').text()).toContain('Terugzetten mislukt')

    vi.unstubAllGlobals()
    const second = await mountAt('/projecten', { 'GET /api/projects': [200, { data: [] }], 'GET /api/projects?archived=1': [500, {}] })
    await second.wrapper.findAll('button').find((b) => b.text() === 'Archief tonen')?.trigger('click')
    await flushPromises()
    expect(second.wrapper.get('.archive [role="alert"]').text()).toContain('Er ging iets mis')
  })

  it('drops the card badges when the repository is unlinked', async () => {
    const project = makeProject({ name: 'Dashboard', github_repo: 'daniel/dashboard' })
    const { wrapper } = await mountAt(`/projecten/${project.id}`, {
      'GET /api/projects': [200, { data: [project] }],
      'GET /api/projects/activity': [200, { data: [{ ...summary, project_id: project.id }] }],
      [`GET /api/projects/${project.id}/activity`]: [200, { data: null }],
      [`PATCH /api/projects/${project.id}`]: [200, { data: { ...project, github_repo: null } }],
    })
    expect(wrapper.get('.project-card').text()).toContain('CI faalt')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('.project-card').text()).not.toContain('CI faalt')
  })

  it('keeps an edited archived project off the board', async () => {
    const archived = makeProject({ name: 'Oud', archived_at: '2026-12-06T10:00:00Z' })
    const { wrapper } = await mountAt(`/projecten/${archived.id}`, {
      'GET /api/projects': [200, { data: [] }],
      [`GET /api/projects/${archived.id}`]: [200, { data: archived }],
      [`PATCH /api/projects/${archived.id}`]: [200, { data: { ...archived, name: 'Oud bewerkt' } }],
    })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('.board').text()).not.toContain('Oud')
  })

  it('reloads an open archive after archiving and after undo', async () => {
    const project = makeProject({ name: 'Proxmox' })
    const archived = { ...project, archived_at: '2026-12-06T12:00:00Z' }
    const calls = await mountAt(`/projecten/${project.id}`, {
      'GET /api/projects': [200, { data: [project] }],
      'GET /api/projects?archived=1': [200, { data: [] }],
      [`POST /api/projects/${project.id}/archive`]: [200, { data: archived }],
      [`DELETE /api/projects/${project.id}/archive`]: [200, { data: project }],
    })
    const { wrapper } = calls
    await wrapper.findAll('button').find((b) => b.text() === 'Archief tonen')?.trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find((b) => b.text() === 'Archiveren')?.trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find((b) => b.text() === 'Ongedaan maken')?.trigger('click')
    await flushPromises()
    expect(calls.calls.filter((c) => c === 'GET /api/projects?archived=1')).toHaveLength(3)
  })

  it('ignores a late error of a project the owner already left', async () => {
    const shown = makeProject({ name: 'Zichtbaar' })
    const slowId = '0193a1c2-7d4e-7f00-8a00-00000000eeee'
    let failSlow: () => void = () => undefined
    const calls = stubFetch(withEmptyTasks({ 'GET /api/projects': [200, { data: [shown] }] }))
    const routed = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
      if (url === `/api/projects/${slowId}`) {
        return new Promise<Response>((resolve) => {
          failSlow = () => { resolve(new Response(JSON.stringify({ message: 'x' }), { status: 500 })) }
        })
      }
      return routed(input, init)
    })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/tags', name: 'tags', component: { template: '<p>tags</p>' } },
        { path: '/projecten', name: 'projects', component: ProjectsView, children: [
          { path: 'nieuw', name: 'project-new', component: ProjectPanel },
          { path: ':id', name: 'project', component: ProjectPanel, props: true },
          { path: ':id/taken', name: 'project-tasks', component: ProjectPanel, props: true },
        ] },
      ],
    })
    await router.push(`/projecten/${slowId}`)
    const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    await router.push(`/projecten/${shown.id}`)
    await flushPromises()
    failSlow()
    await flushPromises()

    expect(calls).toContain('GET /api/projects')
    expect(wrapper.get('#paneel-titel').text()).toBe(`${shown.code} bewerken`)
    expect(wrapper.find('aside [role="alert"]').exists()).toBe(false)
  })

  it('shows the new change time after saving an archived project', async () => {
    const archived = makeProject({ archived_at: '2026-12-06T10:00:00Z', updated_at: '2026-12-06T10:00:00Z' })
    const { wrapper } = await mountAt(`/projecten/${archived.id}`, {
      'GET /api/projects': [200, { data: [] }],
      [`GET /api/projects/${archived.id}`]: [200, { data: archived }],
      [`PATCH /api/projects/${archived.id}`]: [200, { data: { ...archived, updated_at: '2026-12-06T11:40:00Z' } }],
    })
    expect(wrapper.get('aside').text()).toContain('11:00')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('aside').text()).toContain('12:40')
  })
  it('opens the task board beside the panel and links back', async () => {
    const project = makeProject({ name: 'Proxmox', tasks_total: 1, tasks_done: 0 })
    const { router, wrapper } = await mountAt(`/projecten/${project.id}`, { 'GET /api/projects': [200, { data: [project] }] })
    expect(wrapper.get('aside').text()).toContain('0/1 afgerond')

    await wrapper.get('aside a.open-tasks').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('project-tasks')
    expect(wrapper.get('#takenbord-titel').text()).toContain('Proxmox')
    expect(wrapper.find('.board').exists()).toBe(false)
    expect(wrapper.get('aside a.open-tasks').text()).toBe('Terug naar het projectbord')
  })

  it('updates the card after a task is ticked off on the task board', async () => {
    const project = makeProject({ name: 'Proxmox' })
    const task = {
      id: '0193a1c2-7d4e-7f00-8a00-000000000901', section_id: null, title: 'Back-up', description: null, status: 'todo', done: false, done_at: null, position: 0,
      github_issue_number: null, report_id: null, created_at: '2026-12-06T10:00:00Z', updated_at: '2026-12-06T10:00:00Z',
    }
    const { router, wrapper } = await mountAt(`/projecten/${project.id}/taken`, {
      'GET /api/projects': [200, { data: [{ ...project, progress_from_tasks: true, tasks_total: 2, tasks_done: 0 }] }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [task], sections: [], reports: {} }],
      [`PATCH /api/projects/${project.id}/tasks/${task.id}`]: [200, { data: { ...task, status: 'done', done: true, done_at: '2026-12-06T11:00:00Z' } }],
      [`GET /api/projects/${project.id}`]: [200, { data: { ...project, progress: 50, progress_from_tasks: true, tasks_total: 2, tasks_done: 1 } }],
    })
    expect(wrapper.get('aside').text()).toContain('0/2 afgerond')

    await wrapper.get('.tasks-board input[type="checkbox"]').trigger('change')
    await flushPromises()
    expect(wrapper.get('aside').text()).toContain('1/2 afgerond')
    await router.push({ name: 'projects' })
    await flushPromises()
    expect(wrapper.get('.project-card').text()).toContain('1/2 taken')
  })

  it('filters the board on tags', async () => {
    const werk = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa', name: 'werk', color: 'blue' as const }
    const { wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [makeProject({ name: 'Met tag', tags: [werk] }), makeProject({ name: 'Zonder tag' })] }],
    })
    expect(wrapper.findAll('.project-card')).toHaveLength(2)

    await wrapper.get('.tag-filter button.chip').trigger('click')
    expect(wrapper.findAll('.project-card')).toHaveLength(1)
    expect(wrapper.get('.project-card').text()).toContain('Met tag')
  })

  it('clears the tag filter when a new project would be hidden by it', async () => {
    const werk = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa', name: 'werk', color: 'blue' as const }
    const created = makeProject({ name: 'Nieuw zonder tag' })
    const { router, wrapper } = await mountAt('/projecten', {
      'GET /api/projects': [200, { data: [makeProject({ name: 'Met tag', tags: [werk] }), makeProject({ name: 'Zonder tag' })] }],
      'POST /api/projects': [201, { data: created }],
    })
    await wrapper.get('.tag-filter button.chip').trigger('click')
    expect(wrapper.findAll('.project-card')).toHaveLength(1)

    await router.push('/projecten/nieuw')
    await flushPromises()
    await wrapper.get('#project-name').setValue('Nieuw zonder tag')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('.project-card')).toHaveLength(3)
  })
})
