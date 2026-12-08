import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

import InvitationView from '../InvitationView.vue'

async function mountAt(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/uitnodiging', name: 'invitation', component: InvitationView },
      { path: '/inloggen', name: 'login', component: { template: '<div />' } },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('InvitationView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('sets the password with the token from the link and then points to sign-in', async () => {
    const calls = stubFetch({ 'POST /api/invitations/accept': [200, { data: { accepted: true } }] })
    const wrapper = await mountAt('/uitnodiging#email=lid%40example.com&token=abc')

    expect(wrapper.text()).toContain('lid@example.com')
    await wrapper.get('#new-password').setValue('een-lang-wachtwoord')
    await wrapper.get('#new-password-confirmation').setValue('een-lang-wachtwoord')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toEqual(['POST /api/invitations/accept'])
    expect(wrapper.text()).toContain('Wachtwoord ingesteld')
  })

  it('shows the server message for a used or expired link', async () => {
    stubFetch({ 'POST /api/invitations/accept': [422, { message: 'x', errors: { token: ['Deze uitnodiging is ongeldig.'] } }] })
    const wrapper = await mountAt('/uitnodiging#email=lid%40example.com&token=abc')

    await wrapper.get('#new-password').setValue('een-lang-wachtwoord')
    await wrapper.get('#new-password-confirmation').setValue('een-lang-wachtwoord')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('ongeldig')
  })

  it('says so when the link has no token', async () => {
    const wrapper = await mountAt('/uitnodiging')
    expect(wrapper.text()).toContain('onvolledig')
  })
})
