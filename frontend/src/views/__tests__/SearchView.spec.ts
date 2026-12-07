import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { makeResult } from '@/components/search/__tests__/search-fixture'
import { resetTagsForTest } from '@/composables/useTags'
import { searchDelayMs } from '@/composables/useSearch'

import SearchView from '../SearchView.vue'

const hobby = { id: '0193a1c2-7d4e-7f00-8e00-000000000001', name: 'hobby', color: 'green', project_count: 1, idea_count: 0 }

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch({ 'GET /api/tags': [200, { data: [hobby] }], ...routes })
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/zoeken', name: 'search', component: SearchView },
      { path: '/projecten/:id', name: 'project', component: stub },
      { path: '/ideeen/:id', name: 'idea', component: stub },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await vi.advanceTimersByTimeAsync(searchDelayMs)
  await flushPromises()
  return { calls, router, wrapper }
}

describe('SearchView', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    resetTagsForTest()
  })

  it('shows all results from the address, archived ones included', async () => {
    const { calls, wrapper } = await mountAt('/zoeken?q=loop', { 'GET /api/search?q=loop&archived=1&limit=50': [200, { data: makeResult() }] })

    expect(calls).toContain('GET /api/search?q=loop&archived=1&limit=50')
    expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual(['Projecten', 'Taken', 'Ideeën'])
    expect(wrapper.findAll('.hit')).toHaveLength(3)
    expect(wrapper.text()).toContain('Gearchiveerd')
    expect(wrapper.text()).toContain('Er zijn meer ideeën')
    expect(wrapper.get('[role="status"]').text()).toBe('3 resultaten.')
  })

  it('filters on a tag and keeps it in the address', async () => {
    const { calls, router, wrapper } = await mountAt('/zoeken?q=loop', {
      'GET /api/search?q=loop&archived=1&limit=50': [200, { data: makeResult() }],
      'GET /api/search?q=loop&tags%5B%5D=hobby&archived=1&limit=50': [200, { data: makeResult({ tasks: { items: [], more: false }, ideas: { items: [], more: false } }) }],
    })

    await wrapper.get('.tag-filter button.chip').trigger('click')
    await vi.advanceTimersByTimeAsync(searchDelayMs)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ q: 'loop', tag: ['hobby'] })
    expect(calls).toContain('GET /api/search?q=loop&tags%5B%5D=hobby&archived=1&limit=50')
    expect(wrapper.findAll('.hit')).toHaveLength(1)
  })

  it('asks for a longer term before searching', async () => {
    const { calls, wrapper } = await mountAt('/zoeken?q=l', {})
    expect(calls.filter((call) => call.startsWith('GET /api/search'))).toEqual([])
    expect(wrapper.get('[role="status"]').text()).toContain('Typ minstens 2 tekens')
  })
})
