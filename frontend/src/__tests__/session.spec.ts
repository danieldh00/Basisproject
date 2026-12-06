import { beforeEach, describe, expect, it } from 'vitest'

import { refreshSession, resetSessionForTests, safeRedirect, session, signOut } from '../session'
import { fakeApi, owner } from './fake-api'

describe('session', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('loads the signed-in user', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    expect(session.user).toEqual(owner)
    expect(session.loaded).toBe(true)
  })

  it('treats 401 as signed out', async () => {
    await expect(refreshSession(fakeApi({ 'GET /api/me': [401, { message: 'Unauthenticated.' }] }))).resolves.toBeNull()
    expect(session.user).toBeNull()
    expect(session.loaded).toBe(true)
  })

  it('propagates other errors but marks the session as loaded', async () => {
    await expect(refreshSession(fakeApi({ 'GET /api/me': [500, {}] }))).rejects.toThrow('HTTP 500')
    expect(session.loaded).toBe(true)
  })

  it('clears the user on sign-out, even when the request fails', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    await expect(signOut(fakeApi({ 'POST /api/auth/logout': [500, {}] }))).rejects.toThrow()
    expect(session.user).toBeNull()
  })
})

describe('safeRedirect', () => {
  it.each([
    ['/beveiliging', '/beveiliging'],
    ['/?a=1', '/?a=1'],
    ['https://evil.example', '/'],
    ['//evil.example', '/'],
    ['/\\evil.example', '/'],
    [undefined, '/'],
    [['/x'], '/'],
  ])('maps %j to %s', (input, expected) => {
    expect(safeRedirect(input)).toBe(expected)
  })
})
