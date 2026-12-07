import type { ExternalChange, ExternalCollection, ExternalRecord, ExternalSource, RecordPage } from '@/api/externalSources'

/** Fixtures for external sources: a books source with one writable and one read-only collection. */
export const sourceId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const at = '2026-12-06T12:00:00Z'

export function makeSource(overrides: Partial<ExternalSource> = {}): ExternalSource {
  return {
    id: sourceId,
    name: 'Boeken',
    base_url: 'https://boeken.example.test',
    secret_ref: 'boeken',
    enabled: true,
    contract_version: '1.0.0',
    app_name: 'Boekenapp',
    app_version: '2.1',
    last_sync_at: at,
    sync_attempted_at: at,
    sync_error: null,
    created_at: at,
    updated_at: at,
    collections: [
      { name: 'books', label: 'Boeken', writable: true, creatable: true, deletable: true, count: 2, synced_at: at },
      { name: 'authors', label: 'Auteurs', writable: false, creatable: false, deletable: false, count: 1, synced_at: at },
    ],
    open_changes: { pending: 0, conflict: 0, failed: 0 },
    credentials: { stored: false, hint: null, access: false, updated_at: null },
    ...overrides,
  }
}

export const books: ExternalCollection = {
  name: 'books',
  label: 'Boeken',
  writable: true,
  creatable: true,
  deletable: true,
  count: 2,
  synced_at: at,
  title_field: 'title',
  contract_version: '1.0.0',
  fields: [
    { name: 'title', label: 'Titel', type: 'text', known: true, editable: true, required: true, maxLength: 200 },
    { name: 'pages', label: 'Pagina\'s', type: 'integer', known: true, editable: true, required: false },
    { name: 'read', label: 'Gelezen', type: 'boolean', known: true, editable: true, required: false },
    { name: 'genre', label: 'Genre', type: 'enum', known: true, editable: true, required: false, options: [{ value: 'sf', label: 'Sciencefiction' }, { value: 'roman', label: 'Roman' }] },
    { name: 'listen', label: 'Luisterduur', type: 'duration', known: true, editable: false, required: false },
    { name: 'notes', label: 'Notities', type: 'textarea', known: true, editable: true, required: false },
    { name: 'stars', label: 'Sterren', type: 'stars', known: false, editable: false, required: false },
  ],
}

export function makeChange(overrides: Partial<ExternalChange> = {}): ExternalChange {
  return {
    id: '0193a1c2-7d4e-7f00-8a00-0000000000c1',
    collection: 'books',
    remote_id: 'b1',
    action: 'update',
    payload: { title: 'Nieuw' },
    base_version: 3,
    status: 'pending',
    error: null,
    message: null,
    request_id: '0193a1c2-7d4e-7f00-8a00-0000000000d1',
    processed_at: null,
    created_at: at,
    ...overrides,
  }
}

export function makeRecord(overrides: Partial<ExternalRecord> = {}): ExternalRecord {
  return {
    remote_id: 'b1',
    version: 3,
    deleted: false,
    data: { title: 'Dune', pages: 412, read: true, genre: 'sf', listen: 3725, notes: null, stars: 5 },
    synced_at: at,
    change: null,
    ...overrides,
  }
}

export function makePage(records: ExternalRecord[], collection: ExternalCollection = books): RecordPage {
  return { data: records, collection, meta: { page: 1, per_page: 25, total: records.length, last_page: 1 } }
}
