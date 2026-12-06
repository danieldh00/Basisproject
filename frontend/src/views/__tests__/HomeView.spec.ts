import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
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
    const wrapper = await mountHome({ 'GET /api/dashboard': [200, { data: { project_counts: counts, active_projects: projects } }] })

    expect(wrapper.findAll('dd').map((dd) => dd.text())).toEqual(['1', '9', '0', '3'])
    expect(wrapper.findAll('.cards li')).toHaveLength(2)
    expect(wrapper.text()).toContain('9 actieve projecten')
    expect(wrapper.text()).toContain('En nog 7 op')
  })

  it('shows an empty state without active projects', async () => {
    const wrapper = await mountHome({
      'GET /api/dashboard': [200, { data: { project_counts: { ...counts, active: 0 }, active_projects: [] } }],
    })
    expect(wrapper.text()).toContain('Geen actieve projecten.')
    expect(wrapper.text()).not.toContain('En nog')
  })

  it('reports a failed load', async () => {
    const wrapper = await mountHome({ 'GET /api/dashboard': [500, { message: 'Server Error' }] })
    expect(wrapper.get('[role="alert"]').text()).toContain('Overzicht laden mislukt')
  })
})
