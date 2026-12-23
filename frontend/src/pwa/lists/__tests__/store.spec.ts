import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

vi.mock('../../state', () => ({ offline: { value: false } }))

import { addItem, clearLists, flush, pending, refusedLine, removeItem, setDone, statusLine, view } from '../store'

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
    expect(refusedLine.value).toBe('1 wijziging is niet opgeslagen. Kijk het lijstje na.')
    vi.advanceTimersByTime(8_000)
    expect(refusedLine.value).toBeNull()
  })

  it('removing what is gone already needs no line', async () => {
    removeItem('22222222-2222-4222-8222-222222222222')
    const mutationId = JSON.parse(localStorage.getItem('lijstjes:queue') ?? '[]')[0].id as string
    stubFetch({ 'POST /api/lists/sync': [200, { results: [{ id: mutationId, status: 'dropped', reason: 'gone' }], data: snapshot() }] })
    await flush()
    expect(pending.value).toBe(0)
    expect(refusedLine.value).toBeNull()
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

describe('two tabs on one storage', () => {
  const KEY = 'lijstjes:queue'
  const other = { id: '33333333-3333-4333-8333-333333333333', type: 'add_item', item_id: '44444444-4444-4444-8444-444444444444', list_id: L, name: 'Brood' }
  const stored = (): { id: string }[] => JSON.parse(localStorage.getItem(KEY) ?? '[]') as { id: string }[]
  /** Writes as another tab does: this tab only gets the event. */
  function otherTabWrites(queue: unknown[] | null): void {
    const oldValue = localStorage.getItem(KEY)
    if (queue === null) localStorage.removeItem(KEY)
    else localStorage.setItem(KEY, JSON.stringify(queue))
    window.dispatchEvent(new StorageEvent('storage', { key: KEY, oldValue, newValue: localStorage.getItem(KEY) }))
  }

  beforeEach(() => {
    vi.useFakeTimers()
    clearLists()
  })
  afterEach(() => {
    clearLists()
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('a change here keeps the change that waits from the other tab, also when its event did not come yet', () => {
    localStorage.setItem(KEY, JSON.stringify([other]))
    addItem(L, 'Melk')
    expect(stored()).toHaveLength(2)
    expect(pending.value).toBe(2)
  })

  it('takes over new changes of the other tab and drops what was confirmed there', () => {
    addItem(L, 'Melk')
    const mine = stored()
    otherTabWrites([...mine, other])
    expect(pending.value).toBe(2)

    otherTabWrites([])
    expect(pending.value).toBe(0)
    addItem(L, 'Kaas')
    expect(stored()).toHaveLength(1)
  })

  it('is empty after signing out in the other tab', () => {
    addItem(L, 'Melk')
    otherTabWrites(null)
    expect(pending.value).toBe(0)
  })
})
