import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { GithubAppStatus } from '@/api/github'
import GithubPanel from '@/components/koppelingen/GithubPanel.vue'
import { leave } from '@/leave'

import KoppelingenView from '../KoppelingenView.vue'

const empty: GithubAppStatus = { app: null, installation: null, pending: null, error: null }
const app = {
  name: 'Dashboard a1b2c3',
  slug: 'dashboard-a1b2c3',
  owner: 'eigenaar',
  html_url: 'https://github.com/apps/dashboard-a1b2c3',
  settings_url: 'https://github.com/settings/apps/dashboard-a1b2c3',
  created_at: '2026-12-07T10:00:00Z',
}
const created: GithubAppStatus = { ...empty, app }
const installed: GithubAppStatus = {
  ...created,
  installation: {
    account: 'eigenaar',
    url: 'https://github.com/settings/installations/42',
    installed_at: '2026-12-07T10:05:00Z',
    permissions_checked_at: '2026-12-07T10:06:00Z',
    missing_permissions: [],
    permissions_url: 'https://github.com/settings/apps/dashboard-a1b2c3/permissions',
  },
}
const state = 'a'.repeat(40)

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/instellingen/koppelingen',
        name: 'koppelingen',
        component: KoppelingenView,
        children: [
          { path: 'microsoft', name: 'microsoft-koppeling', component: { template: '<aside>microsoft</aside>' } },
          { path: 'github', name: 'github-koppeling', component: GithubPanel },
          { path: 'github/aangemaakt', name: 'github-koppeling-aangemaakt', component: GithubPanel, props: { callback: 'created' } },
          { path: 'github/geinstalleerd', name: 'github-koppeling-geinstalleerd', component: GithubPanel, props: { callback: 'installed' } },
          { path: 'bouwtokens', name: 'bouwtokens', component: { template: '<aside>bouwtokens</aside>' } },
          { path: 'boodschappenlijst', name: 'boodschappenlijst', component: { template: '<aside>boodschappenlijst</aside>' } },
        ],
      },
      { path: '/bronnen', name: 'external-sources', component: { template: '<p>bronnen</p>' } },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((b) => b.text() === text)

describe('KoppelingenView', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('creates the GitHub app by posting the manifest form to GitHub', async () => {
    const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const { calls, wrapper } = await mountAt('/instellingen/koppelingen/github', {
      'GET /api/github/app': [200, { data: empty }],
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      'POST /api/github/app/manifest': [200, { data: { action: `https://github.com/settings/apps/new?state=${state}`, manifest: '{"name":"Dashboard"}' } }],
    })
    expect(wrapper.text()).toContain('Niet gekoppeld.')

    await button(wrapper, 'GitHub-app aanmaken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/github/app/manifest')
    expect(submit).toHaveBeenCalledOnce()
    const form = wrapper.get('form.hidden-form')
    expect(form.attributes('action')).toBe(`https://github.com/settings/apps/new?state=${state}`)
    expect(form.get('input[name="manifest"]').element).toHaveProperty('value', '{"name":"Dashboard"}')
  })

  it('asks for the password before creating the app', async () => {
    const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const { calls, wrapper } = await mountAt('/instellingen/koppelingen/github', {
      'GET /api/github/app': [200, { data: empty }],
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: false }],
    })
    await button(wrapper, 'GitHub-app aanmaken')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('#confirm-password').exists()).toBe(true)
    expect(calls).not.toContain('POST /api/github/app/manifest')
    expect(submit).not.toHaveBeenCalled()
  })

  it('finishes the callback from GitHub, follows the queue and sends the owner on to pick repositories', async () => {
    vi.useFakeTimers()
    const go = vi.spyOn(leave, 'to').mockImplementation(() => undefined)
    const { calls, router, wrapper } = await mountAt(`/instellingen/koppelingen/github/aangemaakt?code=abc123&state=${state}`, {
      'GET /api/github/app': [200, { data: created }],
      'POST /api/github/app/created': [202, { data: { ...empty, pending: 'creating' } }],
      'POST /api/github/app/install': [200, { data: { url: `https://github.com/apps/dashboard-a1b2c3/installations/new?state=${state}` } }],
    })
    expect(calls).toContain('POST /api/github/app/created')
    expect(router.currentRoute.value.fullPath).toBe('/instellingen/koppelingen/github')
    expect(wrapper.text()).toContain('De app wordt aangemaakt…')

    await vi.advanceTimersByTimeAsync(2100)
    await flushPromises()
    expect(wrapper.text()).toContain('Dashboard a1b2c3')

    await button(wrapper, "Repo's kiezen op GitHub")?.trigger('click')
    await flushPromises()
    expect(go).toHaveBeenCalledWith(`https://github.com/apps/dashboard-a1b2c3/installations/new?state=${state}`)
  })

  it('shows why the installation callback was refused', async () => {
    const { wrapper } = await mountAt('/instellingen/koppelingen/github/geinstalleerd?installation_id=42&state=fout', {
      'GET /api/github/app': [200, { data: created }],
      'POST /api/github/app/installed': [422, { message: 'De koppeling is verlopen. Begin opnieuw.', errors: { state: ['De koppeling is verlopen. Begin opnieuw.'] } }],
    })
    expect(wrapper.get('[role="alert"]').text()).toContain('De koppeling is verlopen')
  })

  it('shows the linked installation and removes the koppeling after confirmation', async () => {
    const { calls, wrapper } = await mountAt('/instellingen/koppelingen/github', {
      'GET /api/github/app': [200, { data: installed }],
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      'DELETE /api/github/app': [200, { data: empty }],
    })
    expect(wrapper.text()).toContain('Gekoppeld met eigenaar')
    expect(wrapper.find('a[href="https://github.com/settings/installations/42"]').exists()).toBe(true)

    await button(wrapper, 'Koppeling verwijderen')?.trigger('click')
    expect(calls).not.toContain('DELETE /api/github/app')
    await wrapper.get('.confirm').findAll('button').find((b) => b.text() === 'Koppeling verwijderen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('DELETE /api/github/app')
    expect(wrapper.text()).toContain('Niet gekoppeld.')
  })

  it('reports a failed step from the queue', async () => {
    const { wrapper } = await mountAt('/instellingen/koppelingen', { 'GET /api/github/app': [200, { data: { ...empty, error: 'unreachable' } }] })
    expect(wrapper.text()).toContain('GitHub was niet bereikbaar.')
  })

  it('shows whether the shopping list app is linked and opens its panel', async () => {
    const { wrapper } = await mountAt('/instellingen/koppelingen/boodschappenlijst', {
      'GET /api/github/app': [200, { data: empty }],
      'GET /api/shopping-list': [200, { data: { configured: true, url: 'http://192.168.1.10:3100', token_hint: '6789' } }],
    })
    expect(wrapper.text()).toContain('Boodschappenlijst')
    expect(wrapper.text()).toContain('Gekoppeld.')
    expect(wrapper.text()).toContain('boodschappenlijst')
  })
})
