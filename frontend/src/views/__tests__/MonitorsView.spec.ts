import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

vi.mock('@/session', async () => {
  const { ref: makeRef } = await import('vue')
  return { isMember: makeRef(false), session: { user: null } }
})

import { isMember } from '@/session'

import MonitorsView from '../MonitorsView.vue'

const member = isMember as unknown as Ref<boolean>

const base = {
  kind: 'http',
  project: { id: '22222222-2222-4222-8222-222222222222', label: 'PRJ-0001 Shop' },
  state_since: null,
  last_checked_at: '2026-12-21T05:15:00Z',
  last_ok_at: null,
  last_error: null,
  last_latency_ms: 80,
  app_version: null,
  uptime_24h: 100,
  uptime_7d: 99.5,
  muted_until: null,
  ssl_expires_at: null,
}
const up = { ...base, id: '11111111-1111-4111-8111-111111111111', name: 'Webshop', state: 'up' }
const down = { ...base, id: '33333333-3333-4333-8333-333333333333', name: 'Api', state: 'down', last_error: 'timeout', uptime_24h: 50, uptime_7d: null }

async function mountView() {
  const Stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/status', name: 'monitors', component: MonitorsView, children: [{ path: 'nieuw', name: 'monitor-new', component: Stub }, { path: ':monitorId', name: 'monitor', component: Stub }] },
    ],
  })
  await router.push('/status')
  await router.isReady()
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('MonitorsView', () => {
  beforeEach(() => {
    member.value = false
  })
  afterEach(() => vi.unstubAllGlobals())

  it('shows every monitor with its state, the worst one in the summary and an add button for the owner', async () => {
    stubFetch({ 'GET /api/monitors': [200, { data: [up, down] }] })
    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Webshop')
    expect(wrapper.text()).toContain('Api')
    expect(wrapper.text()).toContain('1 van 2 niet bereikbaar')
    expect(wrapper.text()).toContain('De applicatie antwoordde niet binnen 10 seconden.')
    expect(wrapper.text()).toContain('99,5%')
    expect(wrapper.text()).toContain('PRJ-0001 Shop')
    expect(wrapper.text()).toContain('Nieuwe monitor')
    expect(wrapper.findAll('a.settings').map((link) => link.attributes('aria-label'))).toEqual(['Webshop instellen', 'Api instellen'])
  })

  it('is read-only for a member', async () => {
    member.value = true
    stubFetch({ 'GET /api/monitors': [200, { data: [up] }] })
    const wrapper = await mountView()

    expect(wrapper.text()).toContain('Webshop')
    expect(wrapper.text()).not.toContain('Nieuwe monitor')
    expect(wrapper.text()).not.toContain('Instellen')
  })

  it('explains an empty list per role', async () => {
    stubFetch({ 'GET /api/monitors': [200, { data: [] }] })
    expect((await mountView()).text()).toContain('Nog geen monitors')
    member.value = true
    expect((await mountView()).text()).toContain('geen applicaties gekoppeld')
  })

  it('shows a load error', async () => {
    stubFetch({ 'GET /api/monitors': [500, { message: 'kapot' }] })
    expect((await mountView()).text()).toContain('Status laden mislukt')
  })
})
