import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import ConnectView from '../ConnectView.vue'

const pending = {
  client_name: 'Claude',
  redirect_host: 'claude.ai',
  scopes: [{ id: 'mcp:use', description: 'Projecten, taken en ideeën lezen en bijwerken' }],
  auth_token: 'auth-token',
  csrf_token: 'csrf-token',
}

describe('ConnectView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows who asks and posts allow and deny as plain forms to /oauth/authorize', async () => {
    stubFetch({ 'GET /api/oauth/pending': [200, { data: pending }] })
    const wrapper = mount(ConnectView)
    await flushPromises()

    expect(wrapper.text()).toContain('Claude')
    expect(wrapper.text()).toContain('claude.ai')
    expect(wrapper.text()).toContain('Projecten, taken en ideeën lezen en bijwerken')

    const forms = wrapper.findAll('form')
    expect(forms).toHaveLength(2)
    for (const form of forms) {
      expect(form.attributes('method')).toBe('post')
      expect(form.attributes('action')).toBe('/oauth/authorize')
      expect(form.get('input[name="_token"]').element).toHaveProperty('value', 'csrf-token')
      expect(form.get('input[name="auth_token"]').element).toHaveProperty('value', 'auth-token')
    }
    expect(forms[0]?.find('input[name="_method"]').exists()).toBe(false)
    expect(forms[1]?.get('input[name="_method"]').element).toHaveProperty('value', 'DELETE')
    expect(forms[0]?.text()).toContain('Toestaan')
    expect(forms[1]?.text()).toContain('Weigeren')
  })

  it.each([[owner, 'per app bij Instellingen'], [{ ...owner, role: 'member' }, 'door je wachtwoord te wijzigen']])('says how to revoke it (%#)', async (user, text) => {
    resetSessionForTests()
    stubFetch({ 'GET /api/me': [200, user], 'GET /api/oauth/pending': [200, { data: pending }] })
    await refreshSession()
    const wrapper = mount(ConnectView)
    await flushPromises()
    expect(wrapper.text()).toContain(text)
    resetSessionForTests()
  })

  it('names recipes and wines, not projects, for a recipes account', async () => {
    resetSessionForTests()
    stubFetch({ 'GET /api/me': [200, { ...owner, role: 'recipes' }], 'GET /api/oauth/pending': [200, { data: pending }] })
    await refreshSession()
    const wrapper = mount(ConnectView)
    await flushPromises()
    expect(wrapper.text()).toContain('Je eigen recepten en wijnen lezen en bijwerken')
    expect(wrapper.text()).toContain('Recepten en wijnen verwijderen of archiveren kan Claude niet.')
    expect(wrapper.text()).not.toContain('rojecten')
    resetSessionForTests()
  })

  it('explains that nothing is pending', async () => {
    stubFetch({})
    const wrapper = mount(ConnectView)
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('Er wacht geen koppelverzoek')
    expect(wrapper.find('form').exists()).toBe(false)
  })
})
