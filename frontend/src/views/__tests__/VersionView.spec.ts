import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import VersionView from '../VersionView.vue'

const sha = 'abcdef0123456789abcdef0123456789abcdef01'
const latest = {
  release: { tag: 'v1.4.0', url: 'https://github.com/o/r/releases/tag/v1.4.0', at: '2026-12-09T10:00:00+00:00' },
  head: { sha, url: `https://github.com/o/r/commit/${sha}`, at: '2026-12-10T10:00:00+00:00' },
  checked_at: '2026-12-10T12:00:00+00:00',
  error: null,
}
const base = { installed: '1.3.9', commit: null, channel: 'release', mcp: '1.8.0', latest, update_available: true }

async function show(data: object) {
  stubFetch({ 'GET /api/app/version': [200, { data }] })
  const wrapper = mount(VersionView)
  await flushPromises()
  return wrapper
}

describe('VersionView', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('shows installed, latest and MCP version with an update notice', async () => {
    const wrapper = await show(base)
    expect(wrapper.get('.status').text()).toContain('Update beschikbaar')
    expect(wrapper.text()).toContain('1.3.9')
    expect(wrapper.text()).toContain('1.8.0')
    expect(wrapper.get('a').text()).toBe('v1.4.0')
    expect(wrapper.text()).toContain('v1.3.9')
  })

  it('compares a master build with the head commit', async () => {
    const wrapper = await show({ ...base, installed: '0.0.0-abcdef012345', commit: 'abcdef012345', channel: 'master', update_available: false })
    expect(wrapper.get('.status').text()).toContain('nieuwste versie')
    expect(wrapper.text()).toContain('ontwikkelbuild (commit abcdef012345)')
    expect(wrapper.get('a').text()).toBe('commit abcdef012345')
  })

  it('says so when nothing was checked yet, and reports a failed check', async () => {
    const none = await show({ ...base, latest: null, update_available: null })
    expect(none.get('.status').text()).toContain('nog niet opgehaald')
    expect(none.text()).toContain('Onbekend')

    vi.unstubAllGlobals()
    const failed = await show({ ...base, latest: { ...latest, error: 'unreachable' } })
    expect(failed.get('[role="alert"]').text()).toContain('GitHub is niet bereikbaar')
  })

  it('reports a failed load', async () => {
    stubFetch({ 'GET /api/app/version': [500, {}] })
    const wrapper = mount(VersionView)
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('Versie laden mislukt')
  })
})
