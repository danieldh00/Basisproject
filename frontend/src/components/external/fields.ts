import type { ExternalCollection, ExternalField } from '@/api/externalSources'
import { formatDateTime } from '@/format'

/**
 * Turns a source's field description (/meta, ADR 0018) into table cells and form values, so screens need no code
 * per source. Contract units: `datetime` is epoch milliseconds, `duration` whole seconds.
 */
export type FormValue = string | boolean

const numberFormat = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 6 })

/** `125` → `2:05`, `3725` → `1:02:05`. */
export function formatDuration(seconds: number): string {
  const total = Math.max(0, Math.round(seconds))
  const hours = Math.floor(total / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const rest = String(total % 60).padStart(2, '0')
  return hours > 0 ? `${String(hours)}:${String(minutes).padStart(2, '0')}:${rest}` : `${String(minutes)}:${rest}`
}

/** Accepts `90`, `1:30` or `1:01:30` (seconds, m:ss, u:mm:ss); null when it is none of those. */
export function parseDuration(text: string): number | null {
  const trimmed = text.trim()
  if (!/^\d+(:\d{1,2}){0,2}$/.test(trimmed)) return null
  const parts = trimmed.split(':').map(Number)
  if (parts.slice(1).some((part) => part > 59)) return null
  return parts.reduce((sum, part) => sum * 60 + part, 0)
}

function stringify(value: unknown): string {
  if (typeof value === 'string') return value
  if (typeof value === 'number' || typeof value === 'boolean') return String(value)
  // JSON.stringify returns undefined for undefined and functions, despite its type.
  return value === undefined ? '' : JSON.stringify(value)
}

/** Display text for one value; empty for a missing value. Unknown types fall back to their raw text. */
export function formatValue(field: ExternalField, value: unknown): string {
  if (value === null || value === undefined) return ''
  switch (field.type) {
    case 'boolean':
      return value === true ? 'Ja' : value === false ? 'Nee' : stringify(value)
    case 'number':
    case 'integer':
      return typeof value === 'number' ? numberFormat.format(value) : stringify(value)
    case 'datetime':
      return typeof value === 'number' && Number.isFinite(value) ? formatDateTime(new Date(value).toISOString()) : stringify(value)
    case 'duration':
      return typeof value === 'number' ? formatDuration(value) : stringify(value)
    case 'enum':
      return field.options?.find((option) => option.value === value)?.label ?? stringify(value)
    default:
      return stringify(value)
  }
}

/** Value for an Excel cell: numbers stay numbers, the rest is the display text. */
export function exportValue(field: ExternalField, value: unknown): string | number | null {
  if (value === null || value === undefined) return null
  if ((field.type === 'number' || field.type === 'integer') && typeof value === 'number') return value
  return formatValue(field, value)
}

/** Table columns: the title field first, then short fields; long text and JSON stay in the panel. */
export function tableColumns(collection: ExternalCollection, max = 5): ExternalField[] {
  const short = collection.fields.filter((field) => field.known && field.type !== 'json' && field.type !== 'textarea')
  const title = short.find((field) => field.name === collection.title_field)
  const rest = short.filter((field) => field !== title)
  return [...(title ? [title] : []), ...rest].slice(0, max)
}

/** Title of a record: its title field, or its id. */
export function recordTitle(collection: ExternalCollection, data: Record<string, unknown>, remoteId: string): string {
  const value = collection.title_field === null ? undefined : data[collection.title_field]
  return typeof value === 'string' && value.trim() !== '' ? value : remoteId
}

const ZONE = 'Europe/Amsterdam'
const wallClock = new Intl.DateTimeFormat('sv-SE', {
  timeZone: ZONE, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})

/** Epoch ms → value for `<input type="datetime-local">` in Europe/Amsterdam, whatever zone the browser is in. */
export function toLocalInput(epochMs: number): string {
  return wallClock.format(new Date(epochMs)).replace(' ', 'T')
}

/** Amsterdam wall-clock time of an instant, read as if it were UTC (the zone offset is the difference). */
function wallClockAsUtc(epochMs: number): number {
  const [date = '', time = ''] = wallClock.format(new Date(epochMs)).split(' ')
  const [year = 0, month = 1, day = 1] = date.split('-').map(Number)
  const [hour = 0, minute = 0] = time.split(':').map(Number)
  return Date.UTC(year, month - 1, day, hour, minute)
}

/** `datetime-local` value (Europe/Amsterdam wall clock) → epoch ms; null if it is not a valid date and time. */
export function fromLocalInput(text: string): number | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(text)
  if (!match) return null
  const [, year, month, day, hour, minute, second] = match.map(Number)
  const asUtc = Date.UTC(year ?? 0, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0)
  if (!Number.isFinite(asUtc)) return null
  // Subtract the zone offset; a second pass settles the offset on the far side of a DST switch.
  let instant = asUtc - (wallClockAsUtc(asUtc) - asUtc)
  instant = asUtc - (wallClockAsUtc(instant) - instant)
  // No seconds in the input: Number(undefined) is NaN.
  return instant + (second !== undefined && Number.isFinite(second) ? second : 0) * 1000
}

/** `1234.5` → `1234,5`: as the table shows it, without the dots that split thousands. */
function toNumberInput(value: number): string {
  return String(value).replace('.', ',')
}

/** Reads a Dutch number: a comma for decimals, dots only between groups of three digits. Null when it is something else. */
export function parseNumber(text: string): number | null {
  const plain = /^[+-]?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/.test(text) ? text.replace(/\./g, '') : text
  return /^[+-]?(\d+(,\d*)?|,\d+)(e[+-]?\d+)?$/i.test(plain) ? Number(plain.replace(',', '.')) : null
}

/** Starting value of a form control for a field. */
export function toFormValue(field: ExternalField, value: unknown): FormValue {
  if (field.type === 'boolean') return value === true
  if (value === null || value === undefined) return ''
  if (field.type === 'datetime' && typeof value === 'number') return toLocalInput(value)
  if (field.type === 'duration' && typeof value === 'number') return formatDuration(value)
  if ((field.type === 'number' || field.type === 'integer') && typeof value === 'number') return toNumberInput(value)
  if (field.type === 'json') return JSON.stringify(value, null, 2)
  return stringify(value)
}

export type Parsed = { ok: true; value: unknown } | { ok: false; error: string }

/** Form control value → contract value. Empty means null; the source (via the backend) decides on required. */
export function fromFormValue(field: ExternalField, raw: FormValue): Parsed {
  if (field.type === 'boolean') return { ok: true, value: raw === true }
  const text = typeof raw === 'string' ? raw.trim() : ''
  if (text === '') return field.required ? { ok: false, error: 'Dit veld is verplicht.' } : { ok: true, value: null }
  switch (field.type) {
    case 'number': {
      const value = parseNumber(text)
      return value !== null && Number.isFinite(value) ? { ok: true, value } : { ok: false, error: 'Vul een getal in, met een komma voor decimalen.' }
    }
    case 'integer': {
      const value = parseNumber(text)
      return Number.isInteger(value) ? { ok: true, value } : { ok: false, error: 'Vul een geheel getal in.' }
    }
    case 'datetime': {
      const value = fromLocalInput(text)
      return value === null ? { ok: false, error: 'Vul een datum en tijd in.' } : { ok: true, value }
    }
    case 'duration': {
      const value = parseDuration(text)
      return value === null ? { ok: false, error: 'Vul een duur in als u:mm:ss, m:ss of seconden.' } : { ok: true, value }
    }
    case 'enum': {
      const option = field.options?.find((candidate) => String(candidate.value) === text)
      return option ? { ok: true, value: option.value } : { ok: false, error: 'Kies een waarde uit de lijst.' }
    }
    case 'json':
      try {
        return { ok: true, value: JSON.parse(text) as unknown }
      } catch {
        return { ok: false, error: 'Geen geldige JSON.' }
      }
    default:
      return { ok: true, value: typeof raw === 'string' ? raw : text }
  }
}

export interface Payload {
  data: Record<string, unknown>
  errors: Record<string, string>
}

/**
 * Data to send for the editable fields. With `original` (an update) only changed fields are sent, which keeps
 * a write small and avoids overwriting fields the owner did not touch. A control that still shows what it started with
 * is untouched, also when it cannot show the whole value (seconds, an empty yes/no, an option that no longer exists).
 */
export function buildPayload(fields: readonly ExternalField[], form: Record<string, FormValue>, original?: Record<string, unknown>): Payload {
  const data: Record<string, unknown> = {}
  const errors: Record<string, string> = {}
  for (const field of fields) {
    if (!field.editable) continue
    if (original && form[field.name] === toFormValue(field, original[field.name])) continue
    const parsed = fromFormValue(field, form[field.name] ?? '')
    if (!parsed.ok) {
      errors[field.name] = parsed.error
      continue
    }
    if (original && JSON.stringify(original[field.name] ?? null) === JSON.stringify(parsed.value)) continue
    data[field.name] = parsed.value
  }
  return { data, errors }
}
