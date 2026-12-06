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
      bodies.push(typeof init?.body === 'string' ? JSON.parse(init.body) : init?.body)
      return fetcher(input, init)
    })
    const wrapper = mount(ProjectForm, { props: { project: null } })

    await wrapper.get('#project-name').setValue('  Back-up  ')
    await wrapper.get('#project-description').setValue('   ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(bodies).toEqual([{ name: 'Back-up', description: null, status: 'planned', priority: 'normal', progress: 0 }])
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
})
