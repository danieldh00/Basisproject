import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { fetchActivity, listActivity, liveVersion } from '../activity'
import { ApiContractError } from '../errors'

import { full, projectId, summary } from './activity-fixture'

describe('activity api', () => {
  it('keys the summaries by project id', async () => {
    const client = fakeApi({ 'GET /api/projects/activity': [200, { data: [summary] }] })
    const map = await listActivity(client)
    expect(map.get(projectId)?.ci_state).toBe('failure')
  })

  it('reads the full activity, or null before the first fetch', async () => {
    const client = fakeApi({
      [`GET /api/projects/${projectId}/activity`]: [200, { data: full }],
      'GET /api/projects/x/activity': [200, { data: null }],
    })
    await expect(fetchActivity(projectId, client)).resolves.toMatchObject({ default_branch: 'master', pulls: [{ number: 12 }] })
    await expect(fetchActivity('x', client)).resolves.toBeNull()
  })

  it('refuses links outside GitHub and unknown states', async () => {
    const client = fakeApi({
      [`GET /api/projects/${projectId}/activity`]: [200, { data: { ...full, release_url: 'https://example.com/x' } }],
      'GET /api/projects/activity': [200, { data: [{ ...summary, ci_state: 'groen' }] }],
    })
    await expect(fetchActivity(projectId, client)).rejects.toBeInstanceOf(ApiContractError)
    await expect(listActivity(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('counts characters like the backend, so emoji at the limit pass and one more is refused', async () => {
    const atLimit = '🤖'.repeat(200)
    const commit = full.commits[0]
    if (commit === undefined) throw new Error('fixture has a commit')
    const client = fakeApi({
      [`GET /api/projects/${projectId}/activity`]: [200, { data: { ...full, commits: [{ ...commit, message: atLimit }] } }],
      'GET /api/projects/y/activity': [200, { data: { ...full, commits: [{ ...commit, message: `${atLimit}x` }] } }],
    })
    await expect(fetchActivity(projectId, client)).resolves.toMatchObject({ commits: [{ message: atLimit }] })
    await expect(fetchActivity('y', client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('shows the live version with the commits after it', () => {
    expect(liveVersion({ release_tag: 'v1.2.0', commits_since_release: 3 })).toBe('v1.2.0 + 3')
    expect(liveVersion({ release_tag: 'v1.2.0', commits_since_release: 0 })).toBe('v1.2.0')
    expect(liveVersion({ release_tag: 'v1.2.0', commits_since_release: null })).toBe('v1.2.0')
    expect(liveVersion({ release_tag: null, commits_since_release: null })).toBeNull()
  })
})
