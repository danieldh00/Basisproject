import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchListPeople, saveDefaultSharing } from '@/api/lists'

import ListSettingsView from '../views/ListSettingsView.vue'

const LIST = '01990000-0000-7000-8000-000000000001'
const PARTNER = '01990000-0000-7000-8000-000000000002'
const OTHER = '01990000-0000-7000-8000-000000000003'

vi.mock('vue-router', () => ({ useRouter: () => ({ replace: vi.fn() }), RouterLink: { template: '<a><slot /></a>' } }))
vi.mock('@/session', () => ({ session: { user: { role: 'owner' } } }))
vi.mock('../client', () => ({ clientFor: () => ({}) }))
vi.mock('../state', () => ({ offline: ref(false) }))
vi.mock('../components/ListStatus.vue', () => ({ default: { template: '<span />' } }))
vi.mock('../lists/store', () => ({
  adopt: vi.fn(),
  deleteList: vi.fn(),
  renameList: vi.fn(),
  view: ref({ lists: [{ id: '01990000-0000-7000-8000-000000000001', name: 'Boodschappen', shared_with: [], stores_enabled: false, templates_enabled: false, can_manage: true }], stores: {}, templates: {} }),
}))
vi.mock('@/api/lists', () => ({ fetchListPeople: vi.fn(), saveDefaultSharing: vi.fn(), saveListMembers: vi.fn(), saveListSettings: vi.fn(), addListStore: vi.fn(), removeListStore: vi.fn(), removeListTemplate: vi.fn() }))

async function opened() {
  vi.mocked(fetchListPeople).mockResolvedValue([
    { id: PARTNER, name: 'Partner', all_lists: false },
    { id: OTHER, name: 'Ander', all_lists: true },
  ])
  const wrapper = mount(ListSettingsView, { props: { id: LIST } })
  await flushPromises()
  // Winkels, Sjablonen, two boxes for this list, then two for all lists.
  const box = () => wrapper.findAll('input[type="checkbox"]')[4]
  return { wrapper, box }
}

describe('sharing all lists', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('adds a person and keeps who was already chosen', async () => {
    const { box } = await opened()
    await box()?.setValue(true)
    await flushPromises()
    expect(vi.mocked(saveDefaultSharing).mock.calls[0]?.[0]).toEqual([PARTNER, OTHER])
    expect((box()?.element as HTMLInputElement).checked).toBe(true)
  })

  it('shows the error when saving fails', async () => {
    vi.mocked(saveDefaultSharing).mockRejectedValue(new ApiError('bad', 500, 'Opslaan is niet gelukt.'))
    const { wrapper, box } = await opened()
    await box()?.setValue(true)
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('Opslaan is niet gelukt.')
    expect((box()?.element as HTMLInputElement).checked).toBe(false)
  })
})
