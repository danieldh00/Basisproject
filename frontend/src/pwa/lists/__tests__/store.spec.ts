import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

vi.mock('../../state', () => ({ offline: { value: false } }))

import { addItem, clearLists, flush, pending, setDone, statusLine, view } from '../store'

const L = '11111111-1111-4111-8111-111111111111'
const snapshot = (items: unknown[] = []) => ({
  lists: [{ id: L, name: 'Boodschappen', position: 1, templates_enabled: false, stores_enabled: false, owner_id: L, can_manage: true, shared_with: [], open_count: 0, done_count: 0 }],
  items: { [L]: items },
  stores: {},
  templates: {},
  history: {},
  products: {},
  synced_at: '2026-12-21T10:00:00Z',
})

describe('offline queue', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    clearLists()
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('keeps changes in the queue when the request fails and sends them when it works', async () => {
    stubFetch({ 'GET /api/lists/content': [200, { data: snapshot() }] })
    await flush()
    expect(view.value?.lists).toHaveLength(1)

    // No answer for the sync: the item stays in the queue and in the view, the status line says so.
    stubFetch({ 'POST /api/lists/sync': [500, { message: 'down' }] })
    const item = addItem(L, 'Melk')
    await flush()
    expect(pending.value).toBe(1)
    expect(statusLine.value).toBe('Synchroniseren mislukt — 1 wijziging wacht')
    expect(view.value?.items[L]?.[0]?.name).toBe('Melk')

    // The same queue goes out again; the answer clears it and the server copy becomes the base.
    const mutationId = JSON.parse(localStorage.getItem('lijstjes:queue') ?? '[]')[0].id as string
    stubFetch({
      'POST /api/lists/sync': [200, {
        results: [{ id: mutationId, status: 'ok' }],
        data: snapshot([{ id: item, name: 'Melk', note: '', store: null, status: 'open', position: 1000, due_date: null, completed_at: null, version: 1 }]),
      }],
    })
    await flush()
    expect(pending.value).toBe(0)
    expect(statusLine.value).toBeNull()
    expect(view.value?.items[L]).toHaveLength(1)
  })

  it('a dropped mutation leaves the queue instead of failing for ever', async () => {
    stubFetch({ 'GET /api/lists/content': [200, { data: snapshot() }] })
    await flush()
    setDone('22222222-2222-4222-8222-222222222222', true)
    const mutationId = JSON.parse(localStorage.getItem('lijstjes:queue') ?? '[]')[0].id as string
    stubFetch({ 'POST /api/lists/sync': [200, { results: [{ id: mutationId, status: 'dropped', reason: 'gone' }], data: snapshot() }] })
    await flush()
    expect(pending.value).toBe(0)
  })
  it('an answer that arrives after sign-out does not bring the lists back', async () => {
    stubFetch({ 'GET /api/lists/content': [200, { data: snapshot() }] })
    const running = flush()
    clearLists()
    await running
    expect(view.value).toBeNull()
    expect(localStorage.getItem('lijstjes:base')).toBeNull()
  })
})
