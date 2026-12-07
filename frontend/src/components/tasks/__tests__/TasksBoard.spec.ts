import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { routeFetcher, stubFetch, type Routes } from '@/__tests__/fake-api'
import type { Task, TaskSection } from '@/api/tasks'
import { makeProject } from '@/components/projects/__tests__/project-fixture'

import TasksBoard from '../TasksBoard.vue'

const project = makeProject({ name: 'Netwerk' })
const base = `/api/projects/${project.id}/tasks`
const woning: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000700', name: 'Woning', position: 0 }

function task(n: number, overrides: Partial<Task> = {}): Task {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000007${String(n).padStart(2, '0')}`,
    section_id: null,
    title: `Taak ${String(n)}`,
    description: null,
    done: false,
    done_at: null,
    position: n,
    github_issue_number: null,
    created_at: '2026-12-07T10:00:00Z',
    updated_at: '2026-12-07T10:00:00Z',
    ...overrides,
    status: overrides.status ?? (overrides.done ? 'done' : 'todo'),
  }
}

/** Like stubFetch, but returns the JSON bodies that were sent. */
function recordBodies(routes: Routes): unknown[] {
  const bodies: unknown[] = []
  const answer = routeFetcher(routes)
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body))
    return answer(input, init)
  })
  return bodies
}

async function mountBoard(view: 'status' | 'section' = 'section', readonly = false) {
  localStorage.setItem('takenbord-weergave', view)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/projecten/:id', name: 'project', component: { template: '<div />' } }] })
  const wrapper = mount(TasksBoard, { props: { project, readonly }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

describe('TasksBoard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    localStorage.clear()
    document.body.innerHTML = ''
  })

  it('opens per status: a card per task with its section as heading', async () => {
    stubFetch({
      [`GET ${base}`]: [200, {
        data: [
          task(1),
          task(2, { section_id: woning.id, status: 'doing', description: 'Twee kabels' }),
          task(3, { status: 'waiting' }),
          task(4, { done: true, done_at: '2026-12-07T11:00:00Z' }),
        ],
        sections: [woning],
      }],
    })
    localStorage.clear()
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/projecten/:id', name: 'project', component: { template: '<div />' } }] })
    const wrapper = mount(TasksBoard, { props: { project }, global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.findAll('.column-title').map((h) => h.text())).toEqual(['Te doen1', 'Bezig1', 'Wacht1', 'Klaar1'])
    const doing = wrapper.findAll('.column')[1]
    expect(doing?.get('.kicker').text()).toBe('Woning')
    expect(doing?.get('.description').text()).toBe('Twee kabels')
    expect(wrapper.get('[aria-pressed="true"]').text()).toBe('Per status')
    expect(wrapper.findAll('.column')[3]?.find('.add-open').exists()).toBe(false)
  })

  it('adds a task with the status of its column', async () => {
    const calls = recordBodies({
      [`GET ${base}`]: [200, { data: [], sections: [] }],
      [`POST ${base}`]: [201, { data: task(5, { status: 'waiting' }) }],
    })
    const wrapper = await mountBoard('status')
    const waiting = wrapper.findAll('.column')[2]
    await waiting?.get('.add-open').trigger('click')
    await waiting?.get('.add input').setValue('Offerte afwachten')
    await waiting?.get('.add').trigger('submit')
    await flushPromises()

    expect(calls).toEqual([{ title: 'Offerte afwachten', section_id: null, status: 'waiting' }])
  })

  it('changes the status and description from the edit form', async () => {
    const open = task(1)
    const bodies = recordBodies({
      [`GET ${base}`]: [200, { data: [open], sections: [] }],
      [`PATCH ${base}/${open.id}`]: [200, { data: { ...open, status: 'doing', description: 'Notitie' } }],
    })
    const wrapper = await mountBoard('status')
    await wrapper.get('.task-card .title button').trigger('click')
    await wrapper.get('.task-card textarea').setValue('Notitie')
    await wrapper.get('.task-card select').setValue('doing')
    await wrapper.get('.task-card form').trigger('submit')
    await flushPromises()

    expect(bodies).toEqual([{ description: 'Notitie', status: 'doing' }])
    expect(wrapper.findAll('.column')[1]?.text()).toContain('Taak 1')
  })

  it('lets a member read and add, but not tick off, edit or drag', async () => {
    stubFetch({ [`GET ${base}`]: [200, { data: [task(1)], sections: [woning] }] })
    const wrapper = await mountBoard('section', true)

    expect(wrapper.find('.task-card input[type="checkbox"]').exists()).toBe(false)
    expect(wrapper.find('.task-card .title button').exists()).toBe(false)
    expect(wrapper.get('.task-card').attributes('draggable')).toBe('false')
    expect(wrapper.find('button.name').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('+ Sectie')
    expect(wrapper.find('.add-open').exists()).toBe(true)
  })

  it('shows a column per section with progress and folds done tasks away', async () => {
    stubFetch({
      [`GET ${base}`]: [200, { data: [task(1), task(2, { section_id: woning.id }), task(3, { section_id: woning.id, done: true })], sections: [woning] }],
    })
    const wrapper = await mountBoard()

    expect(wrapper.findAll('.column-title').map((h) => h.text())).toEqual(['Zonder sectie0/1', 'Woning1/2'])
    expect(wrapper.text()).toContain('1/3 afgerond')
    expect(wrapper.get('details.done summary').text()).toBe('1 afgerond')
  })

  it('adds a task to a section', async () => {
    const created = task(4, { section_id: woning.id, title: 'Switch' })
    const calls = stubFetch({
      [`GET ${base}`]: [200, { data: [], sections: [woning] }],
      [`POST ${base}`]: [201, { data: created }],
    })
    const wrapper = await mountBoard()
    await wrapper.get('.add-open').trigger('click')
    await wrapper.get('.add input').setValue('Switch')
    await wrapper.get('.add').trigger('submit')
    await flushPromises()

    expect(calls.filter((c) => c === `POST ${base}`)).toHaveLength(1)
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('offers the prefix conversion, runs it, and remembers a no', async () => {
    const calls = stubFetch({
      [`GET ${base}`]: [200, { data: [task(1, { title: 'woning: switch' })], sections: [] }],
      [`POST ${base}/sections-from-prefixes`]: [200, { data: { tasks: 1, sections: 1 } }],
    })
    const wrapper = await mountBoard()
    expect(wrapper.get('.suggest').text()).toContain('1 taak begint met een voorvoegsel')

    await wrapper.get('.suggest .btn-primary').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/sections-from-prefixes`)
    expect(wrapper.text()).toContain('1 taken omgezet, 1 nieuwe secties.')

    await wrapper.get('.suggest .btn-secondary').trigger('click')
    expect(wrapper.find('.suggest').exists()).toBe(false)
    expect(localStorage.getItem(`taken-voorvoegsels-genegeerd:${project.id}`)).toBe('1')
  })

  it('moves a task to another section from the edit form', async () => {
    const loose = task(1)
    const calls = stubFetch({
      [`GET ${base}`]: [200, { data: [loose], sections: [woning] }],
      [`POST ${base}/${loose.id}/move`]: [200, { data: { ...loose, section_id: woning.id } }],
    })
    const wrapper = await mountBoard()
    await wrapper.get('.task-card .title button').trigger('click')
    await wrapper.findAll('.task-card select')[1]?.setValue(woning.id)
    await wrapper.get('.task-card form').trigger('submit')
    await flushPromises()

    expect(calls).toContain(`POST ${base}/${loose.id}/move`)
    expect(calls).not.toContain(`PATCH ${base}/${loose.id}`)
  })

  it('keeps GitHub tasks read-only but lets them move between open columns', async () => {
    stubFetch({ [`GET ${base}`]: [200, { data: [task(1, { github_issue_number: 9 })], sections: [woning] }] })
    const wrapper = await mountBoard()
    expect(wrapper.get('.task-card input[type="checkbox"]').attributes('disabled')).toBeDefined()
    await wrapper.get('.task-card .title button').trigger('click')
    expect(wrapper.find('.task-card input[type="text"]').exists()).toBe(false)
    expect(wrapper.find('.task-card textarea').exists()).toBe(false)
    expect(wrapper.findAll('.task-card select')[0]?.findAll('option').map((o) => o.text())).toEqual(['Te doen', 'Bezig', 'Wacht'])
    expect(wrapper.find('.task-card .danger').exists()).toBe(false)
  })
})
