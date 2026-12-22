import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'
import type { Recipe } from '@/api/recipes'
import { fetchLists, sendIngredients } from '@/api/lists'

import ShoppingSheet from '../components/ShoppingSheet.vue'

vi.mock('@/api/lists', () => ({
  fetchLists: vi.fn(),
  sendIngredients: vi.fn(),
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
const boodschappen = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const bouw = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const snapshot = (rows: { id: string; name: string; open_count: number }[]) => ({ lists: rows }) as Awaited<ReturnType<typeof fetchLists>>
const lists = snapshot([
  { id: boodschappen, name: 'Boodschappen', open_count: 3 },
  { id: bouw, name: 'Bouwmarkt', open_count: 0 },
])
const sent = (added: string[], skipped: { name: string; existing: string }[], stores: Record<string, string>) =>
  ({ list: boodschappen, added, reopened: [], skipped, stores, matches: {} }) as Awaited<ReturnType<typeof sendIngredients>>

async function opened(scaleFactor = 2) {
  vi.mocked(fetchLists).mockResolvedValue(lists)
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

  it('shows nothing while there are no lists or the account may not use them', async () => {
    vi.mocked(fetchLists).mockResolvedValue(snapshot([]))
    const unlinked = mount(ShoppingSheet, { props: { recipe, scaleFactor: 1 } })
    await flushPromises()
    expect(unlinked.find('button').exists()).toBe(false)

    vi.mocked(fetchLists).mockRejectedValue(new ApiError('forbidden', 403, 'Geen toegang'))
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
    vi.mocked(sendIngredients).mockResolvedValue(sent(['Varkensschouder (3,6 kg)'], [{ name: 'Ui', existing: 'Ui (2)' }], { 'Varkensschouder (3,6 kg)': 'Slager', Zout: 'Nettorama', Peper: 'Nettorama', Olie: 'Nettorama' }))
    const wrapper = await opened()

    await wrapper.findAll('[role="radio"]')[1]?.trigger('click')
    await wrapper.findAll('input[type="checkbox"]')[2]?.setValue(true)
    await wrapper.findAll('button').find((item) => item.text().endsWith('naar lijstje'))?.trigger('click')
    await flushPromises()

    expect(sendIngredients).toHaveBeenCalledWith(
      bouw,
      [
        { name: 'Varkensschouder', quantity: 3600, unit: 'g' },
        { name: 'Ui', quantity: 2, unit: null },
        { name: 'Zout', quantity: 20, unit: 'g' },
      ],
      'Pulled pork',
      expect.anything(),
    )
    expect(wrapper.get('[role="status"]').text()).toBe('1 toegevoegd, 1 stonden er al.')
    expect(wrapper.get('.shops').text()).toBe('Slager 1 · Nettorama 3')
    await wrapper.findAll('button').find((item) => item.text() === 'Klaar')?.trigger('click')
    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
  })

  it('says why it failed and does not claim success', async () => {
    vi.mocked(sendIngredients).mockRejectedValue(new ApiError('bad', 502, 'De boodschappenlijst is niet bereikbaar.'))
    const wrapper = await opened(1)

    await wrapper.findAll('button').find((item) => item.text().endsWith('naar lijstje'))?.trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('niet bereikbaar')
    expect(wrapper.find('[role="status"]').exists()).toBe(false)
  })

  it('reports a failed or empty list lookup and closes with the cross', async () => {
    vi.mocked(fetchLists).mockResolvedValueOnce(lists)
    const wrapper = mount(ShoppingSheet, { props: { recipe, scaleFactor: 1 } })
    await flushPromises()

    vi.mocked(fetchLists).mockRejectedValueOnce(new ApiError('bad', 502, 'Niet bereikbaar.'))
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('Niet bereikbaar.')

    vi.mocked(fetchLists).mockRejectedValueOnce(new Error('boom'))
    await wrapper.get('[aria-label="Sluiten"]').trigger('click')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('Lijsten ophalen mislukt.')

    vi.mocked(fetchLists).mockResolvedValueOnce(snapshot([]))
    await wrapper.get('[aria-label="Sluiten"]').trigger('click')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('nog geen lijsten')
  })
})
