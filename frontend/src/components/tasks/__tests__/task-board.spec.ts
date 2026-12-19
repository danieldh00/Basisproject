import { describe, expect, it } from 'vitest'

import type { Task, TaskSection } from '@/api/tasks'

import { columnsOf, fitsChip, prefixOf, prefixedCount, statusColumnsOf } from '../task-board'

function task(n: number, overrides: Partial<Task> = {}): Task {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000005${String(n).padStart(2, '0')}`,
    section_id: null,
    title: `Taak ${String(n)}`,
    description: null,
    done: false,
    done_at: null,
    position: n,
    github_issue_number: null,
    report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null,
    created_at: '2026-12-07T10:00:00Z',
    updated_at: '2026-12-07T10:00:00Z',
    ...overrides,
    status: overrides.status ?? (overrides.done ? 'done' : 'todo'),
  }
}

const woning: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000600', name: 'Woning', position: 1 }
const schuur: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000601', name: 'Schuur', position: 0 }

describe('columnsOf', () => {
  it('makes a column per section in section order, done tasks apart', () => {
    const columns = columnsOf(
      [task(2, { section_id: woning.id }), task(1, { section_id: woning.id, done: true }), task(3, { section_id: schuur.id })],
      [woning, schuur],
    )
    expect(columns.map((c) => c.section?.name)).toEqual(['Schuur', 'Woning'])
    expect(columns[1]?.open.map((t) => t.title)).toEqual(['Taak 2'])
    expect(columns[1]?.done.map((t) => t.title)).toEqual(['Taak 1'])
  })

  it('adds "Zonder sectie" first only when needed', () => {
    expect(columnsOf([task(1)], [woning]).map((c) => c.section)).toEqual([null, woning])
    expect(columnsOf([], [woning]).map((c) => c.section)).toEqual([woning])
    expect(columnsOf([], []).map((c) => c.section)).toEqual([null])
    // A task pointing at an unknown section is not lost.
    expect(columnsOf([task(1, { section_id: schuur.id })], [woning])[0]?.open).toHaveLength(1)
  })
})

describe('prefixOf', () => {
  it.each([
    ['woning: switch plaatsen', 'woning'],
    ['meterkast schuur:  AP plaatsen', 'meterkast schuur'],
    ['link woning-schuur testen', null],
    ['10:30 overleg', null],
    ['Overleg om 14:30 met Piet', null],
    ['Fase 2: opleveren', 'Fase 2'],
    ['zie https://example.org', null],
    ['woning:', null],
    [' : alleen spaties', null],
    [`${'x'.repeat(41)}: te lang`, null],
  ])('%s → %s', (title, expected) => {
    expect(prefixOf(title)).toBe(expected)
  })

  it('counts only own tasks without a section', () => {
    expect(prefixedCount([task(1, { title: 'a: b' }), task(2, { title: 'a: c', section_id: woning.id }), task(3, { title: 'a: d', github_issue_number: 4 })])).toBe(1)
  })

  it('puts every task in its status column, the latest done first', () => {
    const columns = statusColumnsOf([
      task(3, { status: 'doing' }),
      task(1),
      task(2, { done: true, done_at: '2026-12-07T09:00:00Z' }),
      task(4, { done: true, done_at: '2026-12-07T12:00:00Z' }),
    ])
    expect(columns.map((c) => [c.status, c.tasks.map((t) => t.position)])).toEqual([
      ['todo', [1]],
      ['doing', [3]],
      ['waiting', []],
      ['done', [4, 2]],
    ])
  })
})

describe('fitsChip', () => {
  const open = { done: false, waitingOnYou: false, reported: false }

  it('shows everything under Alles', () => {
    expect(fitsChip('all', open)).toBe(true)
    expect(fitsChip('all', { ...open, done: true })).toBe(true)
  })

  it('keeps Wacht op jou and Van melders to open tasks', () => {
    expect(fitsChip('waiting', { ...open, waitingOnYou: true })).toBe(true)
    expect(fitsChip('waiting', open)).toBe(false)
    expect(fitsChip('reported', { ...open, reported: true })).toBe(true)
    expect(fitsChip('reported', { done: true, waitingOnYou: false, reported: true })).toBe(false)
  })

  it('shows only done tasks under Klaar', () => {
    expect(fitsChip('done', { ...open, done: true })).toBe(true)
    expect(fitsChip('done', open)).toBe(false)
  })
})
