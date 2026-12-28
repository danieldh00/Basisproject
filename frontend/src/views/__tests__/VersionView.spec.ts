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

  it('says when the server itself still needs an update by hand', async () => {
    expect((await show({ ...base, stack_outdated: true })).text()).toContain('0003-repo-bijwerken.sh')
    expect((await show({ ...base, stack_outdated: false })).text()).not.toContain('0003-repo-bijwerken.sh')
    expect((await show(base)).text()).not.toContain('0003-repo-bijwerken.sh')
  })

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
  it('queues a fresh check and stops polling when the answer is newer', async () => {
    vi.useFakeTimers()
    const calls: string[] = []
    let gets = 0
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      const key = `${init?.method ?? 'GET'} ${input}`
      calls.push(key)
      if (key === 'POST /api/app/version/check') return Promise.resolve(new Response(JSON.stringify({ data: { queued: true } }), { status: 202 }))
      if (key !== 'GET /api/app/version') return Promise.resolve(new Response(JSON.stringify({ data: null }), { status: 404 }))
      const checkedAt = gets++ === 0 ? latest.checked_at : '2026-12-12T09:00:00+00:00'
      return Promise.resolve(new Response(JSON.stringify({ data: { ...base, latest: { ...latest, checked_at: checkedAt } } }), { status: 200 }))
    })
    const wrapper = mount(VersionView)
    await flushPromises()
    await wrapper.get('button.btn').trigger('click')
    await vi.advanceTimersByTimeAsync(2100)
    await flushPromises()
    vi.useRealTimers()
    expect(calls).toContain('POST /api/app/version/check')
    expect(gets).toBe(2)
    expect(wrapper.get('button.btn').text()).toBe('Controleer op nieuwe versie')
    expect(wrapper.text()).not.toContain('Geen nieuw antwoord')
  })
})
