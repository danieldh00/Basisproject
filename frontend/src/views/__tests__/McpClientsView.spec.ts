import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import McpClientsView from '../McpClientsView.vue'

const claude = { id: '0193a1c2-7d4e-7f00-8f00-000000000001', name: 'Claude', redirect_host: 'claude.ai', connected_at: '2026-12-07T11:00:00Z', last_token_at: '2026-12-07T15:00:00Z' }
const other = { ...claude, id: '0193a1c2-7d4e-7f00-8f00-000000000002', name: 'Andere app', redirect_host: null }
const revokeUrl = `DELETE /api/mcp/clients/${claude.id}`

async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const wrapper = mount(McpClientsView, { attachTo: document.body })
  await flushPromises()
  return { calls, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((b) => b.text() === text)

describe('McpClientsView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the connected apps, says when there are none and reports a failed load', async () => {
    const { wrapper } = await mountWith({ 'GET /api/mcp/clients': [200, { data: [claude, other] }] })
    const cards = wrapper.findAll('.card-item')
    expect(cards.map((card) => card.get('h2').text())).toEqual(['Claude', 'Andere app'])
    expect(cards[0]?.text()).toContain('Via claude.ai')
    expect(cards[1]?.text()).not.toContain('Via')

    vi.unstubAllGlobals()
    const empty = await mountWith({ 'GET /api/mcp/clients': [200, { data: [] }] })
    expect(empty.wrapper.text()).toContain('Er is nu geen AI-app gekoppeld.')
    vi.unstubAllGlobals()
    const failed = await mountWith({ 'GET /api/mcp/clients': [500, {}] })
    expect(failed.wrapper.get('[role="alert"]').text()).toContain('AI-koppelingen laden mislukt')
  })

  it('revokes an app only after confirming, and can be cancelled', async () => {
    const { calls, wrapper } = await mountWith({ 'GET /api/mcp/clients': [200, { data: [claude, other] }], [revokeUrl]: [204] })
    await wrapper.get('[aria-label="Toegang van Claude intrekken"]').trigger('click')
    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(calls).not.toContain(revokeUrl)

    await wrapper.get('[aria-label="Toegang van Claude intrekken"]').trigger('click')
    await button(wrapper, 'Toegang intrekken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(revokeUrl)
    expect(wrapper.findAll('.card-item').map((card) => card.get('h2').text())).toEqual(['Andere app'])
  })

  it('drops the card when the app was already revoked elsewhere', async () => {
    const { wrapper } = await mountWith({ 'GET /api/mcp/clients': [200, { data: [claude] }], [revokeUrl]: [404, { message: 'Weg.' }] })
    await wrapper.get('[aria-label="Toegang van Claude intrekken"]').trigger('click')
    await button(wrapper, 'Toegang intrekken')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Er is nu geen AI-app gekoppeld.')
  })

  it('asks for the password when the confirmation expired and then revokes', async () => {
    let attempts = 0
    const calls = stubFetch({ 'GET /api/mcp/clients': [200, { data: [claude] }], 'POST /api/auth/user/confirm-password': [201] })
    const fetcher = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'DELETE') {
        attempts += 1
        calls.push(revokeUrl)
        return Promise.resolve(new Response(attempts === 1 ? '{"message":"Bevestig je wachtwoord."}' : null, { status: attempts === 1 ? 423 : 204, headers: { 'Content-Type': 'application/json' } }))
      }
      return fetcher(input, init)
    })
    const wrapper = mount(McpClientsView, { attachTo: document.body })
    await flushPromises()

    await wrapper.get('[aria-label="Toegang van Claude intrekken"]').trigger('click')
    await button(wrapper, 'Toegang intrekken')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('#confirm-password').exists()).toBe(true)

    await wrapper.get('#confirm-password').setValue('een lang wachtwoord')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(attempts).toBe(2)
    expect(wrapper.text()).toContain('Er is nu geen AI-app gekoppeld.')
  })
})
