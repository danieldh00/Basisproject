import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import AppHeader from '../AppHeader.vue'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/beveiliging', name: 'security', component: { template: '<div />' } },
      { path: '/inloggen', name: 'login', component: { template: '<div />' } },
    ],
  })
}

describe('AppHeader', () => {
  beforeEach(() => {
    resetSessionForTests()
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
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Hoofdmenu')
    const active = wrapper.get('[aria-current="page"]')
    expect(active.text()).toBe('Overzicht')
    expect(wrapper.text()).toContain('Uitloggen')
  })
})
