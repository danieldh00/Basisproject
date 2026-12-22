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
  tester_project_ids: [],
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

  it('offers tester only to a member in a ticked project and sends it', async () => {
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      if (init?.method === 'PATCH' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return Promise.resolve(new Response(JSON.stringify({ data: { ...member, project_ids: [project.id], tester_project_ids: [project.id] } }), { status: 200, headers: { 'Content-Type': 'application/json' } }))
    })
    const router = makeRouter()
    await router.push(`/instellingen/gebruikers/${member.id}`)
    const wrapper = mount(UserPanel, { props: { user: member, projects: [project as never] }, global: { plugins: [router] } })
    const tester = 'input[aria-label="Tester van Webshop"]'

    expect(wrapper.find(tester).exists()).toBe(false)
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await wrapper.get(tester).setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies).toEqual([{ name: 'Compagnon', role: 'member', project_ids: [project.id], tester_project_ids: [project.id] }])

    await wrapper.get('input[value="builder"]').setValue()
    expect(wrapper.find(tester).exists()).toBe(false)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[1]).toMatchObject({ role: 'builder', tester_project_ids: [] })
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

  it('deletes an account only after a second click and tells the list', async () => {
    const calls = stubFetch({ [`DELETE /api/users/${member.id}`]: [204] })
    const router = makeRouter()
    await router.push(`/instellingen/gebruikers/${member.id}`)
    const wrapper = mount(UserPanel, { props: { user: member, projects: [] }, global: { plugins: [router] } })
    const button = (text: string) => wrapper.findAll('button').find((item) => item.text() === text)

    await button('Verwijderen')?.trigger('click')
    expect(calls).not.toContain(`DELETE /api/users/${member.id}`)
    expect(wrapper.text()).toContain('niet ongedaan maken')

    await button('Definitief verwijderen')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`DELETE /api/users/${member.id}`)
    expect(wrapper.emitted('deleted')?.[0]).toEqual([member.id])
    expect(router.currentRoute.value.name).toBe('users')
  })

  it('cancelling the delete question sends nothing', async () => {
    const calls = stubFetch({})
    const router = makeRouter()
    await router.push(`/instellingen/gebruikers/${member.id}`)
    const wrapper = mount(UserPanel, { props: { user: member, projects: [] }, global: { plugins: [router] } })
    const button = (text: string) => wrapper.findAll('button').find((item) => item.text() === text)

    await button('Verwijderen')?.trigger('click')
    await button('Annuleren')?.trigger('click')

    expect(button('Verwijderen')).toBeDefined()
    // Only the read of the app rights on opening the panel; nothing is changed.
    expect(calls.filter((call) => !call.startsWith('GET '))).toEqual([])
  })

  it('mails the app invitation to a member', async () => {
    const calls = stubFetch({ [`POST /api/pwa/users/${member.id}/invite`]: [200, { data: { sent: true } }] })
    const router = makeRouter()
    await router.push(`/instellingen/gebruikers/${member.id}`)
    const wrapper = mount(UserPanel, { props: { user: member, projects: [] }, global: { plugins: [router] } })

    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'App-uitnodiging mailen')
    await button?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/pwa/users/${member.id}/invite`)
    expect(wrapper.text()).toContain('Uitnodiging voor de app is onderweg')
  })

  it('offers no app invitation for a builder account', async () => {
    stubFetch({})
    const router = makeRouter()
    await router.push(`/instellingen/gebruikers/${member.id}`)
    const wrapper = mount(UserPanel, { props: { user: { ...member, role: 'builder' }, projects: [] }, global: { plugins: [router] } })

    expect(wrapper.text()).not.toContain('App-uitnodiging mailen')
  })
})
