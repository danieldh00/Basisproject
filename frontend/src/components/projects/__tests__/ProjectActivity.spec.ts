import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { ActivitySummary } from '@/api/activity'
import { full, summary } from '@/api/__tests__/activity-fixture'

import ActivityBadges from '../ActivityBadges.vue'
import ProjectActivity from '../ProjectActivity.vue'

const projectId = summary.project_id
const url = `/api/projects/${projectId}/activity`

function mountPanel(issueSyncAt: string | null = null) {
  return mount(ProjectActivity, { props: { projectId, issueSyncAt }, global: { stubs: { RouterLink: RouterLinkStub } } })
}

describe('ProjectActivity', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('polls briefly after "Nu synchroniseren" until the activity fetch has run', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] })
    vi.setSystemTime(new Date('2026-12-07T12:00:05Z'))
    const calls = stubFetch({ [`GET ${url}`]: [200, { data: full }] })
    const wrapper = mountPanel('2026-12-07T12:00:00Z')
    await flushPromises()
    expect(calls).toHaveLength(1)

    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, release_tag: 'v0.4.0', attempted_at: '2026-12-07T12:00:03Z' } }] })
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(wrapper.text()).toContain('v0.4.0')
    expect(vi.getTimerCount()).toBe(0)
  })

  it('tells how many features Claude can read and warns when the snapshot is cut off', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: full }] })
    const ok = mountPanel()
    await flushPromises()
    expect(ok.text()).toContain('12 features in docs/features')
    expect(ok.text()).not.toContain('Onvolledig')

    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, repo_snapshot: { ...full.repo_snapshot, truncated: true, truncated_reason: 'features' } } }] })
    const cut = mountPanel()
    await flushPromises()
    expect(cut.text()).toContain('Onvolledig: er zijn meer featurebestanden dan de limiet.')

    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, repo_snapshot: null } }] })
    const none = mountPanel()
    await flushPromises()
    expect(none.text()).toContain('Nog niet gelezen')
  })

  it('does not poll without a recent sync', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] })
    vi.setSystemTime(new Date('2026-12-07T12:00:05Z'))
    stubFetch({ [`GET ${url}`]: [200, { data: full }] })
    mountPanel('2026-12-07T11:00:00Z')
    await flushPromises()
    expect(vi.getTimerCount()).toBe(0)
  })

  it('shows CI, live version, commits and pull requests and reports what it loaded', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: full }] })
    const wrapper = mountPanel()
    await flushPromises()

    expect(wrapper.text()).toContain('CI op master')
    expect(wrapper.text()).toContain('CI faalt')
    expect(wrapper.find('a[href="https://github.com/daniel/dashboard/releases/tag/v0.3.0"]').text()).toBe('v0.3.0')
    expect(wrapper.text()).toMatch(/release \d/)
    expect(wrapper.text()).toContain('4 commits erna')
    expect(wrapper.text()).toContain('Startscherm bouwen')
    expect(wrapper.text()).toContain('#12 Activiteit tonen')
    expect(wrapper.text()).toContain('concept')
    expect(wrapper.emitted('loaded')?.[0]?.[0]).toMatchObject({ project_id: projectId })
  })

  it('says when nothing was fetched yet', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: null }] })
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.text()).toContain('Nog niet opgehaald')
    expect(wrapper.emitted('loaded')).toBeUndefined()
  })

  it('shows only the error when the first fetch failed', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, error: 'unreachable', fetched_at: null, ci_state: null, release_tag: null, commits: [], pulls: [] } }] })
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.find('.form-error').exists()).toBe(true)
    expect(wrapper.text()).toContain('Nog niet opgehaald')
    expect(wrapper.text()).not.toContain('Geen release')
    expect(wrapper.text()).not.toContain('Geen commits')
  })

  it('marks parts without permission and points to Koppelingen', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, unavailable: ['ci', 'pulls'], ci_state: null, open_pulls: null, pulls: [] } }] })
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.text()).toContain('Geen toegang')
    expect(wrapper.findComponent(RouterLinkStub).props('to')).toEqual({ name: 'koppelingen' })
  })

  it('shows a fetch error and a load error', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, error: 'rate_limited' } }] })
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.text()).toContain('GitHub-limiet bereikt')

    stubFetch({ [`GET ${url}`]: [500, { message: 'stuk' }] })
    const failing = mountPanel()
    await flushPromises()
    expect(failing.find('.form-error').exists()).toBe(true)
  })

  it('shows no release when there is none', async () => {
    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, release_tag: null, release_url: null, release_at: null, commits_since_release: null, commits: [], pulls: [], open_pulls: 0 } }] })
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.text()).toContain('Geen release of versie gevonden')
    expect(wrapper.text()).toContain('Geen commits')
    expect(wrapper.text()).toContain('Geen open pull requests')
  })
})

describe('ActivityBadges', () => {
  const base = summary as ActivitySummary

  it('shows CI, open pull requests and the live version on one line', () => {
    const wrapper = mount(ActivityBadges, { props: { activity: base } })
    expect(wrapper.text()).toContain('CI faalt')
    expect(wrapper.text()).toContain("2 open PR's")
    expect(wrapper.text()).toContain('live v0.3.0 + 4')
  })

  it('leaves out what is unknown or zero', () => {
    const wrapper = mount(ActivityBadges, { props: { activity: { ...base, ci_state: 'none', open_pulls: 1, release_tag: null } } })
    expect(wrapper.text()).toBe('1 open PR')
  })

  it('shows a full page of pull requests as 100+', () => {
    const wrapper = mount(ActivityBadges, { props: { activity: { ...base, open_pulls: 100 } } })
    expect(wrapper.text()).toContain("100+ open PR's")
  })

  it('calls a version from a manifest file a version, not a release', async () => {
    const fileUrl = 'https://github.com/daniel/dashboard/blob/master/releases/package.json'
    stubFetch({ [`GET ${url}`]: [200, { data: { ...full, release_tag: '1.54.5', release_url: fileUrl, commits_since_release: 0 } }] })
    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.get('a.version').attributes('href')).toBe(fileUrl)
    expect(wrapper.text()).toContain('1.54.5')
    expect(wrapper.text()).toMatch(/versie \d/)
    expect(wrapper.text()).not.toMatch(/release \d/)
  })
})
