import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ClaudeApproval from '../ClaudeApproval.vue'
import { makeProject } from './project-fixture'

describe('ClaudeApproval', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('switches it on and passes the saved project on', async () => {
    const project = makeProject()
    const saved = { ...project, claude_may_approve: true }
    const calls = stubFetch({ [`PUT /api/projects/${project.id}/claude-approval`]: [200, { data: saved }] })
    const wrapper = mount(ClaudeApproval, { props: { project } })

    await wrapper.get('input[type="checkbox"]').setValue(true)
    await flushPromises()

    expect(calls).toContain(`PUT /api/projects/${project.id}/claude-approval`)
    expect(wrapper.emitted('saved')).toEqual([[saved]])
  })

  it('asks for the password first and stays off until then', async () => {
    const project = makeProject()
    stubFetch({ [`PUT /api/projects/${project.id}/claude-approval`]: [423, { message: 'Password confirmation required.' }] })
    const wrapper = mount(ClaudeApproval, { props: { project } })

    await wrapper.get('input[type="checkbox"]').setValue(true)
    await flushPromises()

    expect(wrapper.find('#confirm-password').exists()).toBe(true)
    expect(wrapper.get<HTMLInputElement>('input[type="checkbox"]').element.checked).toBe(false)
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
})
