import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Project } from '@/api/projects'

import GithubSyncStatus from '../GithubSyncStatus.vue'

import { makeProject } from './project-fixture'

/** A project with a linked repository, as the component requires. */
function linked(overrides: Partial<Project> = {}): Project & { github_repo: string } {
  return { ...makeProject(overrides), github_repo: 'eigenaar/voorbeeld' }
}

describe('GithubSyncStatus', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('shows the repository, the last sync and a sync error', () => {
    const wrapper = mount(GithubSyncStatus, {
      props: { project: linked({ github_synced_at: '2026-12-07T12:00:00Z', github_sync_error: 'rate_limited' }) },
    })
    expect(wrapper.find('a').attributes('href')).toBe('https://github.com/eigenaar/voorbeeld/issues')
    expect(wrapper.text()).toContain('bijgewerkt')
    expect(wrapper.text()).toContain('GitHub-limiet bereikt')
  })

  it('says when it has not synced yet', () => {
    const wrapper = mount(GithubSyncStatus, { props: { project: linked() } })
    expect(wrapper.text()).toContain('nog niet gesynchroniseerd')
  })

  it('polls after "Nu synchroniseren" until the last attempt changes and then emits synced', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const project = linked()
    const after = { ...project, github_sync_attempted_at: '2026-12-07T12:00:03Z' }
    stubFetch({
      [`POST /api/projects/${project.id}/github-sync`]: [202, { data: project }],
      [`GET /api/projects/${project.id}`]: [200, { data: after }],
    })
    const wrapper = mount(GithubSyncStatus, { props: { project } })
    await wrapper.find('button').trigger('click')
    expect(wrapper.find('button').text()).toBe('Bezig met synchroniseren…')
    await wrapper.find('button').trigger('click')
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.emitted('synced')).toHaveLength(1)
    expect(wrapper.find('button').text()).toBe('Nu synchroniseren')
  })

  it('stops polling after about 30 seconds with a message', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const project = linked()
    stubFetch({
      [`POST /api/projects/${project.id}/github-sync`]: [202, { data: project }],
      [`GET /api/projects/${project.id}`]: [200, { data: project }],
    })
    const wrapper = mount(GithubSyncStatus, { props: { project } })
    await wrapper.find('button').trigger('click')
    await vi.advanceTimersByTimeAsync(30000)
    await flushPromises()
    expect(wrapper.emitted('synced')).toBeUndefined()
    expect(wrapper.find('[role="alert"]').text()).toContain('De synchronisatie loopt nog')
  })

  it('stops polling when the panel closes', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const project = linked()
    const calls = stubFetch({ [`POST /api/projects/${project.id}/github-sync`]: [202, { data: project }] })
    const wrapper = mount(GithubSyncStatus, { props: { project } })
    await wrapper.find('button').trigger('click')
    await flushPromises()
    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(2000)
    expect(calls).toEqual([`POST /api/projects/${project.id}/github-sync`])
  })

  it('shows an API error', async () => {
    const project = linked()
    stubFetch({ [`POST /api/projects/${project.id}/github-sync`]: [429, { message: 'Te veel' }] })
    const wrapper = mount(GithubSyncStatus, { props: { project } })
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').text()).toContain('Synchroniseren mislukt')
  })
})
