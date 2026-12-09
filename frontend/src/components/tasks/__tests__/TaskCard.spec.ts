import { mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { describe, expect, it } from 'vitest'

import type { Task } from '@/api/tasks'

import TaskCard from '../TaskCard.vue'

const projectId = '0193a1c2-7d4e-7f00-8b00-000000000001'
const task: Task = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000801',
  section_id: null,
  title: 'Export maken',
  description: null,
  done: false,
  done_at: null,
  position: 0,
  github_issue_number: null,
  report_id: null,
  pr_number: null,
  pr_url: null,
  comment_count: 0, archived_at: null,
  status: 'todo',
  created_at: '2026-12-09T09:00:00Z',
  updated_at: '2026-12-09T09:00:00Z',
}

/** Stands in for the conversation so the card's counter can be driven without the API. */
const ConversationStub = defineComponent({
  name: 'TaskConversation',
  emits: ['added'],
  setup(_props, { emit }) {
    return () => h('button', { class: 'add-stub', onClick: () => { emit('added') } }, 'reageer')
  },
})

describe('TaskCard', () => {
  it('does not count a reply twice once the server count includes it', async () => {
    const wrapper = mount(TaskCard, {
      props: { task, sections: [], kicker: null, repo: null, projectId, busy: false },
      global: { stubs: { TaskConversation: ConversationStub, RouterLink: true } },
    })
    await wrapper.find('.title button').trigger('click')
    await wrapper.find('.add-stub').trigger('click')
    await wrapper.get('button.btn-secondary').trigger('click')
    expect(wrapper.text()).toContain('1 reactie')
    await wrapper.setProps({ task: { ...task, comment_count: 1 } })
    expect(wrapper.text()).toContain('1 reactie')
    expect(wrapper.text()).not.toContain('2 reacties')
  })
})
