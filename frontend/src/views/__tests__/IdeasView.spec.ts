import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { resetTagsForTest } from '@/composables/useTags'
import { stubFetch, type Routes } from '@/__tests__/fake-api'
import IdeaPanel from '@/components/ideas/IdeaPanel.vue'
import { makeIdea } from '@/components/ideas/__tests__/idea-fixture'

import IdeasView from '../IdeasView.vue'

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/tags', name: 'tags', component: { template: '<p>tags</p>' } },
      { path: '/ideeen', name: 'ideas', component: IdeasView, children: [{ path: ':id', name: 'idea', component: IdeaPanel, props: true }] },
      { path: '/projecten/:id', name: 'project', component: { template: '<p>project</p>' } },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((b) => b.text() === text)

describe('IdeasView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetTagsForTest()
    document.body.innerHTML = ''
  })

  it('shows an empty state and reports a failed load', async () => {
    const { wrapper } = await mountAt('/ideeen', { 'GET /api/ideas': [200, { data: [] }] })
    expect(wrapper.text()).toContain('Nog geen ideeën.')

    vi.unstubAllGlobals()
    const failed = await mountAt('/ideeen', { 'GET /api/ideas': [500, {}] })
    expect(failed.wrapper.get('[role="alert"]').text()).toContain('Ideeën laden mislukt')
  })

  it('captures an idea, puts it on top and keeps the field focused', async () => {
    const existing = makeIdea({ title: 'Bestaand' })
    const created = makeIdea({ title: 'Podcast beginnen' })
    const { calls, wrapper } = await mountAt('/ideeen', {
      'GET /api/ideas': [200, { data: [existing] }],
      'POST /api/ideas': [201, { data: created }],
    })
    await wrapper.get('#idea-capture').setValue('  Podcast beginnen ')
    await wrapper.get('form.capture').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/ideas')
    expect(wrapper.findAll('.idea')[0]?.text()).toContain('Podcast beginnen')
    expect((wrapper.get('#idea-capture').element as HTMLInputElement).value).toBe('')
    expect(document.activeElement?.id).toBe('idea-capture')
  })

  it('filters on status', async () => {
    const { wrapper } = await mountAt('/ideeen', {
      'GET /api/ideas': [200, { data: [makeIdea({ title: 'Nieuw idee' }), makeIdea({ title: 'Later', status: 'parked' })] }],
    })
    await button(wrapper, 'Geparkeerd')?.trigger('click')
    expect(wrapper.findAll('.idea')).toHaveLength(1)
    expect(wrapper.get('.idea').text()).toContain('Later')
    await button(wrapper, 'Omgezet')?.trigger('click')
    expect(wrapper.text()).toContain('Geen ideeën met dit filter.')
  })

  it('filters on tags and shows them on the rows', async () => {
    const werk = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa', name: 'werk', color: 'blue' as const }
    const { wrapper } = await mountAt('/ideeen', {
      'GET /api/ideas': [200, { data: [makeIdea({ title: 'Met tag', tags: [werk] }), makeIdea({ title: 'Zonder tag' })] }],
    })
    expect(wrapper.get('.idea .tag-list').text()).toBe('werk')

    await wrapper.get('.tag-filter button.chip').trigger('click')
    expect(wrapper.findAll('.idea')).toHaveLength(1)
    expect(wrapper.get('.idea').text()).toContain('Met tag')
  })

  it('opens an idea from the list without fetching it again, and edits it', async () => {
    const idea = makeIdea({ title: 'NAS off-site' })
    const { calls, router, wrapper } = await mountAt('/ideeen', {
      'GET /api/ideas': [200, { data: [idea] }],
      [`PATCH /api/ideas/${idea.id}`]: [200, { data: { ...idea, status: 'exploring' } }],
    })
    await router.push({ name: 'idea', params: { id: idea.id } })
    await flushPromises()
    expect(document.activeElement?.id).toBe('paneel-titel')
    expect(calls).toEqual(['GET /api/ideas', 'GET /api/tags'])

    await wrapper.get('#idea-status').setValue('exploring')
    await wrapper.get('form.idea-form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('.idea').text()).toContain('Uitwerken')
  })

  it('converts an idea and links to the new project', async () => {
    const idea = makeIdea({ title: 'Webshop' })
    const converted = {
      ...idea,
      status: 'converted' as const,
      project: { id: '0193a1c2-7d4e-7f00-8a00-000000000099', code: 'PRJ-0007', name: 'Webshop' },
      converted_at: '2026-12-06T12:00:00Z',
    }
    const { wrapper } = await mountAt(`/ideeen/${idea.id}`, {
      'GET /api/ideas': [200, { data: [idea] }],
      [`POST /api/ideas/${idea.id}/convert`]: [201, { data: converted }],
    })
    await button(wrapper, 'Omzetten naar project')?.trigger('click')
    await flushPromises()

    expect(wrapper.get('aside').text()).toContain('Omgezet naar project')
    expect(wrapper.get('.project-link').text()).toBe('PRJ-0007 Webshop')
    expect(wrapper.find('aside a[href="/projecten/0193a1c2-7d4e-7f00-8a00-000000000099"]').exists()).toBe(true)
    expect(wrapper.find('#idea-status').exists()).toBe(false)
    expect(wrapper.get('.idea').text()).toContain('Omgezet')
  })

  it('saves typed text before converting or archiving, and stops when that fails (B-019)', async () => {
    const idea = makeIdea({ title: 'Oud' })
    const saved = { ...idea, title: 'Nieuw' }
    const converted = { ...saved, status: 'converted' as const, project: { id: '0193a1c2-7d4e-7f00-8a00-000000000099', code: 'PRJ-0007', name: 'Nieuw' }, converted_at: '2026-12-06T12:00:00Z' }
    const routes: Routes = {
      'GET /api/ideas': [200, { data: [idea] }],
      [`PATCH /api/ideas/${idea.id}`]: [503, {}],
      [`POST /api/ideas/${idea.id}/convert`]: [201, { data: converted }],
    }
    const { calls, wrapper } = await mountAt(`/ideeen/${idea.id}`, routes)
    await wrapper.get('#idea-title').setValue('Nieuw')
    await button(wrapper, 'Omzetten naar project')?.trigger('click')
    await flushPromises()
    await button(wrapper, 'Archiveren')?.trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call.startsWith('POST'))).toEqual([])
    expect((wrapper.get('#idea-title').element as HTMLInputElement).value).toBe('Nieuw')
    expect(wrapper.get('.idea-form [role="alert"]').text()).toContain('Er ging iets mis')

    routes[`PATCH /api/ideas/${idea.id}`] = [200, { data: saved }]
    await button(wrapper, 'Omzetten naar project')?.trigger('click')
    await flushPromises()
    expect(calls.slice(-3)).toContain(`POST /api/ideas/${idea.id}/convert`)
    expect(wrapper.get('.project-link').text()).toBe('PRJ-0007 Nieuw')
  })

  it('reports a failed conversion', async () => {
    const idea = makeIdea()
    const { wrapper } = await mountAt(`/ideeen/${idea.id}`, {
      'GET /api/ideas': [200, { data: [idea] }],
      [`POST /api/ideas/${idea.id}/convert`]: [500, {}],
    })
    await button(wrapper, 'Omzetten naar project')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('aside [role="alert"]').text()).toContain('Omzetten mislukt')
  })

  it('shows the server state when the idea was converted elsewhere (409)', async () => {
    const idea = makeIdea()
    const elsewhere = {
      ...idea,
      status: 'converted' as const,
      project: { id: '0193a1c2-7d4e-7f00-8a00-000000000098', code: 'PRJ-0008', name: idea.title },
      converted_at: '2026-12-06T12:00:00Z',
    }
    const { wrapper } = await mountAt(`/ideeen/${idea.id}`, {
      'GET /api/ideas': [200, { data: [idea] }],
      [`GET /api/ideas/${idea.id}`]: [200, { data: elsewhere }],
      [`POST /api/ideas/${idea.id}/convert`]: [409, { message: 'x', code: 'already_converted' }],
    })
    await button(wrapper, 'Omzetten naar project')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('aside').text()).toContain('Omgezet naar project')
    expect(wrapper.get('.project-link').text()).toBe('PRJ-0008 ' + idea.title)
  })

  it('archives with undo and restores from the archive', async () => {
    const idea = makeIdea({ title: 'Verwarming' })
    const archived = { ...idea, archived_at: '2026-12-06T12:00:00Z' }
    const { router, wrapper } = await mountAt(`/ideeen/${idea.id}`, {
      'GET /api/ideas': [200, { data: [idea] }],
      'GET /api/ideas?archived=1': [200, { data: [archived] }],
      [`POST /api/ideas/${idea.id}/archive`]: [200, { data: archived }],
      [`DELETE /api/ideas/${idea.id}/archive`]: [200, { data: idea }],
    })
    await button(wrapper, 'Archiveren')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('ideas')
    expect(wrapper.get('[role="status"]').text()).toContain(`${idea.code} is gearchiveerd.`)
    expect(wrapper.find('.idea').exists()).toBe(false)

    await button(wrapper, 'Ongedaan maken')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('.idea').text()).toContain('Verwarming')

    await button(wrapper, 'Archief tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('.archive').text()).toContain('Verwarming')
  })

  it('fetches a linked archived idea and offers no convert or archive', async () => {
    const archived = makeIdea({ archived_at: '2026-12-06T10:00:00Z' })
    const { wrapper } = await mountAt(`/ideeen/${archived.id}`, {
      'GET /api/ideas': [200, { data: [] }],
      [`GET /api/ideas/${archived.id}`]: [200, { data: archived }],
    })
    expect(wrapper.text()).toContain('Dit idee is gearchiveerd.')
    expect(button(wrapper, 'Archiveren')).toBeUndefined()
    expect(button(wrapper, 'Omzetten naar project')).toBeUndefined()
  })
})
