import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import AccessCheck from '../AccessCheck.vue'

const on = { configured: true, enabled: true, through_access: true, updated_at: null }

describe('AccessCheck', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('switches the check off and shows the new state', async () => {
    const calls = stubFetch({
      'GET /api/access': [200, { data: on }],
      'PUT /api/access': [200, { data: { ...on, enabled: false, updated_at: '2026-12-07T20:00:00Z' } }],
    })
    const wrapper = mount(AccessCheck)
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(calls).toContain('PUT /api/access')
    expect(wrapper.text()).toContain('Uit: alleen de eigen inlog')
  })

  it('asks for the password on 423', async () => {
    stubFetch({
      'GET /api/access': [200, { data: on }],
      'PUT /api/access': [423, { message: 'Bevestig je wachtwoord.' }],
    })
    const wrapper = mount(AccessCheck)
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.find('#confirm-password').exists()).toBe(true)
  })

  it('cannot switch on again without coming through Access', async () => {
    stubFetch({ 'GET /api/access': [200, { data: { ...on, enabled: false, through_access: false } }] })
    const wrapper = mount(AccessCheck)
    await flushPromises()

    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
  })
})
