import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'
import type { User } from '@/api/users'

import UserPanel from '../UserPanel.vue'

const project = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000a1',
  name: 'Webshop',
} as const

const member: User = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000b1',
  name: 'Compagnon',
  email: 'c@example.com',
  role: 'member',
  two_factor_enabled: false,
  blocked_at: null,
  project_ids: [],
  created_at: '2026-12-07T19:00:00Z',
}

function makeRouter() {
  const empty = { template: '<div />' }
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/instellingen/gebruikers', name: 'users', component: empty },
      { path: '/instellingen/gebruikers/nieuw', name: 'user-new', component: empty },
      { path: '/instellingen/gebruikers/:userId', name: 'user', component: empty },
    ],
  })
}

describe('UserPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('creates a member with the ticked projects and shows the invitation link once', async () => {
    const calls = stubFetch({
      'POST /api/users': [201, { data: { ...member, project_ids: [project.id] }, invitation_url: 'https://dash.example/uitnodiging#token=t' }],
    })
    const router = makeRouter()
    await router.push('/instellingen/gebruikers/nieuw')
    const wrapper = mount(UserPanel, { props: { user: null, projects: [project as never] }, global: { plugins: [router] } })

    await wrapper.get('#user-name').setValue('Compagnon')
    await wrapper.get('#user-email').setValue('c@example.com')
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/users')
    expect(wrapper.emitted('saved')?.[0]?.[0]).toMatchObject({ id: member.id })
    expect((wrapper.get('input[aria-label="Uitnodigingslink"]').element as HTMLInputElement).value).toContain('/uitnodiging#')
    expect(router.currentRoute.value.name).toBe('user')
  })

  it('asks for the password on 423 and offers the account actions', async () => {
    stubFetch({ 'POST /api/users/0193a1c2-7d4e-7f00-8a00-0000000000b1/block': [423, { message: 'Bevestig je wachtwoord.' }] })
    const router = makeRouter()
    await router.push(`/instellingen/gebruikers/${member.id}`)
    const wrapper = mount(UserPanel, { props: { user: member, projects: [] }, global: { plugins: [router] } })

    const block = wrapper.findAll('button').find((button) => button.text() === 'Blokkeren')
    expect(block).toBeDefined()
    await block?.trigger('click')
    await flushPromises()

    expect(wrapper.find('#confirm-password').exists()).toBe(true)
  })
})
