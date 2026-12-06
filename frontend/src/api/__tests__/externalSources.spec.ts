import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { makeChange, makePage, makeRecord, makeSource, sourceId } from '@/components/external/__tests__/source-fixture'

import { ApiContractError } from '../errors'
import {
  createRecord,
  createSource,
  deleteRecord,
  deleteSource,
  dismissChange,
  fetchRecord,
  fetchSource,
  listChanges,
  listRecords,
  listSources,
  retryChange,
  sourceErrorLabel,
  startSourceSync,
  updateRecord,
  updateSource,
} from '../externalSources'

const base = `/api/external-sources/${sourceId}`
const records = `${base}/collections/books/records`

describe('external sources api', () => {
  it('manages sources', async () => {
    const source = makeSource()
    const client = fakeApi({
      'GET /api/external-sources': [200, { data: [source] }],
      [`GET ${base}`]: [200, { data: source }],
      'POST /api/external-sources': [201, { data: source }],
      [`PATCH ${base}`]: [200, { data: { ...source, enabled: false } }],
      [`DELETE ${base}`]: [204],
      [`POST ${base}/sync`]: [202, { data: source }],
    })
    await expect(listSources(client)).resolves.toEqual([source])
    await expect(fetchSource(sourceId, client)).resolves.toEqual(source)
    await expect(createSource({ name: 'Boeken', base_url: 'https://x.test', secret_ref: 'boeken' }, client)).resolves.toEqual(source)
    await expect(updateSource(sourceId, { enabled: false }, client)).resolves.toMatchObject({ enabled: false })
    await expect(deleteSource(sourceId, client)).resolves.toBeUndefined()
    await expect(startSourceSync(sourceId, client)).resolves.toEqual(source)
  })

  it('reads records with paging, search and the deleted filter', async () => {
    const page = makePage([makeRecord()])
    const client = fakeApi({
      [`GET ${records}?q=dune&page=2&per_page=100&deleted=1&sort=title&dir=asc`]: [200, page],
      [`GET ${records}`]: [200, page],
      [`GET ${records}/b%3A1`]: [200, { data: makeRecord({ remote_id: 'b:1' }) }],
    })
    await expect(listRecords(sourceId, 'books', { q: 'dune', page: 2, perPage: 100, deleted: true, sort: 'title', dir: 'asc' }, client)).resolves.toEqual(page)
    await expect(listRecords(sourceId, 'books', {}, client)).resolves.toEqual(page)
    await expect(fetchRecord(sourceId, 'books', 'b:1', client)).resolves.toMatchObject({ remote_id: 'b:1' })
  })

  it('queues writes and handles changes', async () => {
    const change = makeChange()
    const client = fakeApi({
      [`POST ${records}`]: [202, { data: { ...change, action: 'create', remote_id: null } }],
      [`PUT ${records}/b1`]: [202, { data: change }],
      [`DELETE ${records}/b1`]: [202, { data: { ...change, action: 'delete' } }],
      [`GET ${base}/changes`]: [200, { data: [change] }],
      [`POST ${base}/changes/${change.id}/retry`]: [202, { data: change }],
      [`DELETE ${base}/changes/${change.id}`]: [204],
    })
    await expect(createRecord(sourceId, 'books', { title: 'Dune' }, client)).resolves.toMatchObject({ action: 'create' })
    await expect(updateRecord(sourceId, 'books', 'b1', 3, { title: 'Nieuw' }, client)).resolves.toEqual(change)
    await expect(deleteRecord(sourceId, 'books', 'b1', 3, client)).resolves.toMatchObject({ action: 'delete' })
    await expect(listChanges(sourceId, client)).resolves.toEqual([change])
    await expect(retryChange(sourceId, change.id, client)).resolves.toEqual(change)
    await expect(dismissChange(sourceId, change.id, client)).resolves.toBeUndefined()
  })

  it('rejects answers that break the contract and labels error codes', async () => {
    const client = fakeApi({ 'GET /api/external-sources': [200, { data: [{ id: 'x' }] }] })
    await expect(listSources(client)).rejects.toBeInstanceOf(ApiContractError)
    expect(sourceErrorLabel(null)).toBeNull()
    expect(sourceErrorLabel('no_secret')).toContain('Geen geheim')
    expect(sourceErrorLabel('nieuw')).toBe('Fout bij de bron (nieuw).')
  })
})
