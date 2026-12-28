import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import AppHeader from '../AppHeader.vue'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/projecten', name: 'projects', component: { template: '<div />' } },
      { path: '/ideeen', name: 'ideas', component: { template: '<div />' } },
      { path: '/meldingen', name: 'reports', component: { template: '<div />' } },
      { path: '/status', name: 'monitors', component: { template: '<div />' } },
      { path: '/bronnen', name: 'external-sources', component: { template: '<div />' } },
      { path: '/bronnen/:sourceId/:collection', name: 'external-collection', component: { template: '<div />' } },
      {
        path: '/instellingen',
        component: { template: '<RouterView />' },
        children: [
          { path: '', name: 'settings', redirect: { name: 'koppelingen' } },
          { path: 'koppelingen', name: 'koppelingen', component: { template: '<div />' } },
          { path: 'beveiliging', name: 'security', component: { template: '<div />' } },
        ],
      },
      { path: '/inloggen', name: 'login', component: { template: '<div />' } },
    ],
  })
}

// A header that stays mounted keeps reacting to the shared session in the next test.
enableAutoUnmount(afterEach)

describe('AppHeader', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('hides the navigation for guests', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    expect(wrapper.find('nav').exists()).toBe(false)
  })

  it('renders a labelled main navigation with the active page marked', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/projecten')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Hoofdmenu')
    const active = wrapper.get('[aria-current="page"]')
    expect(active.text()).toBe('Projecten')
    expect(wrapper.text()).toContain('Uitloggen')
  })

  it('marks Bronnen active on a collection screen too', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/bronnen/0193a1c2-7d4e-7f00-8a00-0000000000b1/books')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    const active = wrapper.findAll('.nav-link.router-link-active').map((link) => link.text())
    expect(active).toEqual(['Bronnen'])
  })

  it('keeps the settings out of the main menu and marks Instellingen on every part', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/instellingen/beveiliging')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    const labels = wrapper.findAll('.nav-link').map((link) => link.text())
    expect(labels).toEqual(['Overzicht', 'Projecten', 'Ideeën', 'Taken', 'Status', 'Bronnen', 'Instellingen', 'Licht, lichte modus aanzetten', 'Uitloggen'])
    const active = wrapper.findAll('.nav-link.router-link-active').map((link) => link.text())
    expect(active).toEqual(['Instellingen'])
  })

  it('goes to the sign-in page after the server ended the session', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    stubFetch({ 'POST /api/auth/logout': [204] })
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    await wrapper.findAll('button').find((b) => b.text() === 'Uitloggen')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('stays and says so when signing out fails', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    stubFetch({ 'POST /api/auth/logout': [500, {}] })
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    await wrapper.findAll('button').find((b) => b.text() === 'Uitloggen')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('home')
    expect(wrapper.get('[role="alert"]').text()).toContain('Uitloggen mislukt')
  })

  it('folds the menu behind a button that names the screen and closes it with Escape (ADR 0032)', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/projecten')
    const wrapper = mount(AppHeader, { global: { plugins: [router] }, attachTo: document.body })
    const toggle = wrapper.get('.menu-toggle')
    expect(toggle.text()).toContain('Menu: Projecten')
    expect(toggle.attributes('aria-expanded')).toBe('false')

    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('nav').classes()).toContain('open')

    await wrapper.get('nav').trigger('keydown', { key: 'Escape' })
    await flushPromises()
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(document.activeElement).toBe(toggle.element)
  })

  it('closes the unfolded menu after navigating', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/projecten')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    await wrapper.get('.menu-toggle').trigger('click')
    await router.push('/ideeen')
    await flushPromises()
    expect(wrapper.get('.menu-toggle').attributes('aria-expanded')).toBe('false')
    expect(wrapper.get('.menu-toggle').text()).toContain('Menu: Ideeën')
  })

  it('shows how many questions wait on the user next to Taken and hides it at zero', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const calls = stubFetch({ 'GET /api/reports/waiting': [200, { data: { count: 2 } }] })
    const router = makeRouter()
    await router.push('/projecten')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    await flushPromises()

    expect(calls).toContain('GET /api/reports/waiting')
    const link = wrapper.findAll('.nav-link').find((item) => item.text().startsWith('Taken'))
    expect(link?.get('.nav-badge').text()).toBe('2')
    expect(link?.text()).toContain('2 vragen wachten op jou')

    stubFetch({ 'GET /api/reports/waiting': [200, { data: { count: 0 } }] })
    await router.push('/ideeen')
    await flushPromises()
    expect(wrapper.find('.nav-badge').exists()).toBe(false)
  })

  it('asks for the number once, however often the same user is loaded again', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const calls = stubFetch({ 'GET /api/reports/waiting': [200, { data: { count: 0 } }] })
    const router = makeRouter()
    await router.push('/projecten')
    mount(AppHeader, { global: { plugins: [router] } })
    await flushPromises()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner }] }))
    await flushPromises()
    expect(calls).toEqual(['GET /api/reports/waiting'])
  })

  it('asks for nothing until 2FA is on', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false }] }))
    const calls = stubFetch({ 'GET /api/reports/waiting': [200, { data: { count: 0 } }] })
    const router = makeRouter()
    await router.push('/instellingen/beveiliging')
    mount(AppHeader, { global: { plugins: [router] } })
    await flushPromises()
    expect(calls).toEqual([])
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    await flushPromises()
    expect(calls).toEqual(['GET /api/reports/waiting'])
  })
})
