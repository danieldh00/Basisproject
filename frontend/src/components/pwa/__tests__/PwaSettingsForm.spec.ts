import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PwaSettingsForm from '../PwaSettingsForm.vue'

const part = (roles: string[], enabled = true) => ({ enabled, roles })
const settings = {
  enabled: true,
  parts: { start: part(['owner', 'member']), projects: part(['owner', 'member']), reports: part(['owner', 'member']), capture: part(['owner']), recipes: part(['owner']), lists: part(['owner', 'member']), push: part(['owner', 'member']) },
}

describe('PwaSettingsForm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows every part and saves a changed role link', async () => {
    const calls = stubFetch({
      'GET /api/pwa/settings': [200, { data: settings }],
      'PUT /api/pwa/settings': [200, { data: settings }],
    })
    const wrapper = mount(PwaSettingsForm)
    await flushPromises()

    expect(wrapper.findAll('section.card')).toHaveLength(8)
    // Reports: take the member role away.
    const reports = wrapper.get('[aria-labelledby="pwa-reports"]')
    await reports.findAll('fieldset input')[1]?.setValue(false)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('PUT /api/pwa/settings')
    expect(wrapper.text()).toContain('Opgeslagen')
  })

  it('asks for the password on 423', async () => {
    stubFetch({
      'GET /api/pwa/settings': [200, { data: settings }],
      'PUT /api/pwa/settings': [423, { message: 'Bevestig je wachtwoord.' }],
    })
    const wrapper = mount(PwaSettingsForm)
    await flushPromises()

    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('#confirm-password').exists()).toBe(true)
  })

  it('switches the whole module off', async () => {
    const calls = stubFetch({
      'GET /api/pwa/settings': [200, { data: settings }],
      'PUT /api/pwa/settings': [200, { data: { ...settings, enabled: false } }],
    })
    const wrapper = mount(PwaSettingsForm)
    await flushPromises()

    wrapper.get('#pwa-module').element.closest('section')?.querySelector('input')?.click()
    await flushPromises()
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('PUT /api/pwa/settings')
  })
})
