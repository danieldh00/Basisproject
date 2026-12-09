import { describe, expect, it } from 'vitest'

import { upsertProject } from '../board'
import { makeProject } from './project-fixture'

describe('upsertProject', () => {
  it('replaces a changed project and puts it first', () => {
    const a = makeProject()
    const b = makeProject()
    const changed = { ...b, name: 'Nieuw' }
    expect(upsertProject([a, b], changed)).toEqual([changed, a])
  })

  it('adds a new project first', () => {
    const a = makeProject()
    const b = makeProject()
    expect(upsertProject([a], b)).toEqual([b, a])
  })
})
