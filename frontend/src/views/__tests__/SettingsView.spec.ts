import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import SettingsView from '../SettingsView.vue'

async function mountAt(path: string) {
  const part = (text: string) => ({ template: `<h1>${text}</h1>` })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/instellingen',
        component: SettingsView,
        children: [
          { path: 'koppelingen', name: 'koppelingen', component: part('Koppelingen'), children: [{ path: 'github', name: 'github-koppeling', component: part('GitHub') }] },
          { path: 'bronnen', name: 'external-sources-manage', component: part('Bronnen') },
          { path: 'tags', name: 'tags', component: part('Tags') },
          { path: 'ai-koppeling', name: 'mcp-clients', component: part('AI-koppeling') },
          { path: 'app', name: 'pwa-settings', component: part('App') },
          { path: 'maillog', name: 'mail-log', component: part('Maillog') },
          { path: 'versie', name: 'app-version', component: part('Versie') },
          { path: 'gebruikers', name: 'users', component: part('Gebruikers') },
          { path: 'beveiliging', name: 'security', component: part('Beveiliging') },
        ],
      },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('SettingsView', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('shows a labelled side menu with every part and the chosen part next to it', async () => {
    const wrapper = await mountAt('/instellingen/bronnen')
    expect(wrapper.get('nav').attributes('aria-label')).toBe('Instellingen')
    expect(wrapper.findAll('.part .label').map((label) => label.text())).toEqual(['Koppelingen', 'Bronnen', 'Tags', 'AI-koppeling', 'Gebruikers', 'App', 'Maillog', 'Versie', 'Account en beveiliging'])
    expect(wrapper.get('[aria-current="page"] .label').text()).toBe('Bronnen')
    expect(wrapper.get('.settings-content h1').text()).toBe('Bronnen')
  })

  it('shows a member only their own account', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, role: 'member' }] }))
    const wrapper = await mountAt('/instellingen/beveiliging')
    expect(wrapper.findAll('.part .label').map((label) => label.text())).toEqual(['Account en beveiliging'])
  })

  it('keeps a part marked on its sub-pages', async () => {
    const wrapper = await mountAt('/instellingen/koppelingen/github')
    expect(wrapper.get('[aria-current="page"] .label').text()).toBe('Koppelingen')
    expect(wrapper.findAll('[aria-current="page"]')).toHaveLength(1)
  })

  it('shows only Account en beveiliging while 2FA is not set up yet', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false }] }))
    const wrapper = await mountAt('/instellingen/beveiliging')
    expect(wrapper.findAll('.part .label').map((label) => label.text())).toEqual(['Account en beveiliging'])
  })
})
