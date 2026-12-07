import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError, ApiError } from '../errors'
import { authorizeTarget, fetchPendingAuthorization } from '../oauth'

const pending = {
  client_name: 'Claude',
  redirect_host: 'claude.ai',
  scopes: [{ id: 'mcp:use', description: 'Projecten, taken en ideeën lezen en bijwerken' }],
  auth_token: 'auth-token',
  csrf_token: 'csrf-token',
}

describe('oauth api', () => {
  it('reads the pending authorization request', async () => {
    const client = fakeApi({ 'GET /api/oauth/pending': [200, { data: pending }] })
    await expect(fetchPendingAuthorization(client)).resolves.toEqual(pending)
  })

  it('reports 404 when nothing is pending and rejects a malformed answer', async () => {
    await expect(fetchPendingAuthorization(fakeApi({}))).rejects.toBeInstanceOf(ApiError)
    const broken = fakeApi({ 'GET /api/oauth/pending': [200, { data: { ...pending, auth_token: '' } }] })
    await expect(fetchPendingAuthorization(broken)).rejects.toBeInstanceOf(ApiContractError)
  })
})

describe('authorizeTarget', () => {
  it('accepts only the same-origin authorize path', () => {
    expect(authorizeTarget('/oauth/authorize?client_id=x&state=y')).toBe('/oauth/authorize?client_id=x&state=y')
    expect(authorizeTarget(undefined)).toBeNull()
    expect(authorizeTarget(['/oauth/authorize?x'])).toBeNull()
    expect(authorizeTarget('/projecten')).toBeNull()
    expect(authorizeTarget('https://evil.example/oauth/authorize?x')).toBeNull()
    expect(authorizeTarget('/oauth/authorize?redirect_uri=https://claude.ai/cb')).toBe('/oauth/authorize?redirect_uri=https://claude.ai/cb')
    expect(authorizeTarget('/oauth/authorize?x\\y')).toBeNull()
  })
})
