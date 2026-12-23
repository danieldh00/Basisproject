import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import PwaLoginView from '@/pwa/views/LoginView.vue'
import { forgetUser, refreshSession, resetSessionForTests } from '@/session'
import LoginView from '@/views/LoginView.vue'

import { addItem, clearLists, flush, pending } from '../store'

/** Changes that wait on this device belong to one person: kept for them, never sent for someone else (ADR 0089). */
const LIST = '11111111-1111-4111-8111-111111111111'
const other = { ...owner, id: '0193a1c2-7d4e-7f00-8a00-000000000002', name: 'Lid', email: 'lid@example.com', role: 'member' as const }
const signedIn = (user: object): Routes => ({ 'POST /api/auth/login': [200, { two_factor: false }], 'GET /api/me': [200, user], 'POST /api/lists/sync': [500, {}] })

async function signIn(view: unknown): Promise<void> {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:rest(.*)*', component: { template: '<i />' } }] })
  const wrapper = mount(view as never, { global: { plugins: [router] } })
  await wrapper.get('input[type="email"]').setValue('iemand@example.com')
  await wrapper.get('input[type="password"]').setValue('wachtwoord')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
  wrapper.unmount()
}

describe.each([['phone app', PwaLoginView], ['desktop', LoginView]])('waiting list changes at sign-in on the %s', (_name, view) => {
  beforeEach(async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    resetSessionForTests()
    clearLists()
    stubFetch(signedIn(owner))
    await refreshSession()
    addItem(LIST, 'Melk')
    forgetUser() // the session expired
  })
  afterEach(() => {
    clearLists()
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('stay after a wrong password and for the same person', async () => {
    stubFetch({ 'POST /api/auth/login': [422, { message: 'fout', errors: { email: ['fout'] } }] })
    await signIn(view)
    expect(pending.value).toBe(1)

    stubFetch(signedIn(owner))
    await signIn(view)
    expect(pending.value).toBe(1)
  })

  it('are not sent while nobody is signed in', async () => {
    const calls = stubFetch(signedIn(owner))
    await flush()
    expect(calls).toEqual([])
    expect(pending.value).toBe(1)
  })

  it('go when someone else signs in, and are never sent', async () => {
    const calls = stubFetch(signedIn(other))
    await signIn(view)
    expect(pending.value).toBe(0)
    await flush()
    expect(calls).not.toContain('POST /api/lists/sync')
  })
})

it('someone else who got in another way does not send them either', async () => {
  resetSessionForTests()
  clearLists()
  stubFetch(signedIn(owner))
  await refreshSession()
  addItem(LIST, 'Melk')
  const calls = stubFetch(signedIn(other))
  await refreshSession()
  await flush()
  expect(calls).not.toContain('POST /api/lists/sync')
  expect(pending.value).toBe(0)
  vi.unstubAllGlobals()
})
