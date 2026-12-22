import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { HouseConnection } from '@/api/house'

import HomeAssistantPanel from '../HomeAssistantPanel.vue'

const saved: HouseConnection = { base_url: 'https://home.example.com', entity_id: 'sensor.voorbeeld', token_hint: 'Ab12', error: null, checked_at: '2026-12-22T10:00:00Z' }

async function mountPanel(routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/instellingen/koppelingen', name: 'koppelingen', component: { template: '<div />' } }] })
  await router.push('/instellingen/koppelingen')
  const wrapper = mount(HomeAssistantPanel, { global: { plugins: [router] } })
  await flushPromises()
  return { calls, wrapper }
}

describe('HomeAssistantPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('saves, clears the token field and follows the first read', async () => {
    vi.useFakeTimers()
    const routes: Routes = {
      'GET /api/house/connection': [200, { data: null }],
      'PUT /api/house/connection': [200, { data: { ...saved, checked_at: null } }],
    }
    const { calls, wrapper } = await mountPanel(routes)
    await wrapper.get('#ha-adres').setValue('https://home.example.com')
    await wrapper.get('#ha-token').setValue('t'.repeat(40))
    await wrapper.get('#ha-sensor').setValue('sensor.voorbeeld')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('PUT /api/house/connection')
    expect(wrapper.get<HTMLInputElement>('#ha-token').element.value).toBe('')
    expect(wrapper.text()).toContain('Verbinding wordt getest')

    routes['GET /api/house/connection'] = [200, { data: saved }]
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.text()).toContain('Verbinding werkt')
    wrapper.unmount()
  })

  it('tells what is wrong and never shows more than the end of the token', async () => {
    const { wrapper } = await mountPanel({ 'GET /api/house/connection': [200, { data: { ...saved, error: 'unauthorized' } }] })
    expect(wrapper.get('[role=alert]').text()).toContain('weigert het token')
    expect(wrapper.text()).toContain('eindigt op Ab12')
  })

  it('asks for the password when the confirmation expired', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/house/connection': [200, { data: saved }],
      'PUT /api/house/connection': [423, { message: 'Password confirmation required.' }],
    })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.findAll('input[type=password]')).toHaveLength(1)
    expect(wrapper.find('#ha-token').exists()).toBe(false)
  })
})
