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
})
