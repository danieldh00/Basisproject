import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { makeProject } from '@/components/projects/__tests__/project-fixture'

import MonitorPanel from '../MonitorPanel.vue'

const id = '11111111-1111-4111-8111-111111111111'
const project = makeProject({ name: 'Shop' })
const detail = {
  id,
  name: 'Webshop',
  kind: 'http',
  project: { id: project.id, label: 'PRJ-0001 Shop' },
  state: 'down',
  state_since: '2026-12-21T05:00:00Z',
  last_checked_at: '2026-12-21T05:15:00Z',
  last_ok_at: null,
  last_error: 'timeout',
  last_latency_ms: 80,
  app_version: '2.1.0',
  uptime_24h: 90,
  uptime_7d: 99,
  muted_until: null,
  ssl_expires_at: null,
  url: 'https://shop.example/',
  enabled: true,
  expected_status: 200,
  min_level: 'critical',
  notify_emails: ['ops@example.com'],
  last_status: 500,
  details: [{ name: 'database', status: 'down', detail: 'no connection' }],
  logs_error: null,
  token: null,
  created_at: '2026-12-20T09:00:00Z',
  checks: [
    { checked_at: '2026-12-21T05:15:00Z', ok: false, state: 'down', status: null, latency_ms: null, error: 'timeout' },
    { checked_at: '2026-12-21T05:00:00Z', ok: true, state: 'up', status: 200, latency_ms: 80, error: null },
  ],
  incidents: [
    { id: '44444444-4444-4444-8444-444444444444', kind: 'down', title: 'Webshop is down', task_id: '55555555-5555-4555-8555-555555555555', occurrences: 2, first_seen_at: '2026-12-21T05:00:00Z', last_seen_at: '2026-12-21T05:15:00Z', resolved_at: null },
    { id: '66666666-6666-4666-8666-666666666666', kind: 'log', title: 'Payment failed', task_id: null, occurrences: 1, first_seen_at: '2026-12-21T04:00:00Z', last_seen_at: '2026-12-21T04:00:00Z', resolved_at: '2026-12-21T04:30:00Z' },
  ],
}

async function mountPanel(routes: Routes, monitorId: string | null = id) {
  const calls = stubFetch({ 'GET /api/projects': [200, { data: [project] }], ...routes })
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/status', name: 'monitors', component: stub },
      { path: '/status/nieuw', name: 'monitor-new', component: stub },
      { path: '/status/:monitorId', name: 'monitor', component: stub },
      { path: '/projecten/:id/melding/:reportId', name: 'project-report', component: stub },
    ],
  })
  await router.push('/status')
  const wrapper = mount(MonitorPanel, { props: monitorId === null ? {} : { monitorId }, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, router }
}

describe('MonitorPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the state, the error in words, the sub-checks, the incidents with their ticket and the latest checks', async () => {
    const { wrapper } = await mountPanel({ [`GET /api/monitors/${id}`]: [200, { data: detail }] })
    const text = wrapper.text()

    expect(wrapper.get('h2').text()).toBe('Webshop')
    expect(text).toContain('Niet bereikbaar')
    expect(text).toContain('Versie 2.1.0')
    expect(text).toContain('De applicatie antwoordde niet binnen 10 seconden.')
    expect(text).toContain('database: down (no connection)')
    expect(text).toContain('Storing: Webshop is down')
    expect(text).toContain('Log: Payment failed')
    expect(wrapper.findAll('.incidents a')).toHaveLength(1)
    expect(wrapper.findAll('.checks li')).toHaveLength(2)
    expect((wrapper.get('#monitor-naam').element as HTMLInputElement).value).toBe('Webshop')
    expect((wrapper.get('#monitor-mail').element as HTMLTextAreaElement).value).toBe('ops@example.com')
    // An http monitor has no token section.
    expect(wrapper.find('#monitor-toegang').exists()).toBe(false)
  })

  it('shows the token section and the log error of a health API', async () => {
    const health = { ...detail, kind: 'health', logs_error: 'forbidden', token: { hint: 'abcd', updated_at: '2026-12-21T05:00:00Z' }, checks: [], incidents: [], details: null, last_error: null }
    const { wrapper } = await mountPanel({ [`GET /api/monitors/${id}`]: [200, { data: health }] })
    expect(wrapper.text()).toContain('Logs ophalen lukt niet')
    expect(wrapper.text()).toContain('Nog niets gemeld.')
    expect(wrapper.find('#monitor-toegang').exists()).toBe(true)
    expect(wrapper.find('#monitor-niveau').exists()).toBe(true)
  })

  it('saves the changes and says a new check is queued', async () => {
    const { wrapper, calls } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: detail }],
      [`PATCH /api/monitors/${id}`]: [200, { data: detail }],
    })
    await wrapper.get('#monitor-naam').setValue('Webshop live')
    await wrapper.get('#monitor-mail').setValue('a@example.com, b@example.com')
    await wrapper.get('form.monitor-form').trigger('submit')
    await flushPromises()

    expect(calls).toContain(`PATCH /api/monitors/${id}`)
    expect(wrapper.text()).toContain('Opgeslagen. Een nieuwe controle staat klaar.')
    expect(wrapper.emitted('saved')).toBeTruthy()
  })

  it('asks for a new token after a new address, and promises no check without one', async () => {
    const health = { ...detail, kind: 'health', token: { hint: 'abcd', updated_at: '2026-12-21T05:00:00Z' } }
    const routes: Routes = { [`GET /api/monitors/${id}`]: [200, { data: health }], [`PATCH /api/monitors/${id}`]: [200, { data: { ...health, token: null } }] }
    const { wrapper } = await mountPanel(routes)
    expect(wrapper.find('#monitor-token').exists()).toBe(false)
    stubFetch({ ...routes, [`GET /api/monitors/${id}`]: [200, { data: { ...health, token: null } }] })
    await wrapper.get('#monitor-adres').setValue('https://new.example/health')
    await wrapper.get('form.monitor-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Het token hoorde bij het oude adres en is gewist')
    expect(wrapper.find('#monitor-token').exists()).toBe(true)
  })

  it('shows field errors from the server', async () => {
    const { wrapper } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: detail }],
      [`PATCH /api/monitors/${id}`]: [422, { message: 'Invalid', errors: { name: ['Deze naam bestaat al.'], url: ['Dit adres is niet toegestaan.'], notify_emails: ['Te veel adressen.'] } }],
    })
    await wrapper.get('form.monitor-form').trigger('submit')
    await flushPromises()

    const text = wrapper.text()
    expect(text).toContain('Deze naam bestaat al.')
    expect(text).toContain('Dit adres is niet toegestaan.')
    expect(text).toContain('Te veel adressen.')
    expect(wrapper.get('#monitor-naam').attributes('aria-invalid')).toBe('true')
  })

  it('queues a check right away', async () => {
    const { wrapper, calls } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: detail }],
      [`POST /api/monitors/${id}/check`]: [202, { queued: true }],
    })
    await wrapper.get('.status button').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/monitors/${id}/check`)
    expect(wrapper.text()).toContain('Controle staat klaar.')
  })

  it('shows why a check could not be queued', async () => {
    const { wrapper } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: detail }],
      [`POST /api/monitors/${id}/check`]: [429, { message: 'Too Many Attempts.' }],
    })
    await wrapper.get('.status button').trigger('click')
    await flushPromises()
    expect(wrapper.find('.status .form-error[role="alert"]').exists()).toBe(true)
  })

  it('asks before deleting, can be cancelled, and goes back to the list after deleting', async () => {
    const { wrapper, calls, router } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: detail }],
      [`DELETE /api/monitors/${id}`]: [204],
    })
    await router.push('/status/' + id)
    await wrapper.get('button.danger').trigger('click')
    expect(wrapper.get('.confirm').text()).toContain('verwijdert de monitor')
    const cancel = wrapper.findAll('.confirm button').find((button) => button.text() === 'Annuleren')
    await cancel?.trigger('click')
    expect(wrapper.find('.confirm').exists()).toBe(false)

    await wrapper.get('button.danger').trigger('click')
    await wrapper.get('.confirm .btn-danger').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/monitors/${id}`)
    expect(wrapper.emitted('deleted')?.[0]).toEqual([id])
    expect(router.currentRoute.value.name).toBe('monitors')
  })

  it('adds a monitor, switching the fields to the chosen kind, and opens it afterwards', async () => {
    const created = { ...detail, id: '77777777-7777-4777-8777-777777777777', kind: 'health' }
    const { wrapper, calls, router } = await mountPanel({ 'POST /api/monitors': [201, { data: created }] }, null)

    expect(wrapper.get('h2').text()).toBe('Nieuwe monitor')
    expect(wrapper.find('#monitor-niveau').exists()).toBe(true)
    expect(wrapper.text()).toContain('Na het toevoegen vul je hier het token')
    await wrapper.findAll('fieldset.kind input')[1]?.setValue(true)
    expect(wrapper.find('#monitor-status').exists()).toBe(true)
    await wrapper.findAll('fieldset.kind input')[0]?.setValue(true)

    await wrapper.get('#monitor-naam').setValue('Nieuwe app')
    await wrapper.get('#monitor-adres').setValue('https://nieuw.example/health')
    await wrapper.get('#monitor-project').setValue(project.id)
    await wrapper.get('form.monitor-form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/monitors')
    expect(router.currentRoute.value.params.monitorId).toBe(created.id)
  })

  it('reports a load error', async () => {
    const { wrapper } = await mountPanel({ [`GET /api/monitors/${id}`]: [404, { message: 'Not found' }] })
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('still works when the project list cannot be loaded', async () => {
    const { wrapper } = await mountPanel({
      'GET /api/projects': [500, { message: 'Server Error' }],
      [`GET /api/monitors/${id}`]: [200, { data: detail }],
    })
    expect(wrapper.findAll('#monitor-project option')).toHaveLength(1)
  })
})

describe('MonitorPanel maintenance and certificate', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('offers mute durations and sends the chosen end time', async () => {
    const { wrapper, calls } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: { ...detail, state: 'up', muted_until: null, ssl_expires_at: null } }],
      [`PATCH /api/monitors/${id}`]: [200, { data: { ...detail, muted_until: '2026-12-21T10:00:00Z' } }],
    })
    expect(wrapper.findAll('.mute button').map((button) => button.text())).toEqual(['1 uur', '4 uur', '24 uur'])

    await wrapper.findAll('.mute button')[1]?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`PATCH /api/monitors/${id}`)
    expect(wrapper.text()).toContain('Gedempt voor 4 uur')
  })

  it('shows the end of a mute with a button to lift it', async () => {
    const { wrapper, calls } = await mountPanel({
      [`GET /api/monitors/${id}`]: [200, { data: { ...detail, muted_until: '2026-12-21T10:00:00Z' } }],
      [`PATCH /api/monitors/${id}`]: [200, { data: { ...detail, muted_until: null } }],
    })
    expect(wrapper.get('.mute').text()).toContain('Gedempt tot')
    expect(wrapper.get('.mute button').text()).toBe('Dempen opheffen')

    await wrapper.get('.mute button').trigger('click')
    await flushPromises()
    expect(calls).toContain(`PATCH /api/monitors/${id}`)
    expect(wrapper.text()).toContain('Dempen opgeheven.')
  })

  it('warns when the certificate expires soon and stays calm otherwise', async () => {
    const soon = new Date(Date.now() + 3 * 86_400_000).toISOString().replace(/\.\d{3}Z$/, 'Z')
    const far = new Date(Date.now() + 60 * 86_400_000).toISOString().replace(/\.\d{3}Z$/, 'Z')
    const near = await mountPanel({ [`GET /api/monitors/${id}`]: [200, { data: { ...detail, ssl_expires_at: soon } }] })
    const warn = near.wrapper.findAll('p').find((p) => p.text().startsWith('Certificaat verloopt op'))
    expect(warn?.classes()).toContain('form-error')
    expect(warn?.text()).toMatch(/nog [23] dagen/)

    const quiet = await mountPanel({ [`GET /api/monitors/${id}`]: [200, { data: { ...detail, ssl_expires_at: far } }] })
    const calm = quiet.wrapper.findAll('p').find((p) => p.text().startsWith('Certificaat verloopt op'))
    expect(calm?.classes()).not.toContain('form-error')

    const expired = await mountPanel({ [`GET /api/monitors/${id}`]: [200, { data: { ...detail, ssl_expires_at: '2026-12-01T00:00:00Z' } }] })
    expect(expired.wrapper.text()).toContain('(verlopen)')
  })
})

