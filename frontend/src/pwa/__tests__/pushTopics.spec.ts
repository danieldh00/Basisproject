import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPushState, savePushTopic } from '@/api/push'

import PushTopics from '../components/PushTopics.vue'

vi.mock('../client', () => ({ clientFor: () => ({}) }))
vi.mock('../state', () => ({ offline: ref(false) }))
vi.mock('@/api/push', () => ({ fetchPushState: vi.fn(), savePushTopic: vi.fn() }))

async function opened() {
  vi.mocked(fetchPushState).mockResolvedValue({
    public_key: 'x',
    subscribed: true,
    topics: [{ topic: 'questions', enabled: true }, { topic: 'lists', enabled: false }, { topic: 'from_a_newer_server', enabled: true }],
  })
  const wrapper = mount(PushTopics)
  await flushPromises()
  return wrapper
}

const checked = (wrapper: Awaited<ReturnType<typeof opened>>): boolean[] => wrapper.findAll('input').map((box) => box.element.checked)

describe('notification switches', () => {
  beforeEach(() => vi.clearAllMocks())

  it('shows the kinds the server names, and skips one it does not know', async () => {
    const wrapper = await opened()
    expect(wrapper.findAll('label').map((label) => label.text())).toEqual([expect.stringContaining('Open vragen'), expect.stringContaining('Lijstjes')])
    expect(checked(wrapper)).toEqual([true, false])
  })

  it('saves a tap at once', async () => {
    const wrapper = await opened()
    vi.mocked(savePushTopic).mockResolvedValue([{ topic: 'questions', enabled: true }, { topic: 'lists', enabled: true }])
    await wrapper.findAll('input')[1]?.setValue(true)
    await flushPromises()
    expect(savePushTopic).toHaveBeenCalledWith('lists', true, expect.anything())
    expect(checked(wrapper)).toEqual([true, true])
  })

  it('puts the switch back when saving fails', async () => {
    const wrapper = await opened()
    vi.mocked(savePushTopic).mockRejectedValue(new ApiError('server', 500, 'Opslaan mislukt'))
    await wrapper.findAll('input')[1]?.setValue(true)
    await flushPromises()
    expect(checked(wrapper)).toEqual([true, false])
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })
})
