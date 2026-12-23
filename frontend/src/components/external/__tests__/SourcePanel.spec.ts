import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

import SourcePanel from '../SourcePanel.vue'
import { makeSource, sourceId } from './source-fixture'

describe('SourcePanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('asks for the password when the server wants it for a token file, then saves again', async () => {
    const source = makeSource()
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', name: 'external-sources-manage', component: { template: '<i />' } }] })
    const save = `PATCH /api/external-sources/${sourceId}`
    const changes = { [`GET /api/external-sources/${sourceId}/changes`]: [200, { data: [] }] as [number, unknown] }
    stubFetch({ ...changes, [save]: [423, { message: 'Password confirmation required.' }] })
    const wrapper = mount(SourcePanel, { props: { sourceId, sources: [source] }, global: { plugins: [router] } })
    await flushPromises()

    await wrapper.get('#bron-adres').setValue('https://ander.example.test')
    await wrapper.get('form.source-form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('#confirm-password').exists()).toBe(true)
    expect(wrapper.emitted('saved')).toBeUndefined()

    const moved = makeSource({ base_url: 'https://ander.example.test' })
    const calls = stubFetch({ ...changes, 'POST /api/auth/user/confirm-password': [201, {}], [save]: [200, { data: moved }] })
    await wrapper.get('#confirm-password').setValue('wachtwoord')
    wrapper.get('#confirm-password').element.closest('form')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(calls).toContain(save)
    expect(wrapper.emitted('saved')).toEqual([[moved]])
    expect(wrapper.find('#confirm-password').exists()).toBe(false)
  })
})
