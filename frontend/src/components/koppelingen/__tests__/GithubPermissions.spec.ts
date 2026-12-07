import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { GithubAppStatus } from '@/api/github'

import GithubPermissions from '../GithubPermissions.vue'

type Installation = NonNullable<GithubAppStatus['installation']>

const installation: Installation = {
  account: 'eigenaar',
  url: 'https://github.com/settings/installations/42',
  installed_at: '2026-12-07T10:05:00Z',
  permissions_checked_at: '2026-12-07T10:06:00Z',
  missing_permissions: [{ name: 'pull_requests', purpose: 'open pull requests' }],
  permissions_url: 'https://github.com/settings/apps/dashboard-a1b2c3/permissions',
}

function status(overrides: Partial<Installation>): GithubAppStatus {
  return { app: null, installation: { ...installation, ...overrides }, pending: null, error: null }
}

describe('GithubPermissions', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('shows nothing when no permission is missing', () => {
    const wrapper = mount(GithubPermissions, { props: { installation: { ...installation, missing_permissions: [] } } })
    expect(wrapper.html()).toBe('<!--v-if-->')
  })

  it('offers the check while the permissions were never checked', () => {
    const wrapper = mount(GithubPermissions, {
      props: { installation: { ...installation, missing_permissions: [], permissions_checked_at: null } },
    })
    expect(wrapper.text()).toContain('nog niet gecontroleerd')
    expect(wrapper.find('button').text()).toBe('Opnieuw controleren')
    expect(wrapper.find('ol').exists()).toBe(false)
  })

  it('links both steps on GitHub', () => {
    const wrapper = mount(GithubPermissions, { props: { installation } })
    expect(wrapper.text()).toContain('open pull requests')
    expect(wrapper.find(`a[href="${installation.permissions_url}"]`).exists()).toBe(true)
    expect(wrapper.find(`a[href="${installation.url ?? ''}"]`).exists()).toBe(true)
  })

  it('rechecks until the queue recorded the permissions', async () => {
    vi.useFakeTimers()
    const calls = stubFetch({
      'POST /api/github/app/permissions': [202, { data: status({}) }],
      'GET /api/github/app': [200, { data: status({ permissions_checked_at: '2026-12-07T11:00:00Z', missing_permissions: [] }) }],
    })
    const wrapper = mount(GithubPermissions, { props: { installation } })
    await wrapper.find('button').trigger('click')
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()

    expect(calls).toEqual(['POST /api/github/app/permissions', 'GET /api/github/app'])
    expect(wrapper.emitted('changed')?.[0]?.[0]).toMatchObject({ installation: { missing_permissions: [] } })
  })

  it('says so when GitHub still refuses after the check', async () => {
    vi.useFakeTimers()
    stubFetch({
      'POST /api/github/app/permissions': [202, { data: status({}) }],
      'GET /api/github/app': [200, { data: status({ permissions_checked_at: '2026-12-07T11:00:00Z' }) }],
    })
    const wrapper = mount(GithubPermissions, { props: { installation } })
    await wrapper.find('button').trigger('click')
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.text()).toContain('GitHub geeft deze rechten nog niet')
  })

  it('stays neutral when the queue recorded no new check in time', async () => {
    vi.useFakeTimers()
    stubFetch({
      'POST /api/github/app/permissions': [202, { data: status({}) }],
      'GET /api/github/app': [200, { data: status({}) }],
    })
    const wrapper = mount(GithubPermissions, { props: { installation } })
    await wrapper.find('button').trigger('click')
    await vi.advanceTimersByTimeAsync(30_000)
    await flushPromises()
    expect(wrapper.text()).toContain('Nog geen nieuwe controle ontvangen')
    expect(wrapper.text()).not.toContain('GitHub geeft deze rechten nog niet')
  })
})
