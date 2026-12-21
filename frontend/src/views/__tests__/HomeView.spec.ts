import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { makeIdea } from '@/components/ideas/__tests__/idea-fixture'
import { makeProject } from '@/components/projects/__tests__/project-fixture'

import HomeView from '../HomeView.vue'

async function mountHome(routes: Routes) {
  stubFetch(routes)
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: HomeView },
      { path: '/projecten', name: 'projects', component: stub },
      { path: '/projecten/:id', name: 'project', component: stub },
      { path: '/ideeen', name: 'ideas', component: stub },
      { path: '/status', name: 'monitors', component: stub },
      { path: '/ideeen/:id', name: 'idea', component: stub },
    ],
  })
  await router.push('/')
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

const counts = { planned: 1, active: 9, on_hold: 0, done: 3 }

describe('HomeView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows every status figure and the active projects, with a pointer to the rest', async () => {
    const projects = [makeProject({ name: 'Eerste' }), makeProject({ name: 'Tweede' })]
    const wrapper = await mountHome({ 'GET /api/dashboard': [200, { data: { project_counts: counts, active_projects: projects, recent_ideas: [] } }] })

    expect(wrapper.findAll('dd').map((dd) => dd.text())).toEqual(['1', '9', '0', '3'])
    expect(wrapper.findAll('.cards li')).toHaveLength(2)
    expect(wrapper.text()).toContain('9 actieve projecten')
    expect(wrapper.text()).toContain('En nog 7 op')
  })

  it('shows an empty state without active projects', async () => {
    const wrapper = await mountHome({
      'GET /api/dashboard': [200, { data: { project_counts: { ...counts, active: 0 }, active_projects: [], recent_ideas: [] } }],
    })
    expect(wrapper.text()).toContain('Geen actieve projecten.')
    expect(wrapper.text()).not.toContain('En nog')
  })

  it('lists open ideas and puts a captured idea on top, keeping five', async () => {
    const ideas = [1, 2, 3, 4, 5].map((n) => makeIdea({ title: `Idee ${String(n)}` }))
    const created = makeIdea({ title: 'Vers idee' })
    const wrapper = await mountHome({
      'GET /api/dashboard': [200, { data: { project_counts: counts, active_projects: [], recent_ideas: ideas } }],
      'POST /api/ideas': [201, { data: created }],
    })
    expect(wrapper.findAll('.idea-list li')).toHaveLength(5)

    await wrapper.get('input[aria-label="Nieuw idee"]').setValue('Vers idee')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    const titles = wrapper.findAll('.idea-title').map((a) => a.text())
    expect(titles).toHaveLength(5)
    expect(titles[0]).toBe('Vers idee')
    expect(titles).not.toContain('Idee 5')
  })

  it('reports a failed load', async () => {
    const wrapper = await mountHome({ 'GET /api/dashboard': [500, { message: 'Server Error' }] })
    expect(wrapper.get('[role="alert"]').text()).toContain('Overzicht laden mislukt')
  })

  describe('status tile', () => {
    const monitor = {
      kind: 'http',
      project: null,
      state_since: null,
      last_checked_at: '2026-12-21T05:15:00Z',
      last_ok_at: null,
      last_error: null,
      last_latency_ms: 80,
      app_version: null,
      uptime_24h: 100,
      uptime_7d: 100,
      muted_until: null,
      ssl_expires_at: null,
    }
    const dashboard = { 'GET /api/dashboard': [200, { data: { project_counts: counts, active_projects: [], recent_ideas: [] } }] } as const

    it('says all is well when nothing needs attention', async () => {
      const wrapper = await mountHome({
        ...dashboard,
        'GET /api/monitors': [200, { data: [{ ...monitor, id: '11111111-1111-4111-8111-111111111111', name: 'Webshop', state: 'up' }] }],
      })
      expect(wrapper.get('.status-tile').text()).toContain('1 applicatie onder controle, geen aandachtspunten')
    })

    it('names the applications that are down or whose certificate expires soon', async () => {
      const soon = new Date(Date.now() + 5 * 86_400_000).toISOString().replace(/\.\d{3}Z$/, 'Z')
      const wrapper = await mountHome({
        ...dashboard,
        'GET /api/monitors': [
          200,
          {
            data: [
              { ...monitor, id: '11111111-1111-4111-8111-111111111111', name: 'Webshop', state: 'down' },
              { ...monitor, id: '33333333-3333-4333-8333-333333333333', name: 'Blog', state: 'up', ssl_expires_at: soon },
            ],
          },
        ],
      })
      const text = wrapper.get('.status-tile').text()
      expect(text).toContain('Webshop: niet bereikbaar')
      expect(text).toMatch(/Blog: certificaat verloopt over [45] dagen/)
    })

    it('shows no tile without monitors or when loading them fails', async () => {
      const none = await mountHome({ ...dashboard, 'GET /api/monitors': [200, { data: [] }] })
      expect(none.find('.status-tile').exists()).toBe(false)
      const failed = await mountHome({ ...dashboard, 'GET /api/monitors': [500, { message: 'Server Error' }] })
      expect(failed.find('.status-tile').exists()).toBe(false)
    })
  })
})
