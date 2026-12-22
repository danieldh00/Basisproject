import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import UpdatePanel from '../UpdatePanel.vue'

const idle = { supported: true, pending: false, run: null }
const failedRun = { state: 'mislukt', step: 'terugzetten', trigger: 'timer', started_at: '2026-12-10T10:00:00Z', finished_at: '2026-12-10T10:03:00Z', message: 'Update mislukt. De vorige versie draait weer.' }

async function show(routes: Record<string, [number, unknown?]>, updateAvailable: boolean | null = true) {
  const calls = stubFetch(routes)
  const wrapper = mount(UpdatePanel, { props: { updateAvailable } })
  await flushPromises()
  return { wrapper, calls }
}

describe('UpdatePanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('starts an update after a new version is available', async () => {
    const { wrapper, calls } = await show({
      'GET /api/app/update': [200, { data: idle }],
      'POST /api/app/update': [202, { data: { ...idle, pending: true } }],
    })
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/app/update')
    expect(wrapper.get('[role="status"]').text()).toContain('Aanvraag verstuurd')
    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
    wrapper.unmount()
  })

  it('has no active button when nothing is new', async () => {
    const { wrapper } = await show({ 'GET /api/app/update': [200, { data: idle }] }, false)
    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
  })

  it('asks for the password on 423 and then starts', async () => {
    const { wrapper } = await show({
      'GET /api/app/update': [200, { data: idle }],
      'POST /api/app/update': [423, { message: 'Bevestig je wachtwoord.' }],
    })
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.find('#confirm-password').exists()).toBe(true)
    wrapper.unmount()
  })

  it('offers a retry after a failed run', async () => {
    const { wrapper } = await show({ 'GET /api/app/update': [200, { data: { ...idle, run: failedRun } }] }, false)
    expect(wrapper.get('[role="alert"]').text()).toContain('De vorige versie draait weer')
    const button = wrapper.get('button')
    expect(button.text()).toBe('Opnieuw proberen')
    expect(button.attributes('disabled')).toBeUndefined()
  })

  it('does not claim to be up to date while a newer version is listed', async () => {
    const unchanged = { ...failedRun, state: 'ongewijzigd', step: 'klaar', trigger: 'aanvraag', message: 'Je draait al de nieuwste versie.' }
    const routes: Record<string, [number, unknown?]> = { 'GET /api/app/update': [200, { data: { ...idle, run: unchanged } }] }

    const { wrapper } = await show(routes, true)
    expect(wrapper.text()).not.toContain('Je draait al de nieuwste versie')
    expect(wrapper.text()).toContain('stond er nog geen nieuwe versie klaar')
    expect(wrapper.get('button').attributes('disabled')).toBeUndefined()

    const { wrapper: upToDate } = await show(routes, false)
    expect(upToDate.text()).toContain('Je draait al de nieuwste versie')
  })

  it('follows a running update until it succeeds and then tells the page', async () => {
    vi.useFakeTimers()
    const running = { state: 'bezig', step: 'starten', trigger: 'aanvraag', started_at: '2026-12-10T10:00:00Z', finished_at: null, message: 'Nieuwe versie wordt gestart.' }
    const done = { ...running, state: 'geslaagd', step: 'klaar', finished_at: '2026-12-10T10:02:00Z', message: 'Bijgewerkt en gezond.' }
    let answer: unknown = { data: { ...idle, run: running } }
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify(answer), { status: 200 })))
    const wrapper = mount(UpdatePanel, { props: { updateAvailable: true } })
    await flushPromises()
    expect(wrapper.get('[role="status"]').text()).toContain('wordt gestart')

    answer = { data: { ...idle, run: done } }
    await vi.advanceTimersByTimeAsync(3100)
    await flushPromises()
    expect(wrapper.text()).toContain('Bijgewerkt')
    wrapper.unmount()
  })

  it('shows a note when the host is not set up', async () => {
    const { wrapper } = await show({ 'GET /api/app/update': [200, { data: { supported: false, pending: false, run: null } }] })
    expect(wrapper.text()).toContain('nog niet ingericht')
    expect(wrapper.find('button').exists()).toBe(false)
  })
})
