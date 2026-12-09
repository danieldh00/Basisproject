import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { full as activity } from '@/api/__tests__/activity-fixture'
import { lastArchived } from '@/components/projects/archived'
import { makeProject } from '@/components/projects/__tests__/project-fixture'
import { refreshSession, resetSessionForTests } from '@/session'

import { projectRouter } from './project-routes'

const task = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000901', section_id: null, title: 'Back-up', description: null, status: 'todo', done: false, done_at: null, position: 0,
  github_issue_number: null, report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null, created_at: '2026-12-06T10:00:00Z', updated_at: '2026-12-06T10:00:00Z',
}

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = projectRouter()
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

describe('ProjectView (project page)', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetSessionForTests()
    lastArchived.value = null
    document.body.innerHTML = ''
  })

  it('shows the project with its figures, live version and the task board on the full width', async () => {
    const project = makeProject({ name: 'Hardlooptool', github_repo: 'daniel/hardlopen' })
    const { wrapper } = await mountAt(`/projecten/${project.id}`, {
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
      [`GET /api/projects/${project.id}/activity`]: [200, { data: { ...activity, project_id: project.id } }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [task], sections: [], reports: {} }],
      'GET /api/projects/summaries': [200, { data: [{ project_id: project.id, todo: 1, doing: 0, waiting: 0, reports_open: 1, waiting_on_you: 1, top_tasks: [] }] }],
    })
    expect(wrapper.get('h1').text()).toBe('Hardlooptool')
    const head = wrapper.get('.head').text()
    for (const part of [project.code, 'Actief', 'live v0.3.0 + 4', '1 te doen', '1 melding', '1 wacht op jou']) expect(head).toContain(part)
    expect(wrapper.get('.layout').classes()).not.toContain('with-panel')
    expect(wrapper.get('.tasks-board').text()).toContain('Back-up')
    expect(wrapper.find('aside').exists()).toBe(false)
  })

  it('opens the edit panel beside the board and closes it back to the page', async () => {
    const project = makeProject({ name: 'Proxmox' })
    const { router, wrapper } = await mountAt(`/projecten/${project.id}`, {
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [], sections: [], reports: {} }],
      [`PATCH /api/projects/${project.id}`]: [200, { data: { ...project, name: 'Proxmox VE' } }],
    })
    await wrapper.get('a.edit').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('project-edit')
    expect(wrapper.get('.layout').classes()).toContain('with-panel')
    expect(document.activeElement?.id).toBe('paneel-titel')
    expect(wrapper.get('#paneel-titel').text()).toBe(`${project.code} bewerken`)

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('h1').text()).toBe('Proxmox VE')

    await wrapper.get('a.close').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe(`/projecten/${project.id}`)
  })

  it('archives from the panel and returns to the overview with an undo message', async () => {
    const project = makeProject({ name: 'Proxmox' })
    const archived = { ...project, archived_at: '2026-12-06T12:00:00Z' }
    const { router, wrapper } = await mountAt(`/projecten/${project.id}/bewerken`, {
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [], sections: [], reports: {} }],
      [`POST /api/projects/${project.id}/archive`]: [200, { data: archived }],
      'GET /api/projects': [200, { data: [] }],
    })
    await wrapper.findAll('button').find((b) => b.text() === 'Archiveren')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('projects')
    expect(wrapper.get('[role="status"]').text()).toContain(`${project.code} is gearchiveerd.`)
  })

  it('says when the project is archived', async () => {
    const project = makeProject({ archived_at: '2026-12-06T10:00:00Z' })
    const { wrapper } = await mountAt(`/projecten/${project.id}`, {
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [], sections: [], reports: {} }],
    })
    expect(wrapper.text()).toContain('Dit project is gearchiveerd.')
  })

  it('updates the figures after a task is ticked off', async () => {
    const project = makeProject({ name: 'Proxmox', tasks_total: 2, tasks_done: 0 })
    const { calls, wrapper } = await mountAt(`/projecten/${project.id}`, {
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [task], sections: [], reports: {} }],
      [`PATCH /api/projects/${project.id}/tasks/${task.id}`]: [200, { data: { ...task, status: 'done', done: true, done_at: '2026-12-06T11:00:00Z' } }],
    })
    // Without figures the header shows the open count from the project.
    expect(wrapper.get('.counts').text()).toBe('2 open')
    vi.unstubAllGlobals()
    const after = stubFetch({
      [`GET /api/projects/${project.id}`]: [200, { data: { ...project, tasks_done: 1 } }],
      [`PATCH /api/projects/${project.id}/tasks/${task.id}`]: [200, { data: { ...task, status: 'done', done: true, done_at: '2026-12-06T11:00:00Z' } }],
    })
    await wrapper.get('.tasks-board input[type="checkbox"]').trigger('change')
    await flushPromises()
    expect(calls).toContain('GET /api/projects/summaries')
    expect(after).toContain('GET /api/projects/summaries')
    expect(wrapper.get('.counts').text()).toBe('1 open')
  })

  it('reports an unknown project', async () => {
    const id = '0193a1c2-7d4e-7f00-8a00-00000000ffff'
    const { wrapper } = await mountAt(`/projecten/${id}`, {})
    expect(wrapper.get('[role="alert"]').text()).toContain('Project laden mislukt')
  })

  it('shows a member the details instead of editing, without GitHub activity', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, role: 'member' }] }))
    const project = makeProject({ github_repo: 'daniel/dashboard' })
    const { calls, wrapper } = await mountAt(`/projecten/${project.id}`, {
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
      [`GET /api/projects/${project.id}/tasks`]: [200, { data: [], sections: [], reports: {} }],
    })
    expect(wrapper.get('a.edit').text()).toBe('Details')
    expect(calls).not.toContain(`GET /api/projects/${project.id}/activity`)
  })
})
