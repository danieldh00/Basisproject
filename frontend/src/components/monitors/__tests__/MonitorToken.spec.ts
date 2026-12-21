import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { Monitor } from '@/api/monitors'

import MonitorToken from '../MonitorToken.vue'

const id = '11111111-1111-4111-8111-111111111111'
const withToken = { hint: 'abcd', updated_at: '2026-12-21T05:00:00Z' }
const confirmed = (value: boolean): Routes => ({ 'GET /api/auth/user/confirmed-password-status': [200, { confirmed: value }] })

function monitor(token: Monitor['token']): Monitor {
  return {
    id,
    name: 'Api',
    kind: 'health',
    project: null,
    state: 'up',
    state_since: null,
    last_checked_at: null,
    last_ok_at: null,
    last_error: null,
    last_latency_ms: null,
    app_version: null,
    uptime_24h: null,
    uptime_7d: null,
    muted_until: null,
    ssl_expires_at: null,
    token,
  }
}

async function mountToken(routes: Routes, token: Monitor['token']) {
  const calls = stubFetch(routes)
  const wrapper = mount(MonitorToken, { props: { monitor: monitor(token) } })
  await flushPromises()
  return { wrapper, calls }
}

const token = 'monitor-token-0123456789abcdefABCDEF'

describe('MonitorToken', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('asks for a token when there is none and saves it once the password is confirmed', async () => {
    const saved = monitor(withToken)
    const { wrapper, calls } = await mountToken({ ...confirmed(true), [`PUT /api/monitors/${id}/credentials`]: [200, { data: saved }] }, null)

    expect(wrapper.find('#monitor-token').exists()).toBe(true)
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
    await wrapper.get('#monitor-token').setValue(token)
    await wrapper.get('#monitor-access-id').setValue('client-id')
    await wrapper.get('#monitor-access-secret').setValue('client-secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain(`PUT /api/monitors/${id}/credentials`)
    expect(wrapper.emitted('saved')).toBeTruthy()
    expect(wrapper.text()).toContain('Token opgeslagen.')
    expect(wrapper.find('#monitor-token').exists()).toBe(false)
  })

  it('asks for the password first when it was not confirmed recently', async () => {
    const { wrapper, calls } = await mountToken(
      { ...confirmed(false), 'POST /api/auth/user/confirm-password': [201], [`PUT /api/monitors/${id}/credentials`]: [200, { data: monitor(withToken) }] },
      null,
    )
    await wrapper.get('#monitor-token').setValue(token)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).not.toContain(`PUT /api/monitors/${id}/credentials`)
    expect(wrapper.find('#confirm-password').exists()).toBe(true)
    await wrapper.get('#confirm-password').setValue('geheim-wachtwoord')
    await wrapper.get('#confirm-password').trigger('submit')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/auth/user/confirm-password')
    expect(calls).toContain(`PUT /api/monitors/${id}/credentials`)
  })

  it('can cancel the password question', async () => {
    const { wrapper } = await mountToken(confirmed(false), null)
    await wrapper.get('#monitor-token').setValue(token)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('#confirm-password').exists()).toBe(true)
    const cancel = wrapper.findAll('button').find((button) => button.text() === 'Annuleren')
    await cancel?.trigger('click')
    expect(wrapper.find('#confirm-password').exists()).toBe(false)
    expect(wrapper.find('#monitor-token').exists()).toBe(true)
  })

  it('asks again when the confirmation ran out between the check and the change', async () => {
    const { wrapper } = await mountToken({ ...confirmed(true), [`PUT /api/monitors/${id}/credentials`]: [423, { message: 'Password confirmation required.' }] }, null)
    await wrapper.get('#monitor-token').setValue(token)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('#confirm-password').exists()).toBe(true)
  })

  it('shows a validation error of the token', async () => {
    const { wrapper } = await mountToken(
      { ...confirmed(true), [`PUT /api/monitors/${id}/credentials`]: [422, { message: 'Invalid', errors: { token: ['Het token is te kort.'] } }] },
      null,
    )
    await wrapper.get('#monitor-token').setValue('kort')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Het token is te kort.')
    expect(wrapper.get('#monitor-token').attributes('aria-invalid')).toBe('true')
  })

  it('shows when the token was set, offers to replace it and to cancel replacing', async () => {
    const { wrapper } = await mountToken({}, withToken)
    expect(wrapper.text()).toContain('eindigt op abcd')
    expect(wrapper.find('#monitor-token').exists()).toBe(false)

    await wrapper.findAll('button').find((button) => button.text() === 'Token vervangen')?.trigger('click')
    expect(wrapper.find('#monitor-token').exists()).toBe(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    expect(wrapper.find('#monitor-token').exists()).toBe(false)
  })

  it('removes the token after confirmation, and can back out of it', async () => {
    const { wrapper, calls } = await mountToken({ ...confirmed(true), [`DELETE /api/monitors/${id}/credentials`]: [204] }, withToken)

    await wrapper.findAll('button').find((button) => button.text() === 'Token verwijderen')?.trigger('click')
    expect(wrapper.get('.confirm').text()).toContain('Zonder token')
    await wrapper.findAll('.confirm button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    expect(wrapper.find('.confirm').exists()).toBe(false)

    await wrapper.findAll('button').find((button) => button.text() === 'Token verwijderen')?.trigger('click')
    await wrapper.get('.confirm .btn-danger').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/monitors/${id}/credentials`)
    expect(wrapper.emitted('removed')).toBeTruthy()
    expect(wrapper.find('#monitor-token').exists()).toBe(true)
  })

  it('asks for the password again when removing runs into an expired confirmation, and shows other errors', async () => {
    const expired = await mountToken({ ...confirmed(true), [`DELETE /api/monitors/${id}/credentials`]: [423, { message: 'Password confirmation required.' }] }, withToken)
    await expired.wrapper.findAll('button').find((button) => button.text() === 'Token verwijderen')?.trigger('click')
    await expired.wrapper.get('.confirm .btn-danger').trigger('click')
    await flushPromises()
    expect(expired.wrapper.find('#confirm-password').exists()).toBe(true)

    const broken = await mountToken({ ...confirmed(true), [`DELETE /api/monitors/${id}/credentials`]: [500, { message: 'Server Error' }] }, withToken)
    await broken.wrapper.findAll('button').find((button) => button.text() === 'Token verwijderen')?.trigger('click')
    await broken.wrapper.get('.confirm .btn-danger').trigger('click')
    await flushPromises()
    expect(broken.wrapper.find('.confirm .form-error').exists()).toBe(true)
    expect(broken.wrapper.emitted('removed')).toBeFalsy()
  })
})
