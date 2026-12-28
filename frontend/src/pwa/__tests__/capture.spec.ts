import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { makeProject } from '@/components/projects/__tests__/project-fixture'

import CaptureView from '../views/CaptureView.vue'

const task = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000901', section_id: null, title: 'Lamp', description: null, status: 'todo', done: false, done_at: null, position: 0,
  github_issue_number: null, report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null, created_at: '2026-12-06T10:00:00Z', updated_at: '2026-12-06T10:00:00Z',
}

async function mountTask(projects: ReturnType<typeof makeProject>[]) {
  const calls = stubFetch({
    'GET /api/projects?status=active': [200, { data: projects }],
    ...Object.fromEntries(projects.map((project) => [`POST /api/projects/${project.id}/tasks`, [201, { data: task }] as [number, unknown]])),
  })
  const wrapper = mount(CaptureView)
  await flushPromises()
  await wrapper.findAll('button').find((button) => button.text() === 'Taak')?.trigger('click')
  await wrapper.get('#title').setValue('Lamp')
  return { calls, wrapper }
}

describe('Vastleggen (B-036)', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('saves a task only on a chosen project and names it', async () => {
    const first = makeProject({ name: 'Eerste' })
    const second = makeProject({ name: 'Tweede' })
    const { calls, wrapper } = await mountTask([first, second])
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
    await wrapper.get('form').trigger('submit')
    expect(calls.some((call) => call.startsWith('POST'))).toBe(false)

    await wrapper.get('#project').setValue(second.id)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`POST /api/projects/${second.id}/tasks`)
    expect(wrapper.get('[role="status"]').text()).toBe('Taak toegevoegd aan Tweede.')
  })

  it('chooses the only project by itself', async () => {
    const only = makeProject({ name: 'Enige' })
    const { wrapper } = await mountTask([only])
    expect((wrapper.get('#project').element as HTMLSelectElement).value).toBe(only.id)
  })
})
