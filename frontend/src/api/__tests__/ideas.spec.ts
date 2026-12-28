import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { makeIdea } from '@/components/ideas/__tests__/idea-fixture'

import { ApiContractError } from '../errors'
import { archiveIdea, convertIdea, createIdea, fetchIdea, listIdeas, restoreIdea, updateIdea } from '../ideas'

const idea = makeIdea({ title: 'Podcast beginnen' })
const id = idea.id

describe('ideas api', () => {
  it('lists ideas with optional status and archive filters', async () => {
    const client = fakeApi({
      'GET /api/ideas': [200, { data: [idea] }],
      'GET /api/ideas?status=parked&archived=1': [200, { data: [] }],
    })
    await expect(listIdeas({}, client)).resolves.toEqual([idea])
    await expect(listIdeas({ status: 'parked', archived: true }, client)).resolves.toEqual([])
  })

  it('reads, creates, updates, archives, restores and converts one idea', async () => {
    const archived = { ...idea, archived_at: '2026-12-06T12:00:00Z' }
    const converted = {
      ...idea,
      status: 'converted' as const,
      project: { id: '0193a1c2-7d4e-7f00-8a00-000000000099', code: 'PRJ-0007', name: 'Podcast beginnen' },
      converted_at: '2026-12-06T12:00:00Z',
    }
    const client = fakeApi({
      [`GET /api/ideas/${id}`]: [200, { data: idea }],
      'POST /api/ideas': [201, { data: idea }],
      [`PATCH /api/ideas/${id}`]: [200, { data: { ...idea, status: 'parked' } }],
      [`POST /api/ideas/${id}/archive`]: [200, { data: archived }],
      [`DELETE /api/ideas/${id}/archive`]: [200, { data: idea }],
      [`POST /api/ideas/${id}/convert`]: [201, { data: converted }],
    })
    await expect(fetchIdea(id, client)).resolves.toEqual(idea)
    await expect(createIdea({ title: 'Podcast beginnen' }, client)).resolves.toEqual(idea)
    await expect(updateIdea(id, { status: 'parked' }, client)).resolves.toMatchObject({ status: 'parked' })
    await expect(archiveIdea(id, client)).resolves.toEqual(archived)
    await expect(restoreIdea(id, client)).resolves.toEqual(idea)
    await expect(convertIdea(id, client)).resolves.toEqual(converted)
  })

  it('turns a 409 on convert into a Dutch message', async () => {
    const client = fakeApi({ [`POST /api/ideas/${id}/convert`]: [409, { message: 'Dit idee is al omgezet naar een project.', code: 'already_converted' }] })
    await expect(convertIdea(id, client)).rejects.toMatchObject({ status: 409, userMessage: 'Dit idee is al omgezet naar een project.' })
  })

  it.each([
    ['an unknown status', { status: 'busy' }],
    ['a malformed code', { code: 'I-1' }],
    ['a project with a malformed code', { project: { id, code: 'X', name: 'x' } }],
    ['a non-UTC timestamp', { created_at: '2026-12-06 10:00' }],
    ['a missing field', { project: undefined }],
  ])('rejects an answer with %s', async (_label, change) => {
    const client = fakeApi({ [`GET /api/ideas/${id}`]: [200, { data: { ...idea, ...change } }] })
    await expect(fetchIdea(id, client)).rejects.toBeInstanceOf(ApiContractError)
  })
})
