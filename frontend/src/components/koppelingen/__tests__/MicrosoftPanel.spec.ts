import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { MicrosoftStatus } from '@/api/microsoft'

import MicrosoftPanel from '../MicrosoftPanel.vue'

const flow = { step: null, user_code: null, verification_uri: null, expires_at: null, error: null, detail: null }
const idle: MicrosoftStatus = { connection: null, flow, inbound: { accepted: 0, ignored: 0 } }
const connection = {
  mailbox: 'dashboard@example.com',
  stage: 'verified' as const,
  error: null,
  error_detail: null,
  secret_expires_at: '2028-12-10T19:00:00Z',
  verified_at: '2026-12-10T19:30:00Z',
  last_polled_at: '2026-12-10T19:40:00Z',
  app_url: 'https://entra.microsoft.com/#view/app/appId/client-1',
}

async function mountPanel(routes: Routes) {
  const calls = stubFetch(routes)
  const empty = { template: '<div />' }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/instellingen/koppelingen', name: 'koppelingen', component: empty }] })
  await router.push('/instellingen/koppelingen')
  const wrapper = mount(MicrosoftPanel, { global: { plugins: [router] } })
  await flushPromises()
  return { calls, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((item) => item.text() === text)

describe('MicrosoftPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('asks for the mailbox and starts the setup', async () => {
    const { calls, wrapper } = await mountPanel({
      'GET /api/microsoft': [200, { data: idle }],
      'POST /api/microsoft/connect': [202, { data: { ...idle, flow: { ...flow, step: 'graph_login' } } }],
    })

    expect(wrapper.text()).toContain('Verbinden met Microsoft')
    await wrapper.get('#microsoft-postvak').setValue('dashboard@example.com')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/microsoft/connect')
    expect(wrapper.text()).toContain('Een code bij Microsoft aanvragen')
    expect(wrapper.emitted('changed')).toHaveLength(2)
  })

  it('shows the code to type on the Microsoft page', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/microsoft': [200, { data: { ...idle, flow: { ...flow, step: 'exchange_login', user_code: 'ABCD-1234', verification_uri: 'https://microsoft.com/devicelogin', expires_at: '2026-12-10T19:20:00Z' } } }],
    })

    expect(wrapper.text()).toContain('Stap 2 van 2')
    expect(wrapper.text()).toContain('ABCD-1234')
    expect(wrapper.get('a[href="https://microsoft.com/devicelogin"]').attributes('rel')).toContain('noopener')
  })

  it('shows an active connection without any secret and removes it after confirming', async () => {
    const { calls, wrapper } = await mountPanel({
      'GET /api/microsoft': [200, { data: { connection, flow, inbound: { accepted: 3, ignored: 1 } } }],
      'DELETE /api/microsoft': [200, { data: idle }],
    })

    expect(wrapper.text()).toContain('dashboard@example.com')
    expect(wrapper.text()).toContain('Actief')
    expect(wrapper.text()).toContain('3 antwoord(en) verwerkt, 1 genegeerd')

    await button(wrapper, 'Koppeling verwijderen')?.trigger('click')
    await button(wrapper, 'Koppeling verwijderen')?.trigger('click')
    await flushPromises()

    expect(calls).toContain('DELETE /api/microsoft')
    expect(wrapper.text()).toContain('Verbinden met Microsoft')
  })

  it('explains why a half made connection is not active and offers to check again', async () => {
    const { calls, wrapper } = await mountPanel({
      'GET /api/microsoft': [200, { data: { connection: { ...connection, stage: 'mailbox', error: 'verify_pending', verified_at: null }, flow, inbound: { accepted: 0, ignored: 0 } } }],
      'POST /api/microsoft/verify': [202, { data: { connection: { ...connection, stage: 'mailbox' }, flow: { ...flow, step: 'verifying' }, inbound: { accepted: 0, ignored: 0 } } }],
    })

    expect(wrapper.text()).toContain('nog niet bereikbaar')
    await button(wrapper, 'Opnieuw controleren')?.trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/microsoft/verify')
    expect(wrapper.text()).toContain('De beperking wordt gecontroleerd')
  })

  it('asks for the password on 423', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/microsoft': [200, { data: idle }],
      'POST /api/microsoft/connect': [423, { message: 'Bevestig je wachtwoord.' }],
    })

    await wrapper.get('#microsoft-postvak').setValue('dashboard@example.com')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('#confirm-password').exists()).toBe(true)
  })

  it('warns when the secret of the app expires soon', async () => {
    const soon = new Date(Date.now() + 10 * 86_400_000).toISOString()
    const { wrapper } = await mountPanel({
      'GET /api/microsoft': [200, { data: { connection: { ...connection, secret_expires_at: soon }, flow, inbound: { accepted: 0, ignored: 0 } } }],
    })

    expect(wrapper.text()).toContain('clientgeheim')
  })
})
