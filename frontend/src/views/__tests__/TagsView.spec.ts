import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import TagPanel from '@/components/tags/TagPanel.vue'
import { resetTagsForTest } from '@/composables/useTags'

import TagsView from '../TagsView.vue'

const hobby = { id: '0193a1c2-7d4e-7f00-8e00-000000000001', name: 'hobby', color: 'green', project_count: 2, idea_count: 1 }

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/tags', name: 'tags', component: TagsView, children: [{ path: ':id', name: 'tag', component: TagPanel, props: true }] }],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

describe('TagsView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetTagsForTest()
    document.body.innerHTML = ''
  })

  it('lists the tags with their use, and an empty state', async () => {
    const { calls, wrapper } = await mountAt('/tags', { 'GET /api/tags': [200, { data: [hobby] }] })
    expect(calls).toEqual(['GET /api/tags'])
    expect(wrapper.get('.row').text()).toContain('hobby')
    expect(wrapper.get('.row').text()).toContain('2 projecten · 1 idee')

    vi.unstubAllGlobals()
    resetTagsForTest()
    const empty = await mountAt('/tags', { 'GET /api/tags': [200, { data: [] }] })
    expect(empty.wrapper.text()).toContain('Nog geen tags.')
  })

  it('renames and recolours a tag in the panel', async () => {
    const renamed = { ...hobby, name: 'vrije-tijd', color: 'purple' }
    const { calls, wrapper } = await mountAt(`/tags/${hobby.id}`, {
      'GET /api/tags': [200, { data: [hobby] }],
      [`PATCH /api/tags/${hobby.id}`]: [200, { data: renamed }],
    })
    expect(document.activeElement?.id).toBe('paneel-titel')

    await wrapper.get('#tag-name').setValue('Vrije tijd')
    await wrapper.get('input[value="purple"]').setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain(`PATCH /api/tags/${hobby.id}`)
    expect((wrapper.get('#tag-name').element as HTMLInputElement).value).toBe('vrije-tijd')
  })

  it('shows a name that is taken next to the field', async () => {
    const { wrapper } = await mountAt(`/tags/${hobby.id}`, {
      'GET /api/tags': [200, { data: [hobby] }],
      [`PATCH /api/tags/${hobby.id}`]: [422, { message: 'Ongeldig', errors: { name: ['Deze naam is al in gebruik.'] } }],
    })
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('#tag-name-hint').text()).toBe('Deze naam is al in gebruik.')
    expect(wrapper.get('#tag-name').attributes('aria-invalid')).toBe('true')
  })

  it('deletes a tag after confirming and goes back to the list', async () => {
    const { calls, router, wrapper } = await mountAt(`/tags/${hobby.id}`, {
      'GET /api/tags': [200, { data: [hobby] }],
      [`DELETE /api/tags/${hobby.id}`]: [204],
    })
    const button = (text: string) => wrapper.findAll('button').find((candidate) => candidate.text() === text)

    await button('Verwijderen')?.trigger('click')
    expect(wrapper.text()).toContain('De tag verdwijnt van alle projecten en ideeën.')
    await button('Ja, verwijderen')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`DELETE /api/tags/${hobby.id}`)
    expect(router.currentRoute.value.name).toBe('tags')
  })

  it('says when a tag does not exist', async () => {
    const { wrapper } = await mountAt('/tags/0193a1c2-7d4e-7f00-8e00-000000000099', { 'GET /api/tags': [200, { data: [hobby] }] })
    expect(wrapper.get('[role="alert"]').text()).toContain('bestaat niet')
  })
})
