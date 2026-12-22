import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { ReportCard, Task } from '@/api/tasks'

import TaskCard from '../TaskCard.vue'

const projectId = '0193a1c2-7d4e-7f00-8b00-000000000001'
const taskId = '0193a1c2-7d4e-7f00-8a00-000000000801'
const task: Task = {
  id: taskId,
  section_id: null,
  title: 'Export maken',
  description: null,
  done: false,
  done_at: null,
  position: 0,
  github_issue_number: null,
  report_id: taskId,
  pr_number: null,
  pr_url: null,
  comment_count: 0,
  archived_at: null,
  status: 'todo',
  created_at: '2026-12-09T09:00:00Z',
  updated_at: '2026-12-09T09:00:00Z',
}
const own: ReportCard = { id: taskId, code: 'TAK-0007', status: 'akkoord', waiting_on: null, reporter: null, reported: false, mine: false, approved: false }
const link = { props: ['to'], template: '<a :data-to="JSON.stringify(to)"><slot /></a>' }

function mountCard(props: Record<string, unknown> = {}) {
  return mount(TaskCard, {
    props: { task, sections: [], kicker: null, repo: null, projectId, busy: false, report: own, ...props },
    global: { stubs: { RouterLink: link } },
  })
}

describe('TaskCard', () => {
  it('shows code and status of an ordinary task and links to its conversation', () => {
    const wrapper = mountCard()
    expect(wrapper.get('.code').text()).toBe('TAK-0007')
    expect(wrapper.get('.pill').text()).toBe('akkoord')
    const conversation = wrapper.get('.conversation-link')
    expect(conversation.text()).toBe('Gesprek')
    expect(JSON.parse(conversation.attributes('data-to') ?? '{}')).toEqual({ name: 'project-report', params: { id: projectId, reportId: taskId } })
  })

  it('counts the replies in the conversation link and keeps the checkbox and editing of an ordinary task', () => {
    const wrapper = mountCard({ task: { ...task, comment_count: 2 } })
    expect(wrapper.get('.conversation-link').text()).toBe('2 reacties')
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(true)
    expect(wrapper.find('.title button').exists()).toBe(true)
  })

  it('opens the conversation from the title of a task a reporter filed, without checkbox or editing', () => {
    const wrapper = mountCard({ report: { ...own, reported: true, reporter: 'Compagnon' } })
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
    expect(wrapper.find('.title button').exists()).toBe(false)
    expect(wrapper.get('.title a').text()).toBe('Export maken')
  })
})
