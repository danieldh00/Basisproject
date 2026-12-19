import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { pollSettings } from '@/api/shoppingList'

import ShoppingListPanel from '../ShoppingListPanel.vue'

const token = '0193a1c2-7d4e-7f00-8a00-0000000000aa'
const none = { data: { configured: false, url: null, token_hint: null } }
const linked = { data: { configured: true, url: 'http://192.168.1.10:3100', token_hint: '6789' } }

async function mountPanel(routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/koppelingen', name: 'koppelingen', component: { template: '<div />' } }] })
  await router.push('/koppelingen')
  const wrapper = mount(ShoppingListPanel, { global: { plugins: [router] } })
  await flushPromises()
  return { calls, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((item) => item.text() === text)

describe('ShoppingListPanel', () => {
  beforeEach(() => {
    pollSettings.everyMs = 0
  })
  afterEach(() => {
    pollSettings.everyMs = 1000
    vi.unstubAllGlobals()
  })

  it('needs an address and a token before it can save, and warns about the tunnel', async () => {
    const { wrapper } = await mountPanel({ 'GET /api/shopping-list': [200, none] })

    expect(wrapper.text()).toContain('/api/integration/')
    expect(button(wrapper, 'Opslaan')?.attributes('disabled')).toBeDefined()
    await wrapper.get('#lijst-adres').setValue('http://192.168.1.10:3100')
    await wrapper.get('#lijst-token').setValue('abcdefghijklmnop')
    expect(button(wrapper, 'Opslaan')?.attributes('disabled')).toBeUndefined()
    expect(button(wrapper, 'Verbinding testen')).toBeUndefined()
  })

  it('saves and tells the screen that the list app is linked', async () => {
    const { calls, wrapper } = await mountPanel({ 'GET /api/shopping-list': [200, none], 'PUT /api/shopping-list': [200, linked] })

    await wrapper.get('#lijst-adres').setValue('http://192.168.1.10:3100')
    await wrapper.get('#lijst-token').setValue('abcdefghijklmnop')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('PUT /api/shopping-list')
    expect(wrapper.emitted('changed')?.slice(-1)[0]).toEqual([true])
    expect(button(wrapper, 'Verbinding testen')).toBeDefined()
  })

  it('tests the connection through the queue and shows the list names', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/shopping-list': [200, linked],
      'POST /api/shopping-list/lists': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'done', data: [{ entity_id: 'todo.a', name: 'Boodschappen', open_count: 2 }] } }],
    })

    await button(wrapper, 'Verbinding testen')?.trigger('click')
    await flushPromises()
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Verbinding werkt: Boodschappen.')
    })
  })

  it('shows the reason when the connection test fails', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/shopping-list': [200, linked],
      'POST /api/shopping-list/lists': [502, { message: 'De boodschappenlijst is niet bereikbaar.', code: 'shopping_list_unavailable' }],
    })

    await button(wrapper, 'Verbinding testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('removes the link only after a second tap', async () => {
    const { calls, wrapper } = await mountPanel({ 'GET /api/shopping-list': [200, linked], 'DELETE /api/shopping-list': [200, none] })

    await button(wrapper, 'Koppeling verwijderen')?.trigger('click')
    expect(calls).not.toContain('DELETE /api/shopping-list')
    await button(wrapper, 'Ja, verwijderen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('DELETE /api/shopping-list')
    expect(wrapper.emitted('changed')?.slice(-1)[0]).toEqual([false])
  })

  it('shows a load error', async () => {
    const { wrapper } = await mountPanel({})
    expect(wrapper.text()).toContain('Instellingen laden mislukt')
  })
})
