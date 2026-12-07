import { describe, expect, it } from 'vitest'

import { splitOnTerm, toGroups } from '../results'
import { ideaId, makeResult, projectId } from './search-fixture'

describe('search results', () => {
  it('groups hits per kind with their links and leaves out empty kinds', () => {
    const groups = toGroups(makeResult({ tasks: { items: [], more: false } }))

    expect(groups.map((group) => group.title)).toEqual(['Projecten', 'Ideeën'])
    expect(groups[0]?.hits[0]).toMatchObject({ code: 'PRJ-0003', label: 'Looptracker', meta: null, to: { name: 'project', params: { id: projectId } } })
    expect(groups[1]?.hits[0]).toMatchObject({ meta: 'Gearchiveerd', to: { name: 'idea', params: { id: ideaId } } })
    expect(groups[1]?.more).toBe(true)
  })

  it('links a task to its project', () => {
    const [, tasks] = toGroups(makeResult())
    expect(tasks?.hits[0]).toMatchObject({ code: 'PRJ-0003', meta: 'Looptracker', done: true, to: { name: 'project', params: { id: projectId } } })
  })

  it('marks every occurrence of the term, ignoring case', () => {
    expect(splitOnTerm('Loop de looproute', 'LOOP')).toEqual([
      { text: 'Loop', match: true },
      { text: ' de ', match: false },
      { text: 'loop', match: true },
      { text: 'route', match: false },
    ])
    expect(splitOnTerm('Tekst', ' ')).toEqual([{ text: 'Tekst', match: false }])
    expect(splitOnTerm('İzmir loop', 'loop')).toEqual([{ text: 'İzmir loop', match: false }])
  })
})
