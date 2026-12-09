import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { TaskComment } from '@/api/tasks'

import TaskConversation from '../TaskConversation.vue'

const projectId = '0193a1c2-7d4e-7f00-8b00-000000000001'
const taskId = '0193a1c2-7d4e-7f00-8f00-000000000003'
const path = `/api/projects/${projectId}/tasks/${taskId}/comments`
const question: TaskComment = {
  id: '0193a1c2-7d4e-7f00-8f30-000000000001',
  author: 'AquaTech-bouwer',
  via: 'mcp',
  body: 'Welke kolommen?',
  created_at: '2026-12-09T09:00:00Z',
}
const answer: TaskComment = { ...question, id: '0193a1c2-7d4e-7f00-8f30-000000000002', author: 'Daniël', via: 'dashboard', body: 'Datum en bedrag.' }

async function mountConversation(routes: Record<string, [number, unknown?]>) {
  const calls = stubFetch(routes)
  const wrapper = mount(TaskConversation, { props: { projectId, taskId } })
  await flushPromises()
  return { calls, wrapper }
}

describe('TaskConversation', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the conversation with a mark for lines placed by a Claude', async () => {
    const { wrapper } = await mountConversation({ [`GET ${path}`]: [200, { data: [question] }] })
    expect(wrapper.text()).toContain('Welke kolommen?')
    expect(wrapper.text()).toContain('AquaTech-bouwer')
    expect(wrapper.find('.via').text()).toBe('via Claude')
  })

  it('says so when there are no replies yet', async () => {
    const { wrapper } = await mountConversation({ [`GET ${path}`]: [200, { data: [] }] })
    expect(wrapper.text()).toContain('Nog geen reacties.')
  })

  it('adds a reply at the bottom, empties the box and tells the card', async () => {
    const { calls, wrapper } = await mountConversation({
      [`GET ${path}`]: [200, { data: [question] }],
      [`POST ${path}`]: [201, { data: answer }],
    })
    await wrapper.get('textarea').setValue('  Datum en bedrag.  ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain(`POST ${path}`)
    expect(wrapper.findAll('.lines li').map((item) => item.find('.body').text())).toEqual(['Welke kolommen?', 'Datum en bedrag.'])
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
    expect(wrapper.emitted('added')).toHaveLength(1)
  })

  it('shows a refusal from the server and keeps the text', async () => {
    const { wrapper } = await mountConversation({
      [`GET ${path}`]: [200, { data: [] }],
      [`POST ${path}`]: [422, { message: 'Deze taak heeft het maximum van 300 reacties.', errors: { comment: ['Deze taak heeft het maximum van 300 reacties.'] } }],
    })
    await wrapper.get('textarea').setValue('Nog één')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('Nog één')
    expect(wrapper.emitted('added')).toBeUndefined()
  })

  it('reports a failed load', async () => {
    const { wrapper } = await mountConversation({ [`GET ${path}`]: [500, { message: 'fout' }] })
    expect(wrapper.text()).toContain('Reacties laden lukte niet.')
  })
})
