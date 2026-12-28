import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import {
  checkMonitorNow,
  createMonitor,
  deleteMonitor,
  deleteMonitorToken,
  errorLabel,
  fetchMonitor,
  listMonitors,
  setMonitorToken,
  worstState,
  type Monitor,
} from '../monitors'

const id = '11111111-1111-4111-8111-111111111111'
const projectId = '22222222-2222-4222-8222-222222222222'

/** What a member gets: no address, mail addresses or token. */
const memberView = {
  id,
  name: 'Webshop',
  kind: 'health',
  project: { id: projectId, label: 'PRJ-0001 Shop' },
  state: 'up',
  state_since: '2026-12-21T05:00:00Z',
  last_checked_at: '2026-12-21T05:15:00Z',
  last_ok_at: '2026-12-21T05:15:00Z',
  last_error: null,
  last_latency_ms: 120,
  app_version: '1.2.3',
  uptime_24h: 99.9,
  uptime_7d: 100,
  muted_until: null,
  ssl_expires_at: null,
}
const ownerView = {
  ...memberView,
  url: 'https://shop.example/health',
  enabled: true,
  expected_status: 200,
  min_level: 'critical',
  notify_emails: ['ops@example.com'],
  last_status: 200,
  details: [{ name: 'database', status: 'ok', detail: null }],
  logs_error: null,
  token: { hint: 'cdef', updated_at: '2026-12-21T05:00:00Z' },
  created_at: '2026-12-20T05:00:00Z',
}

describe('monitors api', () => {
  it('reads the owner view and the smaller member view', async () => {
    const client = fakeApi({ 'GET /api/monitors': [200, { data: [ownerView] }] })
    await expect(listMonitors(client)).resolves.toMatchObject([{ name: 'Webshop', url: 'https://shop.example/health', token: { hint: 'cdef' } }])

    const member = fakeApi({ 'GET /api/monitors': [200, { data: [memberView] }] })
    const [monitor] = await listMonitors(member)
    expect(monitor?.url).toBeUndefined()
    expect(monitor?.notify_emails).toBeUndefined()
  })

  it('refuses an answer that does not follow the contract', async () => {
    const client = fakeApi({ 'GET /api/monitors': [200, { data: [{ ...memberView, state: 'on fire' }] }] })
    await expect(listMonitors(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('manages a monitor, its token and a check', async () => {
    const detail = { ...ownerView, checks: [{ checked_at: '2026-12-21T05:15:00Z', ok: true, state: 'up', status: 200, latency_ms: 120, error: null }], incidents: [] }
    const base = `/api/monitors/${id}`
    const client = fakeApi({
      [`GET ${base}`]: [200, { data: detail }],
      'POST /api/monitors': [201, { data: ownerView }],
      [`PUT ${base}/credentials`]: [200, { data: ownerView }],
      [`DELETE ${base}/credentials`]: [204],
      [`POST ${base}/check`]: [202, { queued: true }],
      [`DELETE ${base}`]: [204],
    })
    await expect(fetchMonitor(id, client)).resolves.toMatchObject({ checks: [{ ok: true }], incidents: [] })
    await expect(
      createMonitor({ name: 'Webshop', kind: 'health', url: 'https://shop.example/health', project_id: null, enabled: true, expected_status: 200, min_level: 'critical', notify_emails: [] }, client),
    ).resolves.toMatchObject({ id })
    await expect(setMonitorToken(id, { token: 'x'.repeat(40) }, client)).resolves.toMatchObject({ id })
    await expect(deleteMonitorToken(id, client)).resolves.toBeUndefined()
    await expect(checkMonitorNow(id, client)).resolves.toBeUndefined()
    await expect(deleteMonitor(id, client)).resolves.toBeUndefined()
  })

  it('names the worst state first and knows every error code', () => {
    const make = (state: Monitor['state']): Monitor => ({ ...memberView, kind: 'health', state })
    expect(worstState([])).toBeNull()
    expect(worstState([make('up'), make('up')])).toBe('up')
    expect(worstState([make('up'), make('degraded')])).toBe('degraded')
    expect(worstState([make('unknown'), make('degraded'), make('down')])).toBe('down')
    // One that is switched off is not checked, so its state says nothing.
    const off = { ...make('unknown'), enabled: false }
    expect(worstState([make('up'), off])).toBe('up')
    expect(worstState([off])).toBeNull()
    expect(errorLabel(null)).toBeNull()
    expect(errorLabel('timeout')).toContain('10 seconden')
    expect(errorLabel('from_the_future')).toBe('Fout (from_the_future).')
  })
})
