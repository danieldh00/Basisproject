import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import {
  completeGithubApp,
  completeGithubInstall,
  deleteGithubApp,
  fetchGithubApp,
  githubFlowErrorLabel,
  startGithubApp,
  startGithubInstall,
} from '../github'

const empty = { app: null, installation: null, pending: null, error: null }

describe('github api', () => {
  it('walks through the koppeling', async () => {
    const client = fakeApi({
      'GET /api/github/app': [200, { data: empty }],
      'POST /api/github/app/manifest': [200, { data: { action: 'https://github.com/settings/apps/new?state=x', manifest: '{}' } }],
      'POST /api/github/app/created': [202, { data: { ...empty, pending: 'creating' } }],
      'POST /api/github/app/install': [200, { data: { url: 'https://github.com/apps/a/installations/new?state=x' } }],
      'POST /api/github/app/installed': [202, { data: { ...empty, pending: 'installing' } }],
      'DELETE /api/github/app': [200, { data: empty }],
    })
    await expect(fetchGithubApp(client)).resolves.toEqual(empty)
    await expect(startGithubApp(client)).resolves.toEqual({ action: 'https://github.com/settings/apps/new?state=x', manifest: '{}' })
    await expect(completeGithubApp('code', 'x', client)).resolves.toMatchObject({ pending: 'creating' })
    await expect(startGithubInstall(client)).resolves.toBe('https://github.com/apps/a/installations/new?state=x')
    await expect(completeGithubInstall(42, 'x', client)).resolves.toMatchObject({ pending: 'installing' })
    await expect(deleteGithubApp(client)).resolves.toEqual(empty)
  })

  it('never sends the owner anywhere but GitHub', async () => {
    const client = fakeApi({
      'POST /api/github/app/manifest': [200, { data: { action: 'https://evil.example/apps/new', manifest: '{}' } }],
      'POST /api/github/app/install': [200, { data: { url: 'https://evil.example/install' } }],
    })
    await expect(startGithubApp(client)).rejects.toBeInstanceOf(ApiContractError)
    await expect(startGithubInstall(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('labels flow errors, also unknown ones', () => {
    expect(githubFlowErrorLabel(null)).toBeNull()
    expect(githubFlowErrorLabel('unauthorized')).toContain('weigert')
    expect(githubFlowErrorLabel('nieuw')).toBe('Fout bij GitHub (nieuw).')
  })
})
