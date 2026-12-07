import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { makeChange, makeSource, sourceId } from '@/components/external/__tests__/source-fixture'
import SourcePanel from '@/components/external/SourcePanel.vue'

import SourcesView from '../SourcesView.vue'

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/bronnen', name: 'external-sources', component: SourcesView },
      {
        path: '/instellingen/bronnen',
        name: 'external-sources-manage',
        component: SourcesView,
        props: { manage: true },
        children: [
          { path: 'nieuw', name: 'external-source-new', component: SourcePanel },
          { path: ':sourceId', name: 'external-source', component: SourcePanel, props: true },
        ],
      },
      { path: '/bronnen/:sourceId/:collection', name: 'external-collection', component: { template: '<p>collectie</p>' } },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((b) => b.text() === text)

describe('SourcesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows an empty state and reports a failed load', async () => {
    const { wrapper } = await mountAt('/bronnen', { 'GET /api/external-sources': [200, { data: [] }] })
    expect(wrapper.text()).toContain('Nog geen bronnen.')
    vi.unstubAllGlobals()
    const failed = await mountAt('/bronnen', { 'GET /api/external-sources': [500, {}] })
    expect(failed.wrapper.get('[role="alert"]').text()).toContain('Bronnen laden mislukt')
  })

  it('lists every source with its status, error and collections', async () => {
    const other = makeSource({ id: '0193a1c2-7d4e-7f00-8a00-0000000000b2', name: 'Notities', sync_error: 'unreachable', last_sync_at: null, collections: [], open_changes: { pending: 1, conflict: 0, failed: 1 } })
    const { wrapper } = await mountAt('/bronnen', { 'GET /api/external-sources': [200, { data: [makeSource(), other] }] })
    const cards = wrapper.findAll('.source')
    expect(cards).toHaveLength(2)
    expect(cards[0]?.findAll('.collection').map((link) => link.text())).toEqual(['Boeken 2', 'Auteurs 1'])
    expect(cards[1]?.text()).toContain('niet bereikbaar')
    expect(cards[1]?.text()).toContain('2 open wijzigingen')
  })

  it('shows only the data in the main menu, with a link to the settings', async () => {
    const { wrapper } = await mountAt('/bronnen', { 'GET /api/external-sources': [200, { data: [makeSource()] }] })
    expect(wrapper.find('.settings').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Nieuwe bron')
    expect(wrapper.get('a.btn-secondary').attributes('href')).toBe('/instellingen/bronnen')
    expect(wrapper.findAll('.collection')).toHaveLength(2)
  })

  it('offers adding and setting up sources under Instellingen', async () => {
    const { wrapper } = await mountAt('/instellingen/bronnen', { 'GET /api/external-sources': [200, { data: [makeSource()] }] })
    expect(wrapper.get('.settings').attributes('href')).toBe(`/instellingen/bronnen/${sourceId}`)
    expect(wrapper.text()).toContain('Nieuwe bron')
  })

  it('adds a source and opens its settings', async () => {
    const created = makeSource({ collections: [], last_sync_at: null })
    const { calls, router, wrapper } = await mountAt('/instellingen/bronnen/nieuw', {
      'GET /api/external-sources': [200, { data: [] }],
      'POST /api/external-sources': [201, { data: created }],
      [`GET /api/external-sources/${sourceId}/changes`]: [200, { data: [] }],
    })
    expect(document.activeElement?.id).toBe('bron-titel')
    await wrapper.get('#bron-naam').setValue('Boeken')
    await wrapper.get('#bron-adres').setValue('https://boeken.example.test')
    await wrapper.get('#bron-geheim').setValue('boeken')
    await wrapper.get('form.source-form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/external-sources')
    expect(router.currentRoute.value.name).toBe('external-source')
    expect(wrapper.findAll('.source')).toHaveLength(1)
  })

  it('shows field errors from the server', async () => {
    const { wrapper } = await mountAt('/instellingen/bronnen/nieuw', {
      'GET /api/external-sources': [200, { data: [] }],
      'POST /api/external-sources': [422, { message: 'Ongeldig', errors: { base_url: ['Alleen https.'] } }],
    })
    await wrapper.get('form.source-form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('#bron-adres-error').text()).toBe('Alleen https.')
  })

  it('handles open changes and deletes a source after confirmation', async () => {
    const failed = makeChange({ status: 'failed', error: 'rejected', message: 'Titel bestaat al' })
    const { calls, router, wrapper } = await mountAt(`/instellingen/bronnen/${sourceId}`, {
      'GET /api/external-sources': [200, { data: [makeSource()] }],
      [`GET /api/external-sources/${sourceId}/changes`]: [200, { data: [failed] }],
      [`POST /api/external-sources/${sourceId}/changes/${failed.id}/retry`]: [202, { data: makeChange() }],
      [`DELETE /api/external-sources/${sourceId}`]: [204],
    })
    expect(wrapper.get('.changes').text()).toContain('Titel bestaat al')
    await button(wrapper, 'Opnieuw proberen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/external-sources/${sourceId}/changes/${failed.id}/retry`)

    await button(wrapper, 'Bron verwijderen')?.trigger('click')
    expect(calls).not.toContain(`DELETE /api/external-sources/${sourceId}`)
    await button(wrapper, 'Verwijderen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/external-sources/${sourceId}`)
    expect(router.currentRoute.value.name).toBe('external-sources-manage')
    expect(wrapper.text()).toContain('Nog geen bronnen.')
  })
})
