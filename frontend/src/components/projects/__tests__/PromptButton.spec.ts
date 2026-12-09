import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import type { Task } from '@/api/tasks'

import PromptButton from '../PromptButton.vue'
import { makeProject } from './project-fixture'

const project = makeProject({ name: 'Dashboard' })

const issueTask: Task = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000101',
  section_id: null,
  title: 'Taak 1',
  description: null,
  status: 'todo',
  done: false,
  done_at: null,
  position: 1,
  github_issue_number: 3,
  report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null,
  created_at: '2026-12-06T10:00:00Z',
  updated_at: '2026-12-06T10:00:00Z',
}

describe('PromptButton', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    Reflect.deleteProperty(document, 'execCommand')
  })

  it('shows and copies the prompt, and falls back to the selected field when the clipboard refuses', async () => {
    const writeText = vi.fn(() => Promise.resolve())
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const execCommand = vi.fn(() => false)
    Object.defineProperty(document, 'execCommand', { value: execCommand, configurable: true })
    const wrapper = mount(PromptButton, { props: { project, tasks: [issueTask], sections: [] }, attachTo: document.body })

    const generate = (): Promise<void> | undefined => wrapper.findAll('button').find((b) => b.text() === 'Prompt genereren')?.trigger('click')
    const clicked = generate()
    // Safari only allows the write inside the click itself, so it starts before any await.
    expect(writeText).toHaveBeenCalledTimes(1)
    await clicked
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(expect.stringContaining('- [ ] Taak 1 (#3)'))
    expect(wrapper.get('[role="status"]').text()).toBe('Prompt gekopieerd naar het klembord.')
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
    expect(document.activeElement).toBe(wrapper.get('textarea').element)
    expect(wrapper.get('[role="status"]').text()).toContain('Kopiëren lukte niet')

    await wrapper.findAll('button').find((b) => b.text() === 'Opnieuw kopiëren')?.trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find((b) => b.text() === 'Sluiten')?.trigger('click')
    expect(wrapper.find('textarea').exists()).toBe(false)
    wrapper.unmount()
  })

  it('falls back to the selected field right away without a Clipboard API (insecure context)', async () => {
    vi.stubGlobal('navigator', {})
    const execCommand = vi.fn(() => true)
    Object.defineProperty(document, 'execCommand', { value: execCommand, configurable: true })
    const wrapper = mount(PromptButton, { props: { project, tasks: [] }, attachTo: document.body })
    await wrapper.findAll('button').find((b) => b.text() === 'Prompt genereren')?.trigger('click')
    await flushPromises()
    expect(execCommand).toHaveBeenCalledWith('copy')
    expect(wrapper.get('[role="status"]').text()).toBe('Prompt gekopieerd naar het klembord.')
    wrapper.unmount()
  })

  it('still generates a prompt without a task list, and is disabled while loading', async () => {
    const writeText = vi.fn(() => Promise.resolve())
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const loading = mount(PromptButton, { props: { project, tasks: null, loading: true } })
    expect(loading.get('button').attributes('disabled')).toBeDefined()

    const wrapper = mount(PromptButton, { props: { project, tasks: null } })
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(expect.stringContaining('takenlijst kon niet geladen worden'))
  })
})
