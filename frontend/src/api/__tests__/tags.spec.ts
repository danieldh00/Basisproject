import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { deleteTag, listTags, normalizeTagName, tagNamePattern, updateTag } from '../tags'

const tag = { id: '0193a1c2-7d4e-7f00-8e00-000000000001', name: 'home-assistant', color: 'blue', project_count: 2, idea_count: 1 }

describe('tags api', () => {
  it('lists, updates and deletes tags', async () => {
    const client = fakeApi({
      'GET /api/tags': [200, { data: [tag] }],
      [`PATCH /api/tags/${tag.id}`]: [200, { data: { ...tag, color: 'red' } }],
      [`DELETE /api/tags/${tag.id}`]: [204],
    })
    await expect(listTags(client)).resolves.toEqual([tag])
    await expect(updateTag(tag.id, { color: 'red' }, client)).resolves.toMatchObject({ color: 'red' })
    await expect(deleteTag(tag.id, client)).resolves.toBeUndefined()
  })

  it.each([
    ['an unknown colour', { color: 'pink' }],
    ['an empty name', { name: '' }],
    ['a name that is too long', { name: 'x'.repeat(31) }],
    ['a negative count', { idea_count: -1 }],
  ])('rejects an answer with %s', async (_label, change) => {
    const client = fakeApi({ 'GET /api/tags': [200, { data: [{ ...tag, ...change }] }] })
    await expect(listTags(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('accepts an odd name from the server instead of breaking the list', async () => {
    const client = fakeApi({ 'GET /api/tags': [200, { data: [{ ...tag, name: 'Werk_oud' }] }] })
    await expect(listTags(client)).resolves.toHaveLength(1)
  })

  it('normalizes names like the backend', () => {
    expect(normalizeTagName('  #Home   Assistant ')).toBe('home-assistant')
    expect(normalizeTagName('Ideeën')).toBe('ideeën')
    expect(normalizeTagName('cafe\u0301')).toBe('caf\u00e9')
    expect(tagNamePattern.test(normalizeTagName('#werk'))).toBe(true)
    expect(tagNamePattern.test('-werk')).toBe(false)
    expect(tagNamePattern.test('werk,thuis')).toBe(false)
    expect(tagNamePattern.test('x'.repeat(31))).toBe(false)
  })
})
