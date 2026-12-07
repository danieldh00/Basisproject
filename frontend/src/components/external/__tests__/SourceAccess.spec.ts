import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import SourceAccess from '../SourceAccess.vue'
import { makeSource, sourceId } from './source-fixture'

const credentialsUrl = `/api/external-sources/${sourceId}/credentials`
const stored = { stored: true, hint: 'cdef', access: false, updated_at: '2026-12-07T10:00:00Z' }

describe('SourceAccess', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('saves a token after a confirmed password and reports the test result', async () => {
    const saved = makeSource({ credentials: stored })
    const synced = makeSource({ credentials: stored, sync_attempted_at: '2026-12-07T10:00:05Z' })
    const calls = stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      [`PUT ${credentialsUrl}`]: [200, { data: saved }],
      [`GET /api/external-sources/${sourceId}`]: [200, { data: synced }],
    })
    const wrapper = mount(SourceAccess, { props: { source: makeSource() } })

    await wrapper.get('#bron-token').setValue('boeken-token-0123456789abcdef')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT ${credentialsUrl}`)
    expect(wrapper.emitted('saved')?.[0]).toEqual([saved])
    expect(wrapper.find('#bron-token').exists()).toBe(false)

    await vi.advanceTimersByTimeAsync(1600)
    await flushPromises()
    expect(wrapper.text()).toContain('Verbinding werkt (Boekenapp 2.1).')
  })

  it('asks for the password first when it was not confirmed recently', async () => {
    const calls = stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: false }],
      'POST /api/auth/user/confirm-password': [201],
      [`PUT ${credentialsUrl}`]: [200, { data: makeSource({ credentials: stored }) }],
    })
    const wrapper = mount(SourceAccess, { props: { source: makeSource() } })

    await wrapper.get('#bron-token').setValue('boeken-token-0123456789abcdef')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).not.toContain(`PUT ${credentialsUrl}`)

    await wrapper.get('#confirm-password').setValue('geheim')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT ${credentialsUrl}`)
  })

  it('shows a stored token only by its last characters and can remove it', async () => {
    const calls = stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      [`DELETE ${credentialsUrl}`]: [200, { data: makeSource() }],
    })
    const wrapper = mount(SourceAccess, { props: { source: makeSource({ credentials: stored }) } })

    expect(wrapper.text()).toContain('eindigt op …cdef')
    expect(wrapper.find('#bron-token').exists()).toBe(false)

    await wrapper.findAll('button').find((button) => button.text() === 'Verwijderen')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Token verwijderen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE ${credentialsUrl}`)
    expect(wrapper.text()).toContain('Token verwijderd.')
  })

  it('shows the field error of the server', async () => {
    stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      [`PUT ${credentialsUrl}`]: [422, { message: 'Ongeldig.', errors: { token: ['Het token is te kort.'] } }],
    })
    const wrapper = mount(SourceAccess, { props: { source: makeSource() } })
    await wrapper.get('#bron-token').setValue('kort')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Het token is te kort.')
  })
})
