import type { Page } from '@playwright/test'

/**
 * Mocked external sources API (ADR 0018): two sources, a writable collection with many field types and a
 * read-only one. Writes become a pending change, like the real queue before it has run.
 */
export const bookSourceId = '0193a1c2-7d4e-7f00-8e00-000000000001'
export const noteSourceId = '0193a1c2-7d4e-7f00-8e00-000000000002'
const at = '2026-12-06T11:40:00Z'

interface MockRecord {
  remote_id: string
  version: number
  deleted: boolean
  data: Record<string, unknown>
  synced_at: string
  change: Record<string, unknown> | null
}

const bookFields = [
  { name: 'title', label: 'Titel', type: 'text', known: true, editable: true, required: true, maxLength: 200 },
  { name: 'author', label: 'Auteur', type: 'reference', known: true, editable: true, required: false, collection: 'authors' },
  { name: 'pages', label: "Pagina's", type: 'integer', known: true, editable: true, required: false, min: 1 },
  { name: 'read', label: 'Gelezen', type: 'boolean', known: true, editable: true, required: false },
  { name: 'genre', label: 'Genre', type: 'enum', known: true, editable: true, required: false, options: [{ value: 'sf', label: 'Sciencefiction' }, { value: 'novel', label: 'Roman' }, { value: 'history', label: 'Geschiedenis' }] },
  { name: 'listen', label: 'Luisterduur', type: 'duration', known: true, editable: false, required: false },
  { name: 'finished', label: 'Uitgelezen op', type: 'datetime', known: true, editable: true, required: false },
  { name: 'notes', label: 'Notities', type: 'textarea', known: true, editable: true, required: false },
  { name: 'tags', label: 'Labels', type: 'json', known: true, editable: true, required: false },
  { name: 'stars', label: 'Sterren', type: 'stars', known: false, editable: false, required: false },
]

function sampleBooks(): MockRecord[] {
  const titles = ['Dune', 'De avonden', 'Max Havelaar', 'Een lang verhaal over een heel lange titel die niet past', 'Sapiens', 'Het diner']
  return titles.map((title, index) => ({
    remote_id: `b${String(index + 1)}`,
    version: 10 + index,
    deleted: false,
    data: { title, author: 'a1', pages: 200 + index * 37, read: index % 2 === 0, genre: index % 3 === 0 ? 'sf' : 'novel', listen: 3600 + index * 125, finished: Date.UTC(2026, 10, 1 + index, 19, 30), notes: null, tags: ['leeslijst'], stars: index },
    synced_at: at,
    change: null,
  }))
}

export interface ExternalState {
  books: MockRecord[]
}

function collections(state: ExternalState) {
  return [
    { name: 'books', label: 'Boeken', writable: true, creatable: true, deletable: true, count: state.books.filter((b) => !b.deleted).length, synced_at: at },
    { name: 'authors', label: 'Auteurs', writable: false, creatable: false, deletable: false, count: 1, synced_at: at },
  ]
}

function sources(state: ExternalState) {
  const base = { contract_version: '1.0.0', enabled: true, last_sync_at: at, sync_attempted_at: at, sync_error: null, created_at: at, updated_at: at, open_changes: { pending: 0, conflict: 0, failed: 0 }, credentials: { stored: true, hint: 'abcd', access: false, updated_at: at } }
  return [
    { ...base, id: bookSourceId, name: 'Boekenkast', base_url: 'https://boeken.example.test', secret_ref: 'boekenkast', app_name: 'Boekenapp', app_version: '2.1', collections: collections(state) },
    { ...base, id: noteSourceId, name: 'Notities', base_url: 'https://notities.example.test', secret_ref: 'notities', app_name: null, app_version: null, last_sync_at: null, sync_error: 'unreachable', collections: [] },
  ]
}

function collectionMeta(state: ExternalState, name: string) {
  const summary = collections(state).find((c) => c.name === name)
  if (!summary) return null
  const fields = name === 'books' ? bookFields : [{ name: 'name', label: 'Naam', type: 'text', known: true, editable: false, required: true }]
  return { ...summary, title_field: name === 'books' ? 'title' : 'name', contract_version: '1.0.0', fields }
}

export async function mockExternalSources(page: Page): Promise<ExternalState> {
  const state: ExternalState = { books: sampleBooks() }
  const authors: MockRecord[] = [{ remote_id: 'a1', version: 1, deleted: false, data: { name: 'Frank Herbert' }, synced_at: at, change: null }]
  const pending = (action: string, remoteId: string | null, payload: unknown) => ({
    id: `0193a1c2-7d4e-7f00-8f00-${String(Date.now()).padStart(12, '0').slice(-12)}`,
    collection: 'books', remote_id: remoteId, action, payload, base_version: null, status: 'pending', error: null, message: null,
    request_id: '0193a1c2-7d4e-7f00-8f00-0000000000aa', processed_at: null, created_at: at,
  })

  await page.route(/\/api\/external-sources(\/.*)?(\?.*)?$/, async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const parts = url.pathname.split('/').slice(3).map(decodeURIComponent)
    const [sourceId, section, collection, recordsWord, remoteId] = parts
    const method = request.method()
    const list = sources(state)
    if (sourceId === undefined) return route.fulfill({ json: { data: list } })
    const source = list.find((s) => s.id === sourceId)
    if (!source) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    if (section === undefined) return route.fulfill({ json: { data: source } })
    if (section === 'changes') return route.fulfill({ json: { data: [] } })
    if (section === 'sync') return route.fulfill({ status: 202, json: { data: source } })
    if (section !== 'collections' || collection === undefined || recordsWord !== 'records') return route.fulfill({ status: 404, json: {} })
    const meta = collectionMeta(state, collection)
    if (!meta) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    const rows = collection === 'books' ? state.books : authors
    if (method === 'GET' && remoteId === undefined) {
      const q = (url.searchParams.get('q') ?? '').toLowerCase()
      const deleted = url.searchParams.get('deleted') === '1'
      const perPage = Number(url.searchParams.get('per_page') ?? 25)
      const pageNumber = Number(url.searchParams.get('page') ?? 1)
      const found = rows.filter((r) => r.deleted === deleted && JSON.stringify(r.data).toLowerCase().includes(q))
      return route.fulfill({
        json: {
          data: found.slice((pageNumber - 1) * perPage, pageNumber * perPage),
          collection: meta,
          meta: { page: pageNumber, per_page: perPage, total: found.length, last_page: Math.max(1, Math.ceil(found.length / perPage)) },
        },
      })
    }
    const record = rows.find((r) => r.remote_id === remoteId)
    if (method === 'GET') return record ? route.fulfill({ json: { data: record } }) : route.fulfill({ status: 404, json: { message: 'Not found.' } })
    const body = (request.postDataJSON() ?? {}) as { data?: Record<string, unknown> }
    if (method === 'POST') return route.fulfill({ status: 202, json: { data: pending('create', null, body.data) } })
    if (!record) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    const change = pending(method === 'DELETE' ? 'delete' : 'update', record.remote_id, body.data ?? null)
    record.change = change
    return route.fulfill({ status: 202, json: { data: change } })
  })
  return state
}
