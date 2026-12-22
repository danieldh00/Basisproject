import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { HouseLive } from '@/api/house'

import HouseView from '../HouseView.vue'

const value = { name: 'Voorbeeld vermogen', state: '1412.55', unit: 'W', changed_at: '2026-12-22T10:00:00Z', seen_at: '2026-12-22T10:00:01Z' }
const live: HouseLive = { connected: true, live: true, error: null, value }

async function mountView(routes: Routes) {
  const calls = stubFetch(routes)
  const wrapper = mount(HouseView)
  await flushPromises()
  return { calls, wrapper }
}

describe('HouseView', () => {
  let visibility: DocumentVisibilityState = 'visible'
  beforeEach(() => {
    vi.useFakeTimers()
    visibility = 'visible'
    vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visibility)
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    vi.useRealTimers()
  })

  it('shows the value in Dutch notation with its reading time in Amsterdam', async () => {
    const { wrapper } = await mountView({ 'GET /api/house/live': [200, { data: live }] })
    expect(wrapper.get('.value').text().replace(/\s/g, ' ')).toBe('1.412,6 W')
    expect(wrapper.get('.pill').text()).toBe('Live')
    expect(wrapper.text()).toContain('Gelezen om 11:00:01')
    wrapper.unmount()
  })

  it('keeps the last value but not as live when the server is gone, and recovers', async () => {
    const routes: Routes = { 'GET /api/house/live': [200, { data: live }] }
    const { wrapper } = await mountView(routes)
    routes['GET /api/house/live'] = [500, {}]
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.get('.pill').text()).toBe('Niet live')
    expect(wrapper.find('[role=alert]').exists()).toBe(true)

    routes['GET /api/house/live'] = [200, { data: live }]
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.get('.pill').text()).toBe('Live')
    expect(wrapper.find('[role=alert]').exists()).toBe(false)
    wrapper.unmount()
  })

  it('never shows an unavailable sensor as a value', async () => {
    const { wrapper } = await mountView({ 'GET /api/house/live': [200, { data: { ...live, value: { ...value, state: 'unavailable' } } }] })
    expect(wrapper.get('.value').text()).toBe('Niet beschikbaar')
    expect(wrapper.get('.pill').text()).toBe('Niet live')
    wrapper.unmount()
  })

  it('asks nothing while hidden and stops after leaving', async () => {
    const { calls, wrapper } = await mountView({ 'GET /api/house/live': [200, { data: live }] })
    visibility = 'hidden'
    await vi.advanceTimersByTimeAsync(20_000)
    expect(calls).toHaveLength(1)

    visibility = 'visible'
    document.dispatchEvent(new Event('visibilitychange'))
    await flushPromises()
    expect(calls).toHaveLength(2)

    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(20_000)
    expect(calls).toHaveLength(2)
  })
})
