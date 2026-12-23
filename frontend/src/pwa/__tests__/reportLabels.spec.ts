import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Task } from '@/api/tasks'

vi.mock('../state', async () => ({ offline: (await import('vue')).ref(false), hasPart: () => true, useDirty: () => undefined }))

import ReportsView from '../views/ReportsView.vue'
import TaskStatusPicker from '../components/TaskStatusPicker.vue'

const projectId = '22222222-2222-4222-8222-222222222222'
const taskId = '11111111-1111-4111-8111-111111111111'

const report = (over: Record<string, unknown>) => ({
  id: taskId,
  project_id: projectId,
  code: 'TAK-0013',
  project: 'PRJ-0001 Shop',
  type: 'bug',
  priority: 'hoog',
  status: 'te testen',
  reported: true,
  title: 'Totaal klopt niet',
  page: null,
  device: null,
  pr: null,
  version: null,
  rejection_reason: null,
  created_at: '2026-12-21T05:15:00Z',
  updated_at: '2026-12-21T05:15:00Z',
  mine: false,
  reporter: 'Compagnon',
  waiting_on: null,
  comments: 2,
  ...over,
})

const task = (over: Partial<Task>): Task => ({
  id: taskId,
  section_id: null,
  title: 'Totaal klopt niet',
  description: null,
  status: 'todo',
  done: false,
  done_at: null,
  position: 0,
  github_issue_number: null,
  report_id: taskId,
  pr_number: null,
  pr_url: null,
  comment_count: 0,
  archived_at: null,
  created_at: '2026-12-21T05:15:00Z',
  updated_at: '2026-12-21T05:15:00Z',
  ...over,
})

describe('labels of a task in the app', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  async function list(over: Record<string, unknown>): Promise<string> {
    stubFetch({ 'GET /api/reports': [200, { data: [report(over)] }] })
    const wrapper = mount(ReportsView, { global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()
    return wrapper.text()
  }

  it('says that an approved task waits for the release', async () => {
    expect(await list({ approval: { state: 'approved', approved_by: 'Compagnon', approved_at: '2026-12-21T06:00:00Z' } })).toContain('goedgekeurd · wacht op release')
  })

  it('shows the status next to who it waits for, with type, priority and replies', async () => {
    const text = await list({ waiting_on: 'you' })
    expect(text).toContain('te testen')
    expect(text).toContain('Wacht op jou')
    expect(text).toContain('bug · hoog · 2 reacties')
  })

  it('moves a task to another column, and offers nothing for a GitHub issue', async () => {
    const path = `/api/projects/${projectId}/tasks`
    const calls = stubFetch({ [`GET ${path}`]: [200, { data: [task({})], sections: [], reports: {} }], [`PATCH ${path}/${taskId}`]: [200, { data: task({ status: 'doing' }) }] })
    const props = { projectId, taskId, reportStatus: 'akkoord' }
    const wrapper = mount(TaskStatusPicker, { props })
    await flushPromises()
    await wrapper.findAll('button')[1]?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`PATCH ${path}/${taskId}`)
    expect(wrapper.emitted('changed')).toHaveLength(1)

    stubFetch({ [`GET ${path}`]: [200, { data: [task({ github_issue_number: 14 })], sections: [], reports: {} }] })
    const github = mount(TaskStatusPicker, { props })
    await flushPromises()
    expect(github.find('button').exists()).toBe(false)
  })
})
