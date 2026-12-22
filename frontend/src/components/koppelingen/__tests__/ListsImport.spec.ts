import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { pollSettings } from '@/api/shoppingList'

import ListsImport from '../ListsImport.vue'

async function pick(wrapper: ReturnType<typeof mount>, text: string): Promise<void> {
  const input = wrapper.get<HTMLInputElement>('#lijstjes-import-bestand')
  const file = new File([text], 'export.json', { type: 'application/json' })
  Object.defineProperty(input.element, 'files', { value: { item: () => file, length: 1 }, configurable: true })
  await input.trigger('change')
  await flushPromises()
}

const token = '0193a1c2-7d4e-7f00-8a00-0000000000bb'

describe('ListsImport', () => {
  beforeEach(() => {
    pollSettings.everyMs = 0
  })
  afterEach(() => {
    pollSettings.everyMs = 1000
    vi.unstubAllGlobals()
  })

  it('imports from the linked list app with one tap and shows the report', async () => {
    const calls = stubFetch({
      'POST /api/shopping-list/import': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'done', data: ['todo.boodschappen: 3 items, 1 winkels, 0 sjablonen, 2 producten'] } }],
    })
    const wrapper = mount(ListsImport)

    await wrapper.findAll('button').find((b) => b.text().startsWith('Importeren'))?.trigger('click')
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('todo.boodschappen: 3 items')
    })

    expect(calls[0]).toBe('POST /api/shopping-list/import')
  })

  it('sends the export and shows one line per list', async () => {
    const calls = stubFetch({ 'POST /api/lists/import': [200, { data: { report: ['todo.boodschappen: 3 items, 1 winkels, 0 sjablonen, 2 producten'] } }] })
    const wrapper = mount(ListsImport)

    await pick(wrapper, JSON.stringify({ meta: { soort: 'lijstjes-export' }, ha: { lists: [] } }))

    expect(calls).toEqual(['POST /api/lists/import'])
    expect(wrapper.text()).toContain('todo.boodschappen: 3 items')
  })

  it('refuses a file that is not JSON without calling the server', async () => {
    const calls = stubFetch({})
    const wrapper = mount(ListsImport)

    await pick(wrapper, 'geen json')

    expect(calls).toEqual([])
    expect(wrapper.get('[role="alert"]').text()).toContain('geen geldig JSON-bestand')
  })
})
