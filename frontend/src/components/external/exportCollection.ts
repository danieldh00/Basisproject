import { listRecords, type RecordQuery } from '@/api/externalSources'

import { exportValue } from './fields'
import { buildXlsx, downloadXlsx, type Cell } from './xlsx'

/** Fetches every page of the current view (search and deleted filter) and offers it as an .xlsx file. */
export async function exportCollection(sourceId: string, sourceName: string, collection: string, query: RecordQuery): Promise<number> {
  const first = await listRecords(sourceId, collection, { ...query, page: 1, perPage: 100 })
  const records = [...first.data]
  for (let page = 2; page <= first.meta.last_page; page++) {
    records.push(...(await listRecords(sourceId, collection, { ...query, page, perPage: 100 })).data)
  }
  const fields = first.collection.fields
  const header = ['Id', ...fields.map((field) => field.label), 'Versie', 'Verwijderd']
  const rows: Cell[][] = records.map((record) => [
    record.remote_id,
    ...fields.map((field) => exportValue(field, record.data[field.name])),
    record.version,
    record.deleted ? 'Ja' : 'Nee',
  ])
  const day = new Date().toISOString().slice(0, 10)
  const safe = (text: string): string => text.replace(/[^\p{L}\p{N}_-]+/gu, '-').replace(/^-|-$/g, '') || 'export'
  downloadXlsx(`${safe(sourceName)}-${safe(first.collection.label)}-${day}.xlsx`, buildXlsx(first.collection.label, header, rows))
  return records.length
}
