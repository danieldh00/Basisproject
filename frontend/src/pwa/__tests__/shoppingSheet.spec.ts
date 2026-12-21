import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'
import type { Recipe } from '@/api/recipes'
import { fetchShoppingListStatus, fetchShoppingLists, sendToShoppingList } from '@/api/shoppingList'

import ShoppingSheet from '../components/ShoppingSheet.vue'

vi.mock('@/api/shoppingList', () => ({
  fetchShoppingListStatus: vi.fn(),
  fetchShoppingLists: vi.fn(),
  sendToShoppingList: vi.fn(),
}))

const recipe: Recipe = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  appliance: 'kamado',
  title: 'Pulled pork',
  summary: null,
  heat_source: null,
  scale_by: 'weight',
  scale_amount: 1800,
  scale_label: null,
  total_minutes: null,
  temperature_c: null,
  has_image: false,
  pairing: null,
  archived_at: null,
  created_at: '2026-12-19T08:00:00Z',
  updated_at: '2026-12-19T08:00:00Z',
  notes: null,
  ingredients: [
    { name: 'Varkensschouder', quantity: 1800, unit: 'g', scales: true, note: null, step: null },
    { name: 'Ui', quantity: 2, unit: null, scales: false, note: null, step: null },
    { name: 'Zout', quantity: 10, unit: 'g', scales: true, note: null, step: null },
    { name: 'Peper', quantity: null, unit: null, scales: true, note: null, step: null },
  ],
  steps: [],
}
const lists = [
  { entity_id: 'todo.boodschappen', name: 'Boodschappen', open_count: 3 },
  { entity_id: 'todo.bouw', name: 'Bouwmarkt', open_count: 0 },
]

async function opened(scaleFactor = 2) {
  vi.mocked(fetchShoppingListStatus).mockResolvedValue({ configured: true, url: 'http://x', token_hint: '1234' })
  vi.mocked(fetchShoppingLists).mockResolvedValue(lists)
  const wrapper = mount(ShoppingSheet, { props: { recipe, scaleFactor } })
  await flushPromises()
  await wrapper.get('button').trigger('click')
  await flushPromises()
  return wrapper
}

describe('ShoppingSheet', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('shows nothing while the list app is not linked or the account may not use it', async () => {
    vi.mocked(fetchShoppingListStatus).mockResolvedValue({ configured: false, url: null, token_hint: null })
    const unlinked = mount(ShoppingSheet, { props: { recipe, scaleFactor: 1 } })
    await flushPromises()
    expect(unlinked.find('button').exists()).toBe(false)

    vi.mocked(fetchShoppingListStatus).mockRejectedValue(new ApiError('forbidden', 403, 'Geen toegang'))
    const refused = mount(ShoppingSheet, { props: { recipe, scaleFactor: 1 } })
    await flushPromises()
    expect(refused.find('button').exists()).toBe(false)
  })

  it('offers the lists and starts with staples and "to taste" lines unchecked', async () => {
    const wrapper = await opened()

    expect(wrapper.text()).toContain('Boodschappen · 3')
    expect(wrapper.text()).toContain('Bouwmarkt · 0')
    const boxes = wrapper.findAll('input[type="checkbox"]').map((box) => (box.element as HTMLInputElement).checked)
    expect(boxes).toEqual([true, true, false, false])
    expect(wrapper.text()).toContain('3,6 kg')
    expect(wrapper.text()).toContain('naar smaak')
    expect(wrapper.text()).toContain('2 naar lijstje')
  })

  it('sends the checked lines in the scaled amount to the chosen list', async () => {
    vi.mocked(sendToShoppingList).mockResolvedValue({ added: 1, reopened: 0, skipped: ['Ui'], stores: { Nettorama: 3, Slager: 1 } })
    const wrapper = await opened()

    await wrapper.findAll('[role="radio"]')[1]?.trigger('click')
    await wrapper.findAll('input[type="checkbox"]')[2]?.setValue(true)
    await wrapper.findAll('button').find((item) => item.text().endsWith('naar lijstje'))?.trigger('click')
    await flushPromises()

    expect(sendToShoppingList).toHaveBeenCalledWith(
      {
        list: 'todo.bouw',
        source: 'Pulled pork',
        items: [
          { name: 'Varkensschouder', quantity: 3600, unit: 'g' },
          { name: 'Ui', quantity: 2, unit: null },
          { name: 'Zout', quantity: 20, unit: 'g' },
        ],
      },
      expect.anything(),
    )
    expect(wrapper.get('[role="status"]').text()).toBe('1 toegevoegd, 1 stonden er al.')
    expect(wrapper.get('.shops').text()).toBe('Nettorama 3 · Slager 1')
    await wrapper.findAll('button').find((item) => item.text() === 'Klaar')?.trigger('click')
    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
  })

  it('says why it failed and does not claim success', async () => {
    vi.mocked(sendToShoppingList).mockRejectedValue(new ApiError('bad', 502, 'De boodschappenlijst is niet bereikbaar.'))
    const wrapper = await opened(1)

    await wrapper.findAll('button').find((item) => item.text().endsWith('naar lijstje'))?.trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('niet bereikbaar')
    expect(wrapper.find('[role="status"]').exists()).toBe(false)
  })

  it('reports a failed or empty list lookup and closes with the cross', async () => {
    vi.mocked(fetchShoppingListStatus).mockResolvedValue({ configured: true, url: 'http://x', token_hint: '1234' })
    vi.mocked(fetchShoppingLists).mockRejectedValueOnce(new ApiError('bad', 502, 'Niet bereikbaar.'))
    const wrapper = mount(ShoppingSheet, { props: { recipe, scaleFactor: 1 } })
    await flushPromises()
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('Niet bereikbaar.')

    vi.mocked(fetchShoppingLists).mockRejectedValueOnce(new Error('boom'))
    await wrapper.get('[aria-label="Sluiten"]').trigger('click')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('Lijsten ophalen mislukt.')

    vi.mocked(fetchShoppingLists).mockResolvedValueOnce([])
    await wrapper.get('[aria-label="Sluiten"]').trigger('click')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('nog geen lijsten')
  })
})
