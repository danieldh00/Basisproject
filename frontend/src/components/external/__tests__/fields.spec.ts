import { describe, expect, it } from 'vitest'

import { buildPayload, formatDuration, formatValue, fromFormValue, fromLocalInput, parseDuration, recordTitle, tableColumns, toFormValue, toLocalInput } from '../fields'

import { books } from './source-fixture'

const field = (name: string) => {
  const found = books.fields.find((candidate) => candidate.name === name)
  if (!found) throw new Error(name)
  return found
}

describe('external source fields', () => {
  it('formats and parses durations', () => {
    expect(formatDuration(125)).toBe('2:05')
    expect(formatDuration(3725)).toBe('1:02:05')
    expect(parseDuration('90')).toBe(90)
    expect(parseDuration('1:30')).toBe(90)
    expect(parseDuration('1:01:30')).toBe(3690)
    expect(parseDuration('1:75')).toBeNull()
    expect(parseDuration('abc')).toBeNull()
  })

  it('formats values per type, and unknown types as raw text', () => {
    expect(formatValue(field('read'), true)).toBe('Ja')
    expect(formatValue(field('read'), false)).toBe('Nee')
    expect(formatValue(field('genre'), 'sf')).toBe('Sciencefiction')
    expect(formatValue(field('genre'), 'onbekend')).toBe('onbekend')
    expect(formatValue(field('listen'), 3725)).toBe('1:02:05')
    expect(formatValue(field('pages'), 1234)).toBe('1.234')
    expect(formatValue(field('stars'), { n: 5 })).toBe('{"n":5}')
    expect(formatValue(field('title'), null)).toBe('')
    expect(formatValue({ ...field('title'), type: 'datetime' }, Date.UTC(2026, 11, 6, 11, 40))).toContain('12:40')
  })

  it('puts the title field first and leaves long text and unknown types out of the table', () => {
    expect(tableColumns(books).map((column) => column.name)).toEqual(['title', 'pages', 'read', 'genre', 'listen'])
    expect(tableColumns({ ...books, title_field: 'genre' }, 2).map((column) => column.name)).toEqual(['genre', 'title'])
    expect(recordTitle(books, { title: 'Dune' }, 'b1')).toBe('Dune')
    expect(recordTitle(books, { title: '  ' }, 'b1')).toBe('b1')
  })

  it('round-trips form values', () => {
    expect(toFormValue(field('read'), undefined)).toBe(false)
    expect(toFormValue(field('listen'), 90)).toBe('1:30')
    expect(toFormValue({ ...field('notes'), type: 'json' }, { a: 1 })).toBe('{\n  "a": 1\n}')
    expect(fromFormValue(field('pages'), '12')).toEqual({ ok: true, value: 12 })
    expect(fromFormValue(field('pages'), '1.5')).toMatchObject({ ok: false })
    expect(fromFormValue({ ...field('pages'), type: 'number' }, '1,5')).toEqual({ ok: true, value: 1.5 })
    expect(fromFormValue(field('genre'), 'roman')).toEqual({ ok: true, value: 'roman' })
    expect(fromFormValue(field('genre'), 'x')).toMatchObject({ ok: false })
    expect(fromFormValue(field('title'), ' ')).toEqual({ ok: false, error: 'Dit veld is verplicht.' })
    expect(fromFormValue(field('notes'), '')).toEqual({ ok: true, value: null })
    expect(fromFormValue({ ...field('notes'), type: 'json' }, '{')).toMatchObject({ ok: false })
    expect(fromFormValue({ ...field('notes'), type: 'json' }, '[1]')).toEqual({ ok: true, value: [1] })
    const local = toFormValue({ ...field('title'), type: 'datetime' }, Date.UTC(2026, 11, 6, 11, 40))
    expect(fromFormValue({ ...field('title'), type: 'datetime', required: false }, local)).toEqual({ ok: true, value: Date.UTC(2026, 11, 6, 11, 40) })
  })

  it('reads and shows numbers the Dutch way', () => {
    const number = { ...field('pages'), type: 'number' }
    expect(fromFormValue(field('pages'), '10.000')).toEqual({ ok: true, value: 10_000 })
    expect(fromFormValue(number, '1.250')).toEqual({ ok: true, value: 1250 })
    expect(fromFormValue(number, '-1.250.000,75')).toEqual({ ok: true, value: -1_250_000.75 })
    expect(['1.5', '10.00', '0.125', '1,2,3', '0x10', 'abc'].filter((text) => fromFormValue(number, text).ok)).toEqual([])
    expect(fromFormValue(field('pages'), '1,5')).toMatchObject({ ok: false })
    const values = [0, 1.25, -0.5, 10_000, 1.5e-7, 1e21]
    expect(values.map((value) => fromFormValue(number, toFormValue(number, value)))).toEqual(values.map((value) => ({ ok: true, value })))
    expect(toFormValue(number, 1.25)).toBe('1,25')
  })

  it('leaves out a field nobody touched, also when its control cannot show the whole value', () => {
    const make = (type: string, extra: object = {}) => ({ ...field('notes'), type, ...extra })
    const samples: [ReturnType<typeof make>, unknown][] = [
      [make('datetime'), 1_766_800_123_456], [make('boolean'), null], [make('text'), ''], [make('text', { required: true }), ''],
      [make('duration'), 90.5], [make('enum', { options: [{ value: 'a', label: 'A' }] }), 'old'], [make('json'), {}],
    ]
    for (const [sample, value] of samples) {
      expect({ type: sample.type, ...buildPayload([sample], { notes: toFormValue(sample, value) }, { notes: value }) }).toEqual({ type: sample.type, data: {}, errors: {} })
    }
    expect(buildPayload([make('boolean')], { notes: true }, { notes: null }).data).toEqual({ notes: true })
  })

  it('shows and reads date and time in Europe/Amsterdam, whatever the browser zone', () => {
    expect(toLocalInput(Date.UTC(2026, 11, 6, 11, 40))).toBe('2026-12-06T12:40')
    expect(toLocalInput(Date.UTC(2026, 6, 1, 11, 40))).toBe('2026-07-01T13:40')
    expect(fromLocalInput('2026-12-06T12:40')).toBe(Date.UTC(2026, 11, 6, 11, 40))
    expect(fromLocalInput('2026-07-01T13:40:30')).toBe(Date.UTC(2026, 6, 1, 11, 40, 30))
    // Around the switch to summer time (29 March 2026, 02:00 → 03:00).
    expect(fromLocalInput('2026-03-29T01:30')).toBe(Date.UTC(2026, 2, 29, 0, 30))
    expect(fromLocalInput('2026-03-29T03:30')).toBe(Date.UTC(2026, 2, 29, 1, 30))
    expect(fromLocalInput('morgen')).toBeNull()
  })

  it('sends only editable fields, and on update only the changed ones', () => {
    const form = { title: 'Dune', pages: '500', read: true, genre: 'sf', listen: '9:99', notes: '', stars: '5' }
    const original = { title: 'Dune', pages: 412, read: true, genre: 'sf', notes: null }
    expect(buildPayload(books.fields, form, original)).toEqual({ data: { pages: 500 }, errors: {} })
    expect(buildPayload(books.fields, { ...form, pages: 'x' }).errors).toEqual({ pages: 'Vul een geheel getal in.' })
    expect(buildPayload(books.fields, form).data).toEqual({ title: 'Dune', pages: 500, read: true, genre: 'sf', notes: null })
  })
})
