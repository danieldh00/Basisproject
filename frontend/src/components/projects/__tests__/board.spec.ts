import { describe, expect, it } from 'vitest'

import { groupByStatus, removeProject, upsertProject } from '../board'
import { makeProject } from './project-fixture'

describe('groupByStatus', () => {
  it('gives every status a column in workflow order, empty ones included', () => {
    const active = makeProject({ status: 'active' })
    const done = makeProject({ status: 'done' })
    const columns = groupByStatus([done, active])
    expect(columns.map((c) => c.status)).toEqual(['planned', 'active', 'on_hold', 'done'])
    expect(columns.map((c) => c.projects.length)).toEqual([0, 1, 0, 1])
  })

  it('keeps the API order inside a column', () => {
    const first = makeProject()
    const second = makeProject()
    expect(groupByStatus([first, second])[1]?.projects).toEqual([first, second])
  })
})

describe('upsertProject and removeProject', () => {
  it('replaces a changed project and puts it first', () => {
    const a = makeProject()
    const b = makeProject()
    const changed = { ...b, name: 'Nieuw' }
    expect(upsertProject([a, b], changed)).toEqual([changed, a])
  })

  it('adds a new project and removes by id', () => {
    const a = makeProject()
    const b = makeProject()
    expect(upsertProject([a], b)).toEqual([b, a])
    expect(removeProject([a, b], a.id)).toEqual([b])
  })
})
