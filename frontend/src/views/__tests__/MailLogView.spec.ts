import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import MailLogView from '../MailLogView.vue'

const sent = {
  id: '11111111-1111-4111-8111-111111111111',
  status: 'sent',
  recipients: 'melder@example.test',
  subject: 'Dashboard: vraag over TAK-0007',
  error: null,
  created_at: '2026-12-12T08:00:00+00:00',
  report: { id: '22222222-2222-4222-8222-222222222222', code: 'TAK-0007', project_id: '33333333-3333-4333-8333-333333333333' },
}
const failed = { ...sent, id: '44444444-4444-4444-8444-444444444444', status: 'failed', error: 'HTTP 403 (ErrorAccessDenied)', report: null }

describe('MailLogView', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('lists sent and failed mails with the error and a link to the report', async () => {
    stubFetch({ 'GET /api/mail-log': [200, { data: [sent, failed] }] })
    const wrapper = mount(MailLogView, { global: { stubs: { RouterLink: { props: ['to'], template: '<a><slot /></a>' } } } })
    await flushPromises()

    expect(wrapper.text()).toContain('Verstuurd')
    expect(wrapper.text()).toContain('Mislukt')
    expect(wrapper.text()).toContain('melder@example.test')
    expect(wrapper.text()).toContain('HTTP 403 (ErrorAccessDenied)')
    expect(wrapper.text()).toContain('TAK-0007')
  })

  it('says so when there are no mails', async () => {
    stubFetch({ 'GET /api/mail-log': [200, { data: [] }] })
    const wrapper = mount(MailLogView)
    await flushPromises()
    expect(wrapper.text()).toContain('Nog geen mails')
  })
})
