import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ListsImport from '../ListsImport.vue'

async function pick(wrapper: ReturnType<typeof mount>, text: string): Promise<void> {
  const input = wrapper.get<HTMLInputElement>('#lijstjes-import-bestand')
  const file = new File([text], 'export.json', { type: 'application/json' })
  Object.defineProperty(input.element, 'files', { value: { item: () => file, length: 1 }, configurable: true })
  await input.trigger('change')
  await flushPromises()
}

describe('ListsImport', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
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
