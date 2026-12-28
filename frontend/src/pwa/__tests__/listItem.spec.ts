import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { ListSnapshot } from '@/api/lists'

import { adopt, clearLists, view } from '../lists/store'
import ListItemView from '../views/ListItemView.vue'

const L = '11111111-1111-4111-8111-111111111111'
const I = '22222222-2222-4222-8222-222222222222'
const snapshot = (note: string, due: string | null): ListSnapshot => ({
  lists: [{ id: L, name: 'Boodschappen', position: 1, templates_enabled: false, stores_enabled: false, owner_id: L, can_manage: true, shared_with: [], open_count: 1, done_count: 0 }],
  items: { [L]: [{ id: I, name: 'Melk', note, store: null, status: 'open', position: 1000, due_date: due, completed_at: null, version: 1 }] },
  stores: {}, templates: {}, history: {}, products: {}, synced_at: '2026-12-21T10:00:00Z',
})

describe('one item of a list', () => {
  afterEach(() => {
    clearLists()
  })

  it('sends only the touched field, so the change of someone else stays (B-153)', async () => {
    adopt(snapshot('oud', null))
    const page = { template: '<div />' }
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: page }, { path: '/lijstjes/:id', name: 'list', component: page }] })
    const wrapper = mount(ListItemView, { props: { id: L, item: I }, global: { plugins: [router] } })
    await flushPromises()
    await wrapper.get('input[type="text"]').setValue('Halfvolle melk')
    adopt(snapshot('van de ander', '2026-12-31'))
    await flushPromises()
    await wrapper.get('form').trigger('submit')

    expect(view.value?.items[L]?.[0]).toMatchObject({ name: 'Halfvolle melk', note: 'van de ander', due_date: '2026-12-31' })
  })
})
