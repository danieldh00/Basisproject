import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'
import { clearLists, stopSync } from '@/pwa/lists/store'
import ListView from '@/pwa/views/ListView.vue'

import ListsView from '../ListsView.vue'

const A = '11111111-1111-4111-8111-111111111111'
const B = '22222222-2222-4222-8222-222222222222'
const list = (id: string, name: string, position: number) => ({ id, name, position, templates_enabled: false, stores_enabled: false, owner_id: A, can_manage: true, shared_with: [], open_count: 0, done_count: 0 })
const snapshot = (first: string, second: string) => ({
  data: { lists: [list(first, first === A ? 'Boodschappen' : 'Klussen', 1), list(second, second === A ? 'Boodschappen' : 'Klussen', 2)], items: { [A]: [], [B]: [] }, stores: {}, templates: {}, history: {}, products: {}, synced_at: '2026-12-22T10:00:00Z' },
})

async function mountLists(path = '/lijstjes') {
  const calls = stubFetch({ 'GET /api/lists/content': [200, snapshot(A, B)], 'PUT /api/lists/order': [200, snapshot(B, A)] })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/lijstjes',
        name: 'lists',
        component: ListsView,
        children: [
          { path: ':id', name: 'list', component: ListView, props: true },
          { path: ':id/instellingen', name: 'list-settings', component: { template: '<div />' } },
        ],
      },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await flushPromises()
  await flushPromises()
  return { wrapper, router, calls }
}

describe('ListsView', () => {
  afterEach(() => {
    stopSync()
    clearLists()
    vi.unstubAllGlobals()
  })

  it('opens the first list on a wide screen, inside the page that already has a main', async () => {
    const { wrapper, router } = await mountLists()
    expect(router.currentRoute.value.params.id).toBe(A)
    expect(wrapper.findAll('.lists .name').map((name) => name.text())).toEqual(['Boodschappen', 'Klussen'])
    expect(wrapper.find('main').exists()).toBe(false)
    expect(wrapper.findAll('h1')).toHaveLength(1)
    expect(wrapper.get('h2').text()).toContain('Boodschappen')
  })

  it('stays on the overview on a phone', async () => {
    vi.stubGlobal('matchMedia', () => ({ matches: true }))
    const { wrapper, router } = await mountLists()
    expect(router.currentRoute.value.name).toBe('lists')
    expect(wrapper.find('.panel-area').exists()).toBe(false)
  })

  it('makes a new list and opens it', async () => {
    const { wrapper, router } = await mountLists()
    await wrapper.get('input[aria-label="Naam van het nieuwe lijstje"]').setValue('Vakantie')
    await wrapper.get('form.new').trigger('submit')
    await flushPromises()
    expect(wrapper.get('h2').text()).toContain('Vakantie')
    expect(router.currentRoute.value.params.id).not.toBe(A)
  })

  it('moves the opened list', async () => {
    const { wrapper, calls } = await mountLists()
    await wrapper.get('button[aria-label="Boodschappen omlaag"]').trigger('click')
    await flushPromises()
    expect(calls).toContain('PUT /api/lists/order')
    expect(wrapper.findAll('.lists .name').map((name) => name.text())).toEqual(['Klussen', 'Boodschappen'])
  })
})
