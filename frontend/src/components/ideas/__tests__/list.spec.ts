import { describe, expect, it } from 'vitest'

import { filterIdeas, removeIdea, upsertIdea } from '../list'
import { makeIdea } from './idea-fixture'

describe('ideas list helpers', () => {
  const a = makeIdea({ status: 'new' })
  const b = makeIdea({ status: 'parked' })

  it('filters on status, or shows all', () => {
    expect(filterIdeas([a, b], 'all')).toEqual([a, b])
    expect(filterIdeas([a, b], 'parked')).toEqual([b])
    expect(filterIdeas([a, b], 'converted')).toEqual([])
  })

  it('puts a new idea on top and keeps a changed one in place', () => {
    const c = makeIdea()
    expect(upsertIdea([a, b], c)).toEqual([c, a, b])
    const changed = { ...b, title: 'Anders' }
    expect(upsertIdea([a, b], changed)).toEqual([a, changed])
  })

  it('removes an idea', () => {
    expect(removeIdea([a, b], a.id)).toEqual([b])
  })
})
