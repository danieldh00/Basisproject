import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ProjectForm from '../ProjectForm.vue'
import { makeProject } from './project-fixture'

describe('ProjectForm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('creates a project with trimmed input and an empty description as null', async () => {
    const created = makeProject({ name: 'Back-up' })
    const bodies: unknown[] = []
    stubFetch({ 'POST /api/projects': [201, { data: created }] })
    const fetcher = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body))
      return fetcher(input, init)
    })
    const wrapper = mount(ProjectForm, { props: { project: null } })

    await wrapper.get('#project-name').setValue('  Back-up  ')
    await wrapper.get('#project-description').setValue('   ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(bodies).toEqual([{ name: 'Back-up', description: null, status_auto: true, priority: 'normal', progress: 0, github_repo: null, tags: [] }])
    expect(wrapper.emitted('saved')).toEqual([[created]])
  })

  it('edits an existing project and shows field errors from the server', async () => {
    const project = makeProject({ name: 'Oud' })
    stubFetch({ [`PATCH /api/projects/${project.id}`]: [422, { message: 'invalid', errors: { name: ['Te lang.'] } }] })
    const wrapper = mount(ProjectForm, { props: { project } })
    expect(wrapper.get('button[type="submit"]').text()).toBe('Opslaan')

    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('#project-name-error').text()).toBe('Te lang.')
    expect(wrapper.get('#project-name').attributes('aria-invalid')).toBe('true')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
  it('sends the chosen status once automatic is switched off', async () => {
    const project = makeProject({ status_auto: true })
    const bodies: Record<string, unknown>[] = []
    stubFetch({ [`PATCH /api/projects/${project.id}`]: [200, { data: project }] })
    const fetcher = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body) as Record<string, unknown>)
      return fetcher(input, init)
    })
    const wrapper = mount(ProjectForm, { props: { project } })

    expect(wrapper.get('#project-status').attributes('disabled')).toBeDefined()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toMatchObject({ status_auto: true })
    expect(bodies[0]).not.toHaveProperty('status')

    await wrapper.get('.auto-status input').setValue(false)
    await wrapper.get('#project-status').setValue('on_hold')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[1]).toMatchObject({ status_auto: false, status: 'on_hold' })
  })

  it('shows progress from tasks instead of the slider, and does not send it', async () => {
    const project = makeProject({ progress: 67, progress_from_tasks: true, tasks_done: 2, tasks_total: 3 })
    const bodies: unknown[] = []
    stubFetch({ [`PATCH /api/projects/${project.id}`]: [200, { data: project }] })
    const fetcher = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body))
      return fetcher(input, init)
    })
    const wrapper = mount(ProjectForm, { props: { project } })

    expect(wrapper.find('#project-progress').exists()).toBe(false)
    expect(wrapper.text()).toContain('Voortgang: 67%')
    expect(wrapper.text()).toContain('2 van 3 taken afgerond')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).not.toHaveProperty('progress')
  })

  it('turns a pasted GitHub URL into owner/name', async () => {
    const project = makeProject()
    const bodies: unknown[] = []
    stubFetch({ [`PATCH /api/projects/${project.id}`]: [200, { data: { ...project, github_repo: 'daniel/dashboard' } }] })
    const fetcher = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body))
      return fetcher(input, init)
    })
    const wrapper = mount(ProjectForm, { props: { project } })

    await wrapper.get('#project-github').setValue(' https://github.com/daniel/dashboard.git ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toMatchObject({ github_repo: 'daniel/dashboard' })
  })

  it('says what happens to the GitHub tasks before the repository is changed', async () => {
    const wrapper = mount(ProjectForm, { props: { project: makeProject({ github_repo: 'daniel/dashboard' }) } })
    const warning = 'verdwijnen de taken uit daniel/dashboard'
    expect(wrapper.text()).not.toContain(warning)

    // The same repository in other capitals is no change for GitHub.
    await wrapper.get('#project-github').setValue('https://github.com/Daniel/Dashboard')
    expect(wrapper.text()).not.toContain(warning)
    await wrapper.get('#project-github').setValue('')
    expect(wrapper.text()).toContain(warning)
  })
})
