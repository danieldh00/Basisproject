import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { isSearchable, search } from '../search'

const tag = { id: '0193a1c2-7d4e-7f00-8e00-000000000001', name: 'hobby', color: 'green' }
const result = {
  projects: { items: [{ id: '0193a1c2-7d4e-7f00-8a00-000000000001', code: 'PRJ-0003', name: 'Looptracker', status: 'active', archived: false, tags: [tag] }], more: false },
  tasks: { items: [{ id: '0193a1c2-7d4e-7f00-8b00-000000000001', title: 'Hartslag koppelen', done: false, project: { id: '0193a1c2-7d4e-7f00-8a00-000000000001', code: 'PRJ-0003', name: 'Looptracker' } }], more: true },
  ideas: { items: [], more: false },
}

describe('search api', () => {
  it('sends term, tags, kinds, archive and limit', async () => {
    const client = fakeApi({
      'GET /api/search?q=looptr': [200, { data: result }],
      'GET /api/search?q=hartslag&tags%5B%5D=hobby&types%5B%5D=tasks&archived=1&limit=5': [200, { data: result }],
    })
    await expect(search({ q: ' looptr ' }, client)).resolves.toEqual(result)
    await expect(search({ q: 'hartslag', tags: ['hobby'], kinds: ['tasks'], archived: true, limit: 5 }, client)).resolves.toEqual(result)
  })

  it('leaves out a term that is too short when searching on tags', async () => {
    const client = fakeApi({ 'GET /api/search?tags%5B%5D=hobby': [200, { data: result }] })
    await expect(search({ q: ' a ', tags: ['hobby'] }, client)).resolves.toEqual(result)
  })

  it('rejects an answer that misses a kind', async () => {
    const client = fakeApi({ 'GET /api/search?q=ab': [200, { data: { projects: result.projects, tasks: result.tasks } }] })
    await expect(search({ q: 'ab' }, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('only searches with two characters or a tag', () => {
    expect(isSearchable({ q: 'a' })).toBe(false)
    expect(isSearchable({ q: ' ab ' })).toBe(true)
    expect(isSearchable({ q: '\u{1F600}' })).toBe(false)
    expect(isSearchable({ q: '', tags: ['hobby'] })).toBe(true)
  })
})
