import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { mcpConfig, type BuilderToken } from '@/api/builderTokens'
import type { User } from '@/api/users'

import BuilderTokensPanel from '../BuilderTokensPanel.vue'

const builder: User = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000c1',
  name: 'Webshop-bouwer',
  email: 'bouwer@example.com',
  role: 'builder',
  two_factor_enabled: false,
  blocked_at: null,
  project_ids: [],
  tester_project_ids: [],
  created_at: '2026-12-09T06:00:00Z',
}
const member: User = { ...builder, id: '0193a1c2-7d4e-7f00-8a00-0000000000c2', name: 'Compagnon', role: 'member' }
const token: BuilderToken = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000d1',
  user_id: builder.id,
  user_name: builder.name,
  name: 'Geplande meldingentaak',
  hint: 'Ab12',
  expires_at: null,
  last_used_at: '2026-12-09T07:00:00Z',
  revoked_at: null,
  created_at: '2026-12-09T06:30:00Z',
  active: true,
}
const plain = `dhb_${'x'.repeat(44)}Ab12`

async function mountPanel(routes: Routes) {
  const calls = stubFetch({ 'GET /api/users': [200, { data: [builder, member] }], ...routes })
  const empty = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/instellingen/koppelingen', name: 'koppelingen', component: empty },
      { path: '/instellingen/gebruikers', name: 'users', component: empty },
    ],
  })
  await router.push('/instellingen/koppelingen')
  const wrapper = mount(BuilderTokensPanel, { global: { plugins: [router] } })
  await flushPromises()
  return { calls, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((item) => item.text() === text)

describe('BuilderTokensPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('lists active tokens with last use and offers only builders', async () => {
    const { wrapper } = await mountPanel({ 'GET /api/builder-tokens': [200, { data: [token] }] })

    expect(wrapper.text()).toContain('Geplande meldingentaak')
    expect(wrapper.text()).toContain('…Ab12')
    expect(wrapper.text()).toContain('laatst gebruikt')
    expect(wrapper.text()).toContain('verloopt niet')
    const options = wrapper.findAll('#bouwtoken-bouwer option').map((option) => option.text())
    expect(options).toContain('Webshop-bouwer')
    expect(options).not.toContain('Compagnon')
    expect(wrapper.emitted('changed')?.[0]).toEqual([1])
  })

  it('creates a token and shows it once with a ready MCP configuration', async () => {
    const { calls, wrapper } = await mountPanel({
      'GET /api/builder-tokens': [200, { data: [] }],
      'POST /api/builder-tokens': [201, { data: token, token: plain, mcp_url: 'https://dashboard.example/mcp' }],
    })

    await wrapper.get('#bouwtoken-naam').setValue('Geplande meldingentaak')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/builder-tokens')
    expect((wrapper.get('#bouwtoken-waarde').element as HTMLInputElement).value).toBe(plain)
    const config = (wrapper.get('#bouwtoken-config').element as HTMLTextAreaElement).value
    expect(JSON.parse(config)).toEqual({
      mcpServers: { dashboard: { type: 'http', url: 'https://dashboard.example/mcp', headers: { Authorization: `Bearer ${plain}` } } },
    })

    await button(wrapper, 'Ik heb het token bewaard')?.trigger('click')
    expect(wrapper.find('#bouwtoken-waarde').exists()).toBe(false)
    expect(wrapper.text()).not.toContain(plain)
  })

  it('asks for the password on 423', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/builder-tokens': [200, { data: [] }],
      'POST /api/builder-tokens': [423, { message: 'Bevestig je wachtwoord.' }],
    })

    await wrapper.get('#bouwtoken-naam').setValue('Taak')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('#confirm-password').exists()).toBe(true)
  })

  it('revokes a token after confirming and moves it to the inactive list', async () => {
    const { calls, wrapper } = await mountPanel({
      'GET /api/builder-tokens': [200, { data: [token] }],
      [`DELETE /api/builder-tokens/${token.id}`]: [204],
    })

    await button(wrapper, 'Intrekken')?.trigger('click')
    expect(calls).not.toContain(`DELETE /api/builder-tokens/${token.id}`)
    await button(wrapper, 'Token intrekken')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`DELETE /api/builder-tokens/${token.id}`)
    expect(wrapper.text()).toContain('Er is nog geen actief bouwtoken.')
    expect(wrapper.text()).toContain('Ingetrokken en verlopen (1)')
  })

  it('points to Gebruikers when there is no builder yet', async () => {
    const calls = stubFetch({ 'GET /api/users': [200, { data: [member] }], 'GET /api/builder-tokens': [200, { data: [] }] })
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', name: 'koppelingen', component: { template: '<div />' } },
        { path: '/gebruikers', name: 'users', component: { template: '<div />' } },
      ],
    })
    await router.push('/')
    const wrapper = mount(BuilderTokensPanel, { global: { plugins: [router] } })
    await flushPromises()

    expect(calls).toContain('GET /api/builder-tokens')
    expect(wrapper.text()).toContain('Er is nog geen bouwer.')
    expect(wrapper.find('#bouwtoken-bouwer').exists()).toBe(false)
  })
})

describe('mcpConfig', () => {
  it('builds an HTTP server entry with the token as bearer header', () => {
    expect(mcpConfig({ token: plain, mcp_url: 'https://dashboard.example/mcp' })).toContain('"type": "http"')
  })
})
