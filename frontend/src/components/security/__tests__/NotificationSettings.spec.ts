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
      'GET /api/account/notifications': [200, { data: { notify_questions: true } }],
      'PUT /api/account/notifications': [200, { data: { notify_questions: false } }],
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
})
