import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Task } from '@/api/tasks'

import ProjectTasks from '../ProjectTasks.vue'
import { makeProject } from './project-fixture'

const project = makeProject({ name: 'Dashboard' })
const projectId = project.id
const base = `/api/projects/${projectId}/tasks`

function makeTask(n: number, overrides: Partial<Task> = {}): Task {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000001${String(n).padStart(2, '0')}`,
    title: `Taak ${String(n)}`,
    done: false,
    done_at: null,
    position: n,
    github_issue_number: null,
    created_at: '2026-12-06T10:00:00Z',
    updated_at: '2026-12-06T10:00:00Z',
    ...overrides,
  }
}

describe('ProjectTasks', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    Reflect.deleteProperty(document, 'execCommand')
  })

  it('lists open tasks before done ones and shows the count and issue numbers', async () => {
    const done = makeTask(1, { done: true, done_at: '2026-12-06T11:00:00Z' })
    const open = makeTask(2, { github_issue_number: 7 })
    stubFetch({ [`GET ${base}`]: [200, { data: [done, open] }] })
    const wrapper = mount(ProjectTasks, { props: { project } })
    await flushPromises()

    expect(wrapper.findAll('li label').map((l) => l.text())).toEqual(['Taak 2', 'Taak 1'])
    expect(wrapper.text()).toContain('1/2 afgerond')
    expect(wrapper.get('.issue').text()).toBe('#7')
  })

  it('adds a task with Enter, clears the input and reports the change', async () => {
    const created = makeTask(3, { title: 'Nieuwe taak' })
    const calls = stubFetch({ [`GET ${base}`]: [200, { data: [] }], [`POST ${base}`]: [201, { data: created }] })
    const wrapper = mount(ProjectTasks, { props: { project } })
    await flushPromises()
    expect(wrapper.text()).toContain('Nog geen taken.')

    await wrapper.get('#task-new').setValue('  Nieuwe taak ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain(`POST ${base}`)
    expect(wrapper.get('li label').text()).toBe('Nieuwe taak')
    expect((wrapper.get('#task-new').element as HTMLInputElement).value).toBe('')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('ticks off and deletes a task', async () => {
    const task = makeTask(1)
    stubFetch({
      [`GET ${base}`]: [200, { data: [task] }],
      [`PATCH ${base}/${task.id}`]: [200, { data: { ...task, done: true, done_at: '2026-12-06T11:00:00Z' } }],
      [`DELETE ${base}/${task.id}`]: [204],
    })
    const wrapper = mount(ProjectTasks, { props: { project } })
    await flushPromises()

    await wrapper.get('input[type="checkbox"]').trigger('change')
    await flushPromises()
    expect(wrapper.get('li').classes()).toContain('done')

    await wrapper.get('button[aria-label="Taak verwijderen: Taak 1"]').trigger('click')
    await flushPromises()
    expect(wrapper.findAll('li')).toHaveLength(0)
    expect(wrapper.emitted('changed')).toHaveLength(2)
  })

  it('reports failures of loading, adding and ticking off', async () => {
    const task = makeTask(1)
    stubFetch({
      [`GET ${base}`]: [200, { data: [task] }],
      [`POST ${base}`]: [422, { message: 'invalid', errors: { title: ['Maximaal 500 taken.'] } }],
      [`PATCH ${base}/${task.id}`]: [500, {}],
    })
    const wrapper = mount(ProjectTasks, { props: { project } })
    await flushPromises()

    await wrapper.get('#task-new').setValue('Eén te veel')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('#task-new-error').text()).toBe('Maximaal 500 taken.')

    await wrapper.get('input[type="checkbox"]').trigger('change')
    await flushPromises()
    const alerts = wrapper.findAll('[role="alert"]')
    expect(alerts[alerts.length - 1]?.text()).toContain('Er ging iets mis')
    expect(wrapper.emitted('changed')).toBeUndefined()

    vi.unstubAllGlobals()
    stubFetch({ [`GET ${base}`]: [500, {}] })
    const failed = mount(ProjectTasks, { props: { project } })
    await flushPromises()
    expect(failed.get('[role="alert"]').text()).toContain('Taken laden mislukt')
  })

  it('shows and copies the prompt, and falls back to the selected field when the clipboard refuses', async () => {
    const writeText = vi.fn(() => Promise.resolve())
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const execCommand = vi.fn(() => false)
    Object.defineProperty(document, 'execCommand', { value: execCommand, configurable: true })
    stubFetch({ [`GET ${base}`]: [200, { data: [makeTask(1, { github_issue_number: 3 })] }] })
    const wrapper = mount(ProjectTasks, { props: { project }, attachTo: document.body })
    await flushPromises()

    const generate = (): Promise<void> | undefined => wrapper.findAll('button').find((b) => b.text() === 'Prompt genereren')?.trigger('click')
    const clicked = generate()
    // Safari only allows the write inside the click itself, so it starts before any await.
    expect(writeText).toHaveBeenCalledTimes(1)
    await clicked
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(expect.stringContaining('- [ ] Taak 1 (#3)'))
    expect(wrapper.get('[role="status"]').text()).toBe('Prompt gekopieerd naar het klembord.')
    // The prompt is always visible, so the click visibly did something.
    expect(wrapper.get('textarea').element.value).toContain(`# ${project.code}: Dashboard`)

    // Clipboard API refused: the selected field is copied with execCommand.
    writeText.mockImplementation(() => Promise.reject(new Error('denied')))
    execCommand.mockReturnValue(true)
    await generate()
    await flushPromises()
    expect(execCommand).toHaveBeenCalledWith('copy')
    expect(wrapper.get('[role="status"]').text()).toBe('Prompt gekopieerd naar het klembord.')

    // Both refused: the text stays selected for copying by hand.
    execCommand.mockReturnValue(false)
    await generate()
    await flushPromises()
    const manual = wrapper.get('textarea').element
    expect(document.activeElement).toBe(manual)
    expect(wrapper.get('[role="status"]').text()).toContain('Kopiëren lukte niet')

    await wrapper.findAll('button').find((b) => b.text() === 'Sluiten')?.trigger('click')
    expect(wrapper.find('textarea').exists()).toBe(false)
    wrapper.unmount()
  })

  it('falls back to the selected field right away without a Clipboard API (insecure context)', async () => {
    vi.stubGlobal('navigator', {})
    const execCommand = vi.fn(() => true)
    Object.defineProperty(document, 'execCommand', { value: execCommand, configurable: true })
    stubFetch({ [`GET ${base}`]: [200, { data: [] }] })
    const wrapper = mount(ProjectTasks, { props: { project }, attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((b) => b.text() === 'Prompt genereren')?.trigger('click')
    await flushPromises()
    expect(execCommand).toHaveBeenCalledWith('copy')
    expect(wrapper.get('[role="status"]').text()).toBe('Prompt gekopieerd naar het klembord.')
    wrapper.unmount()
  })

  it('still generates a prompt when the tasks failed to load', async () => {
    const writeText = vi.fn(() => Promise.resolve())
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    stubFetch({ [`GET ${base}`]: [500, { message: 'kapot' }] })
    const wrapper = mount(ProjectTasks, { props: { project } })
    await flushPromises()
    const button = wrapper.findAll('button').find((b) => b.text() === 'Prompt genereren')
    expect(button?.attributes('disabled')).toBeUndefined()
    await button?.trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(expect.stringContaining('takenlijst kon niet geladen worden'))
    expect(writeText).not.toHaveBeenCalledWith(expect.stringContaining('## Open taken'))
  })

  it('shows issue tasks read-only with a link, and syncs on request', async () => {
    vi.useFakeTimers()
    const linked = makeProject({ name: 'Dashboard', github_repo: 'daniel/dashboard', github_synced_at: '2026-12-06T11:00:00Z' })
    const issueTask = makeTask(1, { github_issue_number: 9 })
    const synced = { ...linked, github_synced_at: '2026-12-06T11:05:00Z', github_sync_attempted_at: '2026-12-06T11:05:00Z' }
    const calls = stubFetch({
      [`GET /api/projects/${linked.id}/tasks`]: [200, { data: [issueTask] }],
      [`POST /api/projects/${linked.id}/github-sync`]: [202, { data: linked }],
      [`GET /api/projects/${linked.id}`]: [200, { data: synced }],
    })
    const wrapper = mount(ProjectTasks, { props: { project: linked } })
    await flushPromises()

    expect(wrapper.get('input[type="checkbox"]').attributes('disabled')).toBeDefined()
    expect(wrapper.get('a.issue').attributes('href')).toBe('https://github.com/daniel/dashboard/issues/9')
    expect(wrapper.find('button[aria-label^="Taak verwijderen"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Taken met een #nummer volgen GitHub')
    expect(wrapper.text()).toContain('bijgewerkt')

    await wrapper.findAll('button').find((b) => b.text() === 'Nu synchroniseren')?.trigger('click')
    await flushPromises()
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    expect(calls.filter((c) => c === `GET /api/projects/${linked.id}/tasks`)).toHaveLength(2)
    expect(wrapper.emitted('changed')).toHaveLength(1)
    vi.useRealTimers()
  })

  it('shows the sync error and a failed manual sync', async () => {
    const linked = makeProject({ github_repo: 'daniel/dashboard', github_sync_error: 'not_found' })
    stubFetch({
      [`GET /api/projects/${linked.id}/tasks`]: [200, { data: [] }],
      [`POST /api/projects/${linked.id}/github-sync`]: [429, { message: 'Too many' }],
    })
    const wrapper = mount(ProjectTasks, { props: { project: linked } })
    await flushPromises()
    expect(wrapper.text()).toContain('Repository niet gevonden')

    await wrapper.findAll('button').find((b) => b.text() === 'Nu synchroniseren')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('.github [role="alert"]').text()).toContain('Synchroniseren mislukt')
  })

  it('stops waiting when a sync fails with the same error as before', async () => {
    vi.useFakeTimers()
    const linked = makeProject({ github_repo: 'daniel/dashboard', github_sync_error: 'no_token', github_sync_attempted_at: '2026-12-06T11:00:00Z' })
    const calls = stubFetch({
      [`GET /api/projects/${linked.id}/tasks`]: [200, { data: [] }],
      [`POST /api/projects/${linked.id}/github-sync`]: [202, { data: linked }],
      [`GET /api/projects/${linked.id}`]: [200, { data: { ...linked, github_sync_attempted_at: '2026-12-06T11:05:00Z' } }],
    })
    const wrapper = mount(ProjectTasks, { props: { project: linked } })
    await flushPromises()

    await wrapper.findAll('button').find((b) => b.text() === 'Nu synchroniseren')?.trigger('click')
    await flushPromises()
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    expect(calls.filter((c) => c === `GET /api/projects/${linked.id}`)).toHaveLength(1)
    expect(wrapper.emitted('changed')).toHaveLength(1)
    expect(wrapper.text()).not.toContain('loopt nog')
    vi.useRealTimers()
  })

  it('stops polling when the panel closes', async () => {
    vi.useFakeTimers()
    const linked = makeProject({ github_repo: 'daniel/dashboard' })
    const calls = stubFetch({
      [`GET /api/projects/${linked.id}/tasks`]: [200, { data: [] }],
      [`POST /api/projects/${linked.id}/github-sync`]: [202, { data: linked }],
      [`GET /api/projects/${linked.id}`]: [200, { data: linked }],
    })
    const wrapper = mount(ProjectTasks, { props: { project: linked } })
    await flushPromises()
    await wrapper.findAll('button').find((b) => b.text() === 'Nu synchroniseren')?.trigger('click')
    await flushPromises()
    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(10_000)

    expect(calls.filter((c) => c === `GET /api/projects/${linked.id}`)).toHaveLength(0)
    vi.useRealTimers()
  })
})
