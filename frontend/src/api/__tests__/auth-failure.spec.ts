import { describe, expect, it, vi } from 'vitest'

import { routeFetcher, type Routes } from '@/__tests__/fake-api'

import { ApiError } from '../errors'
import { createApiClient, type AuthFailure } from '../http'

function clientWith(routes: Routes) {
  const client = createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher: routeFetcher(routes) })
  const handler = vi.fn<(reason: AuthFailure) => void>()
  client.setAuthFailureHandler(handler)
  return { client, handler }
}

describe('auth failure handler', () => {
  it('reports an expired session on a 401 from a normal route, and still throws', async () => {
    const { client, handler } = clientWith({ 'GET /api/projects': [401, { message: 'Unauthenticated.' }] })
    await expect(client.request('/api/projects')).rejects.toBeInstanceOf(ApiError)
    expect(handler).toHaveBeenCalledWith('unauthenticated')
  })

  it('ignores a 401 from /api/me and the auth routes (handled by the session and the login screen)', async () => {
    const { client, handler } = clientWith({ 'GET /api/me': [401, {}], 'POST /api/auth/login': [401, {}] })
    await expect(client.request('/api/me')).rejects.toThrow()
    await expect(client.request('/api/auth/login', { method: 'POST' })).rejects.toThrow()
    expect(handler).not.toHaveBeenCalled()
  })

  it('reports a required 2FA on a 403 with code two_factor_required', async () => {
    const { client, handler } = clientWith({
      'GET /api/projects': [403, { message: 'Tweestapsverificatie is verplicht.', code: 'two_factor_required' }],
      'GET /api/other': [403, { message: 'Forbidden' }],
    })
    await expect(client.request('/api/projects')).rejects.toThrow()
    expect(handler).toHaveBeenCalledWith('two-factor-required')
    await expect(client.request('/api/other')).rejects.toThrow()
    expect(handler).toHaveBeenCalledTimes(1)
  })

  it('works without a handler', async () => {
    const client = createApiClient({ readCookies: () => '', fetcher: routeFetcher({ 'GET /api/x': [401, {}] }) })
    await expect(client.request('/api/x')).rejects.toThrow()
  })
})
