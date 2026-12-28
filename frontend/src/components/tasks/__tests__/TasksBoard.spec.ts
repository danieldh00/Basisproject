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
    report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null,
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
  const router = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/projecten/:id', name: 'project', component: { template: '<div />' } },
    { path: '/projecten/:id/melding/:reportId', name: 'project-report', component: { template: '<div />' } },
  ] })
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
        reports: {},
      }],
    })
    localStorage.clear()
    const router = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/projecten/:id', name: 'project', component: { template: '<div />' } },
    { path: '/projecten/:id/melding/:reportId', name: 'project-report', component: { template: '<div />' } },
  ] })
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
      [`GET ${base}`]: [200, { data: [], sections: [], reports: {} }],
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
    const saved = { ...open, status: 'doing' as const, description: 'Notitie' }
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: [open], sections: [], reports: {} }],
      [`PATCH ${base}/${open.id}`]: [200, { data: saved }],
    }
    const bodies = recordBodies(routes)
    const wrapper = await mountBoard('status')
    routes[`GET ${base}`] = [200, { data: [saved], sections: [], reports: {} }]
    await wrapper.get('.task-card .title button').trigger('click')
    await wrapper.get('.task-card textarea').setValue('Notitie')
    await wrapper.get('.task-card select').setValue('doing')
    await wrapper.get('.task-card form').trigger('submit')
    await flushPromises()

    expect(bodies).toEqual([{ description: 'Notitie', status: 'doing' }])
    expect(wrapper.findAll('.column')[1]?.text()).toContain('Taak 1')
  })

  it('lets a member read and add, but not tick off, edit or drag', async () => {
    stubFetch({ [`GET ${base}`]: [200, { data: [task(1)], sections: [woning], reports: {} }] })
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
      [`GET ${base}`]: [200, { data: [task(1), task(2, { section_id: woning.id }), task(3, { section_id: woning.id, done: true })], sections: [woning], reports: {} }],
    })
    const wrapper = await mountBoard()

    expect(wrapper.findAll('.column-title').map((h) => h.text())).toEqual(['Zonder sectie0/1', 'Woning1/2'])
    expect(wrapper.text()).toContain('1/3 afgerond')
    expect(wrapper.get('details.done summary').text()).toBe('1 afgerond')
  })

  it('adds a task to a section', async () => {
    const created = task(4, { section_id: woning.id, title: 'Switch' })
    const calls = stubFetch({
      [`GET ${base}`]: [200, { data: [], sections: [woning], reports: {} }],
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
      [`GET ${base}`]: [200, { data: [task(1, { title: 'woning: switch' })], sections: [], reports: {} }],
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
      [`GET ${base}`]: [200, { data: [loose], sections: [woning], reports: {} }],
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
    stubFetch({ [`GET ${base}`]: [200, { data: [task(1, { github_issue_number: 9 })], sections: [woning], reports: {} }] })
    const wrapper = await mountBoard()
    expect(wrapper.get('.task-card input[type="checkbox"]').attributes('disabled')).toBeDefined()
    await wrapper.get('.task-card .title button').trigger('click')
    expect(wrapper.find('.task-card input[type="text"]').exists()).toBe(false)
    expect(wrapper.find('.task-card .edit textarea').exists()).toBe(false)
    expect(wrapper.findAll('.task-card select')[0]?.findAll('option').map((o) => o.text())).toEqual(['Te doen', 'Bezig', 'Wacht'])
    expect(wrapper.find('.task-card .danger').exists()).toBe(false)
  })

  it('adds, renames, shifts and removes a section', async () => {
    const schuur: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000701', name: 'Schuur', position: 1 }
    const calls = stubFetch({
      [`GET ${base}`]: [200, { data: [task(1, { section_id: woning.id })], sections: [woning], reports: {} }],
      [`POST /api/projects/${project.id}/task-sections`]: [201, { data: schuur }],
      [`PATCH /api/projects/${project.id}/task-sections/${schuur.id}`]: [200, { data: { ...schuur, name: 'Garage' } }],
      [`DELETE /api/projects/${project.id}/task-sections/${schuur.id}`]: [204],
    })
    const wrapper = await mountBoard('status')
    const addButton = wrapper.findAll('button').find((b) => b.text() === '+ Sectie')
    await addButton?.trigger('click')
    await wrapper.get('#sectie-nieuw').setValue('Schuur')
    await wrapper.get('.new-section').trigger('submit')
    await flushPromises()
    expect(wrapper.get('[aria-pressed="true"]').text()).toBe('Per sectie')
    expect(wrapper.findAll('.column-title').map((h) => h.text())).toEqual(['Woning0/1', 'Schuur0/0'])

    await wrapper.get('button[aria-label="Sectie Schuur wijzigen"]').trigger('click')
    await wrapper.get('.rename input').setValue('Garage')
    await wrapper.get('.rename').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Garage')

    await wrapper.get('button[aria-label="Sectie Garage wijzigen"]').trigger('click')
    await wrapper.get('.rename .danger').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/projects/${project.id}/task-sections/${schuur.id}`)
  })

  it('moves a section to the right', async () => {
    const schuur: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000701', name: 'Schuur', position: 1 }
    const bodies = recordBodies({
      [`GET ${base}`]: [200, { data: [], sections: [woning, schuur], reports: {} }],
      [`PATCH /api/projects/${project.id}/task-sections/${woning.id}`]: [200, { data: { ...woning, position: 1 } }],
    })
    const wrapper = await mountBoard('section')
    await wrapper.get('button[aria-label="Sectie Woning wijzigen"]').trigger('click')
    expect(wrapper.get('button[aria-label="Sectie naar links"]').attributes('disabled')).toBeDefined()
    await wrapper.get('button[aria-label="Sectie naar rechts"]').trigger('click')
    await flushPromises()
    expect(bodies).toEqual([{ position: 1 }])
  })

  it('ticks off and removes a task, and shows an error after a failed change', async () => {
    const open = task(1)
    const done = { ...open, status: 'done' as const, done: true, done_at: '2026-12-07T11:00:00Z' }
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: [open, task(2)], sections: [], reports: {} }],
      [`PATCH ${base}/${open.id}`]: [200, { data: done }],
      [`DELETE ${base}/${task(2).id}`]: [500, { message: 'Kapot' }],
    }
    const calls = stubFetch(routes)
    const wrapper = await mountBoard('status')
    routes[`GET ${base}`] = [200, { data: [done, task(2)], sections: [], reports: {} }]
    await wrapper.get(`#task-${open.id}`).trigger('change')
    await flushPromises()
    expect(wrapper.findAll('.column')[3]?.text()).toContain('Taak 1')

    await wrapper.findAll('.task-card .title button')[0]?.trigger('click')
    await wrapper.get('.task-card .danger').trigger('click')
    // Deleting takes the conversation along, so it asks first (B-096).
    expect(calls).not.toContain(`DELETE ${base}/${task(2).id}`)
    await wrapper.get('.task-card .confirm .btn-danger').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE ${base}/${task(2).id}`)
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('keeps the typed text and shows the error in the form when saving fails (B-018)', async () => {
    const open = task(1)
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: [open], sections: [woning], reports: {} }],
      [`PATCH ${base}/${open.id}`]: [503, {}],
      [`POST ${base}`]: [503, {}],
      [`PATCH /api/projects/${project.id}/task-sections/${woning.id}`]: [503, {}],
    }
    stubFetch(routes)
    const wrapper = await mountBoard('section')
    // The server is away: a reload would fail as well.
    routes[`GET ${base}`] = [503, {}]

    await wrapper.get('.task-card .title button').trigger('click')
    await wrapper.get('.task-card textarea').setValue('Lange toelichting')
    await wrapper.get('.task-card form').trigger('submit')
    await flushPromises()
    expect((wrapper.get('.task-card textarea').element as HTMLTextAreaElement).value).toBe('Lange toelichting')
    expect(wrapper.get('.task-card [role="alert"]').text()).toContain('Opslaan mislukt')

    await wrapper.get('.add-open').trigger('click')
    await wrapper.get('.add input').setValue('Switch')
    await wrapper.get('.add').trigger('submit')
    await flushPromises()
    expect((wrapper.get('.add input').element as HTMLInputElement).value).toBe('Switch')
    expect(wrapper.get('.add [role="alert"]').text()).toContain('Toevoegen mislukt')

    await wrapper.get('button[aria-label="Sectie Woning wijzigen"]').trigger('click')
    await wrapper.get('.rename input').setValue('Garage')
    await wrapper.get('.rename').trigger('submit')
    await flushPromises()
    expect((wrapper.get('.rename input').element as HTMLInputElement).value).toBe('Garage')
    expect(wrapper.get('.rename [role="alert"]').text()).toContain('Hernoemen mislukt')

    routes[`GET ${base}`] = [200, { data: [{ ...open, description: 'Lange toelichting' }], sections: [woning], reports: {} }]
    routes[`PATCH ${base}/${open.id}`] = [200, { data: { ...open, description: 'Lange toelichting' } }]
    await wrapper.get('.task-card form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('.task-card form').exists()).toBe(false)
  })

  it('shows the error above the board when only the section of a saved card failed', async () => {
    const open = task(1)
    const saved = { ...open, title: 'Nieuw' }
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: [open], sections: [woning], reports: {} }],
      [`PATCH ${base}/${open.id}`]: [200, { data: saved }],
      [`POST ${base}/${open.id}/move`]: [503, {}],
    }
    stubFetch(routes)
    const wrapper = await mountBoard('section')
    routes[`GET ${base}`] = [200, { data: [saved], sections: [woning], reports: {} }]
    await wrapper.get('.task-card .title button').trigger('click')
    await wrapper.get('.task-card input[type="text"]').setValue('Nieuw')
    await wrapper.findAll('.task-card select')[1]?.setValue(woning.id)
    await wrapper.get('.task-card form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('.task-card form').exists()).toBe(false)
    expect(wrapper.get('.task-card').text()).toContain('Nieuw')
    expect(wrapper.get('[role="alert"]').text()).toContain('Er ging iets mis')
  })

  it('shows the new status and who has to act after a status change (B-022)', async () => {
    const waiting = task(1, { status: 'waiting' })
    waiting.report_id = waiting.id
    const card = { id: waiting.id, code: 'TAK-0001', status: 'te testen', waiting_on: 'you', reporter: null, reported: false, mine: false, approved: false }
    const doing = { ...waiting, status: 'doing' as const }
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: [waiting], sections: [], reports: { [waiting.id]: card } }],
      [`PATCH ${base}/${waiting.id}`]: [200, { data: doing }],
    }
    stubFetch(routes)
    const wrapper = await mountBoard('status')
    expect(wrapper.get('.task-card').classes()).toContain('lit')
    routes[`GET ${base}`] = [200, { data: [doing], sections: [], reports: { [waiting.id]: { ...card, status: 'in bouw', waiting_on: null } } }]
    await wrapper.get('.task-card').trigger('dragstart')
    await wrapper.findAll('.column')[1]?.trigger('drop')
    await flushPromises()

    expect(wrapper.get('.task-card .pill').text()).toBe('in bouw')
    expect(wrapper.get('.task-card').classes()).not.toContain('lit')
  })

  it('drops a card on another status column or before a card in another section', async () => {
    const first = task(1)
    const second = task(2, { section_id: woning.id })
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: [first, second], sections: [woning], reports: {} }],
      [`PATCH ${base}/${first.id}`]: [200, { data: { ...first, status: 'doing' } }],
      [`POST ${base}/${first.id}/move`]: [200, { data: { ...first, section_id: woning.id } }],
    }
    const calls = stubFetch(routes)
    const wrapper = await mountBoard('status')
    routes[`GET ${base}`] = [200, { data: [{ ...first, status: 'doing' }, second], sections: [woning], reports: {} }]
    await wrapper.get(`[data-task-id="${first.id}"]`).trigger('dragstart')
    await wrapper.findAll('.column')[1]?.trigger('drop')
    await flushPromises()
    expect(calls).toContain(`PATCH ${base}/${first.id}`)
    expect(wrapper.findAll('.column')[1]?.text()).toContain('Taak 1')

    // Dropping on its own status column changes nothing.
    await wrapper.get(`[data-task-id="${first.id}"]`).trigger('dragstart')
    await wrapper.findAll('.column')[1]?.trigger('drop')
    await flushPromises()
    expect(calls.filter((c) => c === `PATCH ${base}/${first.id}`)).toHaveLength(1)

    await wrapper.findAll('.view-btn')[1]?.trigger('click')
    await wrapper.get(`[data-task-id="${first.id}"]`).trigger('dragstart')
    await wrapper.get(`[data-task-id="${second.id}"]`).trigger('drop')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/${first.id}/move`)
    expect(localStorage.getItem('takenbord-weergave')).toBe('section')
  })

  it('ignores dropping an issue task on Klaar or a closed one on an open column', async () => {
    const issue = task(1, { github_issue_number: 4 })
    const closed = task(2, { github_issue_number: 5, status: 'done', done: true, done_at: '2026-12-07T11:00:00Z' })
    const calls = stubFetch({ [`GET ${base}`]: [200, { data: [issue, closed], sections: [], reports: {} }] })
    const wrapper = await mountBoard('status')
    await wrapper.get(`[data-task-id="${issue.id}"]`).trigger('dragstart')
    await wrapper.findAll('.column')[3]?.trigger('drop')
    await wrapper.get(`[data-task-id="${closed.id}"]`).trigger('dragstart')
    await wrapper.findAll('.column')[0]?.trigger('drop')
    await flushPromises()
    expect(calls.some((c) => c.startsWith('PATCH'))).toBe(false)
  })

  it('shows a report as a card that opens the report and follows its status', async () => {
    const reportId = '0193a1c2-7d4e-7f00-8a00-000000000801'
    const card = task(1, { title: 'TAK-0002 · Knop werkt niet', report_id: reportId, status: 'waiting' })
    const calls = stubFetch({
      [`GET ${base}`]: [200, {
        data: [card],
        sections: [],
        reports: { [reportId]: { id: reportId, code: 'TAK-0002', status: 'vraag open', waiting_on: 'reporter', reporter: 'Compagnon', reported: true, mine: false } },
      }],
    })
    const wrapper = await mountBoard('status')

    const shown = wrapper.get(`[data-task-id="${card.id}"]`)
    expect(shown.get('.code').text()).toBe('TAK-0002')
    expect(shown.get('.pill').text()).toBe('vraag open')
    expect(shown.get('.waiting-on').text()).toBe('Wacht op Compagnon')
    expect(shown.get('.title').text()).toBe('Knop werkt niet')
    expect(shown.get('.title a').attributes('href')).toBe(`/projecten/${project.id}/melding/${reportId}`)
    expect(shown.find('input[type="checkbox"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Taken van een melder volgen hun gesprek')

    // Dropping it on another status column does nothing: the report decides.
    await shown.trigger('dragstart')
    await wrapper.findAll('.column')[1]?.trigger('drop')
    await flushPromises()
    expect(calls.some((c) => c.startsWith('PATCH'))).toBe(false)
  })

  it('filters the board with the chips: waiting for you, from reporters, done', async () => {
    const own = task(1, { title: 'Eigen taak', report_id: '0193a1c2-7d4e-7f00-8a00-000000000801' })
    const asked = task(2, { title: 'Gemelde vraag', report_id: '0193a1c2-7d4e-7f00-8a00-000000000802', status: 'waiting' })
    const finished = task(3, { title: 'Klaar werk', report_id: '0193a1c2-7d4e-7f00-8a00-000000000803', done: true, done_at: '2026-12-07T11:00:00Z' })
    const card = (id: string, code: string, extra: Record<string, unknown>) => ({ id, code, status: 'akkoord', waiting_on: null, reporter: null, reported: false, mine: false, ...extra })
    stubFetch({
      [`GET ${base}`]: [200, {
        data: [own, asked, finished],
        sections: [],
        reports: {
          [own.report_id ?? '']: card(own.id, 'TAK-0001', {}),
          [asked.report_id ?? '']: card(asked.id, 'TAK-0002', { status: 'vraag open', waiting_on: 'you', reporter: 'Jij', reported: true, mine: true }),
          [finished.report_id ?? '']: card(finished.id, 'TAK-0003', { status: 'klaar' }),
        },
      }],
    })
    const wrapper = await mountBoard('status')
    const titles = () => wrapper.findAll('.task-card .title').map((title) => title.text())
    const chip = (label: string) => wrapper.findAll('.chip').find((item) => item.text().startsWith(label))
    expect(titles()).toHaveLength(3)

    await chip('Wacht op jou')?.trigger('click')
    expect(titles()).toEqual(['Gemelde vraag'])
    await chip('Van melders')?.trigger('click')
    expect(titles()).toEqual(['Gemelde vraag'])
    await chip('Klaar')?.trigger('click')
    expect(titles()).toEqual(['Klaar werk'])
    await chip('Alles')?.trigger('click')
    expect(titles()).toHaveLength(3)
    expect(chip('Wacht op jou')?.get('.chip-count').text()).toBe('1')
  })

  it('reloads the cards when the opened report changed', async () => {
    const calls = stubFetch({ [`GET ${base}`]: [200, { data: [], sections: [], reports: {} }] })
    const wrapper = await mountBoard('status')
    await wrapper.setProps({ version: 1 })
    await flushPromises()
    expect(calls.filter((c) => c === `GET ${base}`)).toHaveLength(2)
  })

  it('shows a load error', async () => {
    stubFetch({ [`GET ${base}`]: [500, { message: 'Kapot' }] })
    const wrapper = await mountBoard()
    expect(wrapper.get('[role="alert"]').text()).toContain('Taken laden mislukt')
  })

  it('picks one column for the phone: Bezig when something is in progress, the new section after adding one', async () => {
    const created: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000799', name: 'Schuur', position: 1 }
    stubFetch({
      [`GET ${base}`]: [200, { data: [task(1), task(2, { status: 'doing' })], sections: [woning], reports: {} }],
      [`POST /api/projects/${project.id}/task-sections`]: [201, { data: created }],
    })
    const wrapper = await mountBoard('status')
    expect(wrapper.findAll('.pick').map((button) => button.text())).toEqual(['Te doen 1', 'Bezig 1', 'Wacht 0', 'Klaar 0'])
    expect(wrapper.findAll('.column.shown')).toHaveLength(1)
    expect(wrapper.get('.column.shown .column-title').text()).toBe('Bezig1')

    await wrapper.findAll('.pick')[0]?.trigger('click')
    expect(wrapper.get('.column.shown .column-title').text()).toBe('Te doen1')

    await wrapper.findAll('button').find((button) => button.text() === '+ Sectie')?.trigger('click')
    await wrapper.get('#sectie-nieuw').setValue('Schuur')
    await wrapper.get('.new-section').trigger('submit')
    await flushPromises()
    expect(wrapper.get('.column.shown').text()).toContain('Schuur')
  })

  it('shows the last five done cards in Klaar and folds the rest', async () => {
    const done = Array.from({ length: 7 }, (_, i) => task(i + 1, { done: true, done_at: '2026-12-07T11:00:00Z' }))
    stubFetch({ [`GET ${base}`]: [200, { data: done, sections: [], reports: {} }] })
    const wrapper = await mountBoard('status')
    const klaar = wrapper.findAll('.column')[3]
    expect(klaar?.findAll(':scope > .cards > .task-card')).toHaveLength(5)
    expect(klaar?.get('details summary').text()).toBe('2 eerder afgerond')
  })

  it('archives one done card, all done cards, and puts one back from the archive', async () => {
    const done = task(1, { done: true, done_at: '2026-12-07T11:00:00Z' })
    const other = task(2, { done: true, done_at: '2026-12-07T11:00:00Z' })
    const calls = stubFetch({
      [`GET ${base}`]: [200, { data: [done, other, task(3)], sections: [], reports: {} }],
      [`POST ${base}/${done.id}/archive`]: [200, { data: { ...done, archived_at: '2026-12-08T11:00:00Z' } }],
      [`POST ${base}/archive-done`]: [200, { data: { archived: 1 } }],
      [`GET ${base}/archive`]: [200, { data: [{ ...done, archived_at: '2026-12-08T11:00:00Z' }] }],
      [`DELETE ${base}/${done.id}/archive`]: [200, { data: done }],
    })
    const wrapper = await mountBoard('status')
    // Only done cards can be archived.
    expect(wrapper.findAll('.task-card .archive')).toHaveLength(2)

    await wrapper.get(`[aria-label="Archiveren: Taak 1"]`).trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/${done.id}/archive`)
    expect(wrapper.text()).not.toContain('Taak 1')

    const archiveAll = wrapper.findAll('.head-actions button').find((b) => b.text() === 'Afgeronde archiveren')
    await archiveAll?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/archive-done`)
    expect(wrapper.text()).toContain('1 taak gearchiveerd.')
    expect(wrapper.findAll('.task-card')).toHaveLength(1)

    const archive = wrapper.findAll('.head-actions button').find((b) => b.text() === 'Archief')
    await archive?.trigger('click')
    await flushPromises()
    expect(wrapper.get('.task-archive').text()).toContain('Taak 1')
    await wrapper.get('[aria-label="Terugzetten: Taak 1"]').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE ${base}/${done.id}/archive`)
    expect(wrapper.get('.task-archive').text()).toContain('Het archief is leeg.')
    expect(wrapper.emitted('changed')).toBeTruthy()
  })

  it('shows no archive buttons to a member', async () => {
    stubFetch({ [`GET ${base}`]: [200, { data: [task(1, { done: true, done_at: '2026-12-07T11:00:00Z' })], sections: [], reports: {} }] })
    const wrapper = await mountBoard('status', true)
    expect(wrapper.find('.task-card .archive').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Archief')
  })
})
