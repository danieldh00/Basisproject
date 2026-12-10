import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import NotificationSettings from '../NotificationSettings.vue'

describe('NotificationSettings', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the current switch and saves a change', async () => {
    const calls = stubFetch({
      'GET /api/account/notifications': [200, { data: { notify_questions: true, reply_by_mail: false } }],
      'PUT /api/account/notifications': [200, { data: { notify_questions: false, reply_by_mail: false } }],
    })
    const wrapper = mount(NotificationSettings)
    await flushPromises()
    const box = wrapper.get('input[type=checkbox]')
    expect((box.element as HTMLInputElement).checked).toBe(true)
    await box.setValue(false)
    await flushPromises()
    expect(calls).toContain('PUT /api/account/notifications')
    expect((box.element as HTMLInputElement).checked).toBe(false)
  })

  it('tells where you can answer, depending on the Microsoft 365 koppeling', async () => {
    stubFetch({ 'GET /api/account/notifications': [200, { data: { notify_questions: true, reply_by_mail: false } }] })
    const without = mount(NotificationSettings)
    await flushPromises()
    expect(without.text()).toContain('Antwoorden kan alleen in het dashboard.')

    stubFetch({ 'GET /api/account/notifications': [200, { data: { notify_questions: true, reply_by_mail: true } }] })
    const withMail = mount(NotificationSettings)
    await flushPromises()
    expect(withMail.text()).toContain('of op de mail zelf')
    expect(withMail.text()).not.toContain('alleen in het dashboard')
  })
})
