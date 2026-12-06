import { ApiError } from '@/api/errors'
import { listRecords, type RecordQuery } from '@/api/externalSources'

import { exportValue } from './fields'
import { buildXlsx, downloadXlsx, type Cell } from './xlsx'

/** Upper bound of pages per export: 80 pages leaves room within the read limit (120 a minute) for the list's own polling. */
export const MAX_EXPORT_PAGES = 80

/** Fetches every page of the current view (search and deleted filter) and offers it as an .xlsx file. */
export async function exportCollection(sourceId: string, sourceName: string, collection: string, query: RecordQuery): Promise<number> {
  // Paged on the record id: a changed record never moves between pages. Records created or deleted during the
  // export can still shift the pages (a double or a gap); acceptable for a personal export.
  const stable: RecordQuery = { ...query, sort: '_id', dir: 'asc' }
  const first = await listRecords(sourceId, collection, { ...stable, page: 1, perPage: 100 })
  if (first.meta.last_page > MAX_EXPORT_PAGES) {
    throw new ApiError('export too large', 413, `Deze weergave heeft meer dan ${String(MAX_EXPORT_PAGES * 100)} records. Verfijn de zoekopdracht en exporteer opnieuw.`)
  }
  const records = [...first.data]
  for (let page = 2; page <= first.meta.last_page; page++) {
    records.push(...(await listRecords(sourceId, collection, { ...stable, page, perPage: 100 })).data)
  }
  const fields = first.collection.fields
  const header = ['Id', ...fields.map((field) => field.label), 'Versie', 'Verwijderd']
  const rows: Cell[][] = records.map((record) => [
    record.remote_id,
    ...fields.map((field) => exportValue(field, record.data[field.name])),
    record.version,
    record.deleted ? 'Ja' : 'Nee',
  ])
  const day = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Amsterdam' }).format(new Date())
  const safe = (text: string): string => text.replace(/[^\p{L}\p{N}_-]+/gu, '-').replace(/^-|-$/g, '') || 'export'
  downloadXlsx(`${safe(sourceName)}-${safe(first.collection.label)}-${day}.xlsx`, buildXlsx(first.collection.label, header, rows))
  return records.length
}
