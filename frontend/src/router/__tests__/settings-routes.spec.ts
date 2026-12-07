import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { owner, stubFetch } from '@/__tests__/fake-api'
import { resetSessionForTests } from '@/session'

import router from '../index'

/** Instellingen (ADR 0025): the parts live under /instellingen; old addresses and GitHub callbacks still land right. */
describe('settings routes', () => {
  beforeEach(() => {
    resetSessionForTests()
    stubFetch({ 'GET /api/me': [200, owner], 'GET /api/github/app': [200, { data: { app: null, installation: null, pending: null, error: null } }] })
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('opens Koppelingen as the first part of Instellingen', async () => {
    await router.push('/instellingen')
    expect(router.currentRoute.value.name).toBe('koppelingen')
    expect(router.currentRoute.value.fullPath).toBe('/instellingen/koppelingen')
  })

  it.each([
    ['/koppelingen', '/instellingen/koppelingen'],
    ['/koppelingen/github/aangemaakt?code=abc&state=xyz', '/instellingen/koppelingen/github/aangemaakt?code=abc&state=xyz'],
    ['/koppelingen/github/geinstalleerd?installation_id=42&setup_action=install&state=xyz', '/instellingen/koppelingen/github/geinstalleerd?installation_id=42&setup_action=install&state=xyz'],
    ['/beveiliging', '/instellingen/beveiliging'],
    ['/tags', '/instellingen/tags'],
    ['/tags/0193a1c2-7d4e-7f00-8f00-000000000001', '/instellingen/tags/0193a1c2-7d4e-7f00-8f00-000000000001'],
    ['/bronnen/nieuw', '/instellingen/bronnen/nieuw'],
    ['/bronnen/0193a1c2-7d4e-7f00-8a00-0000000000b1', '/instellingen/bronnen/0193a1c2-7d4e-7f00-8a00-0000000000b1'],
  ])('sends the old address %s to %s', async (from, to) => {
    await router.push(from)
    expect(router.currentRoute.value.fullPath).toBe(to)
  })

  it('keeps the data of a source on its own address in the main menu', () => {
    const resolved = router.resolve('/bronnen/0193a1c2-7d4e-7f00-8a00-0000000000b1/books')
    expect(resolved.name).toBe('external-collection')
    expect(router.resolve('/bronnen').name).toBe('external-sources')
  })
})
