/** A valid activity as the API returns it (ADR 0022), for api and component tests. */
export const projectId = '0193a1c2-7d4e-7f00-8a00-000000000001'

export const summary = {
  project_id: projectId,
  github_repo: 'daniel/dashboard',
  ci_state: 'failure',
  open_pulls: 2,
  release_tag: 'v0.3.0',
  commits_since_release: 4,
  unavailable: [],
  error: null,
  fetched_at: '2026-12-07T10:00:00Z',
}

export const full = {
  ...summary,
  default_branch: 'master',
  ci_url: 'https://github.com/daniel/dashboard/actions/runs/1',
  ci_at: '2026-12-07T09:59:00Z',
  pulls: [{ number: 12, title: 'Activiteit tonen', draft: true, author: 'daniel', at: '2026-12-07T09:00:00Z', url: 'https://github.com/daniel/dashboard/pull/12' }],
  commits: [{ sha: 'a'.repeat(40), message: 'Startscherm bouwen', author: null, at: '2026-12-07T08:00:00Z', url: `https://github.com/daniel/dashboard/commit/${'a'.repeat(40)}` }],
  release_url: 'https://github.com/daniel/dashboard/releases/tag/v0.3.0',
  release_at: '2026-12-05T12:00:00Z',
  attempted_at: '2026-12-07T10:00:00Z',
  repo_snapshot: { feature_count: 12, truncated: false, truncated_reason: null, error: null, fetched_at: '2026-12-07T10:00:00Z' },
}

