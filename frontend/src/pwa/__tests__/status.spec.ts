import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

vi.mock('../state', () => ({ offline: { value: false }, hasPart: () => true }))

import StatusView from '../views/StatusView.vue'

const monitor = (over: Record<string, unknown>) => ({
  id: '11111111-1111-4111-8111-111111111111',
  name: 'Webshop',
  kind: 'http',
  project: { id: '22222222-2222-4222-8222-222222222222', label: 'PRJ-0001 Shop' },
  state: 'up',
  state_since: null,
  last_checked_at: '2026-12-21T05:15:00Z',
  last_ok_at: null,
  last_error: null,
  last_latency_ms: null,
  app_version: '2.0.1',
  uptime_24h: 100,
  uptime_7d: 99.9,
  muted_until: null,
  ssl_expires_at: null,
  ...over,
})

describe('PWA Status', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('lists the applications of the user with state, uptime and version', async () => {
    stubFetch({ 'GET /api/monitors': [200, { data: [monitor({}), monitor({ id: '33333333-3333-4333-8333-333333333333', name: 'Api', state: 'down', last_error: 'unreachable', uptime_24h: 60 })] }] })
    const wrapper = mount(StatusView)
    await flushPromises()

    expect(wrapper.text()).toContain('Webshop')
    expect(wrapper.text()).toContain('Api')
    expect(wrapper.text()).toContain('1 van 2 niet bereikbaar')
    expect(wrapper.text()).toContain('Niet bereikbaar')
    expect(wrapper.text()).toContain('De applicatie antwoordde niet.')
    expect(wrapper.text()).toContain('versie 2.0.1')
    expect(wrapper.text()).toContain('PRJ-0001 Shop')
  })

  it('says so when no application is linked to the projects of the user', async () => {
    stubFetch({ 'GET /api/monitors': [200, { data: [] }] })
    const wrapper = mount(StatusView)
    await flushPromises()
    expect(wrapper.text()).toContain('geen applicaties gekoppeld')
  })
})
