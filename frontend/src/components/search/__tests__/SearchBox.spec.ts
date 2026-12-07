import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { searchDelayMs } from '@/composables/useSearch'

import SearchBox from '../SearchBox.vue'
import { makeResult, projectId } from './search-fixture'

const stub = { template: '<div />' }

async function mountBox(routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: stub },
      { path: '/projecten/:id', name: 'project', component: stub },
      { path: '/ideeen/:id', name: 'idea', component: stub },
      { path: '/zoeken', name: 'search', component: stub },
    ],
  })
  await router.push('/')
  const wrapper = mount(SearchBox, { global: { plugins: [router] }, attachTo: document.body })
  return { calls, router, wrapper }
}

async function type(wrapper: Awaited<ReturnType<typeof mountBox>>['wrapper'], text: string): Promise<void> {
  await wrapper.get('#global-search').trigger('focus')
  await wrapper.get('#global-search').setValue(text)
  await vi.advanceTimersByTimeAsync(searchDelayMs)
  await flushPromises()
}

describe('SearchBox', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('searches after a pause, shows results per kind and marks the term', async () => {
    const { calls, wrapper } = await mountBox({ 'GET /api/search?q=loop&limit=5': [200, { data: makeResult() }] })
    await type(wrapper, 'l')
    expect(calls).toEqual([])

    await type(wrapper, 'loop')

    expect(calls).toEqual(['GET /api/search?q=loop&limit=5'])
    expect(wrapper.get('#global-search').attributes('aria-expanded')).toBe('true')
    expect(wrapper.findAll('[role="group"] > p').map((title) => title.text())).toEqual(['Projecten', 'Taken', 'Ideeën'])
    expect(wrapper.get('mark').text()).toBe('Loop')
    expect(wrapper.get('[aria-live="polite"]').text()).toBe('3 resultaten.')
  })

  it('walks the results with the arrow keys and opens one with Enter', async () => {
    const { router, wrapper } = await mountBox({ 'GET /api/search?q=loop&limit=5': [200, { data: makeResult() }] })
    await type(wrapper, 'loop')
    const input = wrapper.get('#global-search')

    await input.trigger('keydown', { key: 'ArrowDown' })
    expect(input.attributes('aria-activedescendant')).toBe('global-search-option-0')
    expect(wrapper.get('#global-search-option-0').attributes('aria-selected')).toBe('true')

    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe(`/projecten/${projectId}`)
    expect((input.element as HTMLInputElement).value).toBe('')
  })

  it('opens the full result page on Enter without a choice', async () => {
    const { router, wrapper } = await mountBox({ 'GET /api/search?q=loop&limit=5': [200, { data: makeResult() }] })
    await type(wrapper, ' loop ')

    await wrapper.get('#global-search').trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('search')
    expect(router.currentRoute.value.query).toEqual({ q: 'loop' })
  })

  it('says when nothing is found or the search failed, and closes on Escape', async () => {
    const empty = { projects: { items: [], more: false }, tasks: { items: [], more: false }, ideas: { items: [], more: false } }
    const { wrapper } = await mountBox({ 'GET /api/search?q=niets&limit=5': [200, { data: empty }], 'GET /api/search?q=fout&limit=5': [500, {}] })
    await type(wrapper, 'niets')
    expect(wrapper.get('.empty').text()).toBe('Niets gevonden.')

    await type(wrapper, 'fout')
    expect(wrapper.get('[aria-live="polite"]').text()).toContain('Zoeken mislukt')

    await wrapper.get('#global-search').trigger('keydown', { key: 'Escape' })
    expect(wrapper.get('#global-search').attributes('aria-expanded')).toBe('false')
  })

  it('jumps to the field on "/" outside other fields', async () => {
    const { wrapper } = await mountBox({})
    window.dispatchEvent(new KeyboardEvent('keydown', { key: '/' }))
    expect(document.activeElement).toBe(wrapper.get('#global-search').element)
  })
})
