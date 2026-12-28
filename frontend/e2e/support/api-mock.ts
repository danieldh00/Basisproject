import exampleHouse from '../../src/huis/demo/house.json' with { type: 'json' }
import type { Page } from '@playwright/test'

import { mockExternalSources } from './external-mock'
import { mockLists } from './lists-mock'
import { mockReports, reportCards, reportProjectId, reportTasks } from './reports-mock'

export const owner = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  name: 'Eigenaar',
  email: 'eigenaar@example.com',
  role: 'owner' as const,
  two_factor_enabled: true,
}

/** Who the mocked API thinks is visiting. */
export type Visitor = 'owner' | 'guest' | 'owner-without-2fa'

export interface MockState {
  visitor: Visitor
  /** In-memory projects behind the mocked projects API; tests read and change it. */
  projects: MockProject[]
  /** In-memory ideas behind the mocked ideas API. */
  ideas: MockIdea[]
  /** In-memory tasks per project id. */
  tasks: Record<string, MockTask[]>
  /** In-memory tags (ADR 0024); projects and ideas refer to them by name. */
  tags: MockTag[]
  /** In-memory task sections per project id. */
  sections: Record<string, MockSection[]>
  /** The parts of the mobile app (/pwa) the mocked server lets the visitor open. */
  pwaParts: string[]
  /** Whether this browser counts as subscribed to push, and the switches per kind (ADR 0079). */
  pushSubscribed: boolean
  pushTopics: { topic: string; enabled: boolean }[]
}

export interface MockSection {
  id: string
  name: string
  position: number
}

export interface MockTag {
  id: string
  name: string
  color: 'gray' | 'orange' | 'blue' | 'green' | 'purple' | 'red'
}

export interface MockIdea {
  id: string
  code: string
  title: string
  description: string | null
  status: 'new' | 'exploring' | 'parked' | 'converted'
  project: { id: string; code: string; name: string } | null
  converted_at: string | null
  archived_at: string | null
  created_at: string
  updated_at: string
  tags: MockTag[]
}

export interface MockTask {
  id: string
  section_id: string | null
  title: string
  description: string | null
  status: 'todo' | 'doing' | 'waiting' | 'done'
  done: boolean
  done_at: string | null
  position: number
  github_issue_number: number | null
  report_id: string | null
  pr_number: number | null
  pr_url: string | null
  comment_count: number
  archived_at: string | null
  created_at: string
  updated_at: string
}

export interface MockProject {
  id: string
  code: string
  name: string
  description: string | null
  status: 'planned' | 'active' | 'on_hold' | 'done'
  status_auto: boolean
  claude_may_approve: boolean
  priority: 'low' | 'normal' | 'high'
  progress: number
  manual_progress: number
  progress_from_tasks: boolean
  tasks_done: number
  tasks_doing: number
  tasks_total: number
  github_repo: string | null
  github_synced_at: string | null
  github_sync_attempted_at: string | null
  github_sync_error: string | null
  archived_at: string | null
  created_at: string
  updated_at: string
  tags: MockTag[]
}

const stamp = '2026-12-06T11:40:00.000000Z'

/** Tags of the sample data: one in use on projects and ideas, one on a project only, one unused. */
export function sampleTags(): MockTag[] {
  return [
    { id: '0193a1c2-7d4e-7f00-8f00-000000000001', name: 'thuis', color: 'blue' },
    { id: '0193a1c2-7d4e-7f00-8f00-000000000002', name: 'werk', color: 'orange' },
    { id: '0193a1c2-7d4e-7f00-8f00-000000000003', name: 'ooit', color: 'gray' },
  ]
}

const sampleTag = (name: string): MockTag => {
  const tag = sampleTags().find((candidate) => candidate.name === name)
  if (tag === undefined) throw new Error(`Unknown sample tag ${name}`)
  return tag
}

/** A believable board: every column filled, one high priority, one archived. */
export function sampleProjects(): MockProject[] {
  const make = (n: number, name: string, status: MockProject['status'], progress: number, extra: Partial<MockProject> = {}): MockProject => ({
    id: `0193a1c2-7d4e-7f00-8b00-${String(n).padStart(12, '0')}`,
    code: `PRJ-${String(n).padStart(4, '0')}`,
    name,
    description: null,
    status,
    status_auto: false,
    claude_may_approve: false,
    priority: 'normal',
    progress,
    manual_progress: progress,
    progress_from_tasks: false,
    tasks_done: 0,
    tasks_doing: 0,
    tasks_total: 0,
    github_repo: null,
    github_synced_at: null,
    github_sync_attempted_at: null,
    github_sync_error: null,
    archived_at: null,
    created_at: stamp,
    updated_at: stamp,
    tags: [],
    ...extra,
  })
  return [
    make(1, 'Dashboard-fundament', 'active', 45, {
      priority: 'high',
      tags: [sampleTag('werk')],
      description: 'Laravel-API en Vue-SPA.',
      github_repo: 'danieldh00/Basisproject',
      github_synced_at: stamp,
      github_sync_attempted_at: stamp,
    }),
    make(2, 'Thuisnetwerk vernieuwen met VLAN\'s voor IoT en gasten', 'active', 70, { tags: [sampleTag('thuis')] }),
    make(3, 'Zonnepanelen monitoren', 'planned', 0, { priority: 'low' }),
    make(4, 'Documentatie Proxmox', 'on_hold', 30),
    make(5, 'Website klant', 'done', 100),
    make(6, 'Oude NAS uitfaseren', 'done', 100, { archived_at: stamp }),
  ]
}

/** Ideas newest first: every status, one converted (linked to PRJ-0005), one archived. */
export function sampleIdeas(): MockIdea[] {
  const make = (n: number, title: string, status: MockIdea['status'], extra: Partial<MockIdea> = {}): MockIdea => ({
    id: `0193a1c2-7d4e-7f00-8d00-${String(n).padStart(12, '0')}`,
    code: `IDE-${String(n).padStart(4, '0')}`,
    title,
    description: null,
    status,
    project: null,
    converted_at: null,
    archived_at: null,
    created_at: stamp,
    updated_at: stamp,
    tags: [],
    ...extra,
  })
  return [
    make(5, 'Kassasysteem voor de sportclub koppelen aan iDEAL en de ledenadministratie', 'new'),
    make(4, 'Back-up van de NAS ook naar een tweede locatie', 'exploring', { description: 'Restic naar een Storage Box.' }),
    make(3, 'Thuisautomatisering: verwarming per kamer', 'parked', { tags: [sampleTag('thuis')] }),
    make(2, 'Statuspagina voor klantomgevingen', 'converted', {
      project: { id: '0193a1c2-7d4e-7f00-8b00-000000000005', code: 'PRJ-0005', name: 'Website klant' },
      converted_at: stamp,
    }),
    make(1, 'Oude printer verkopen', 'new', { archived_at: stamp }),
  ]
}

/** Tasks for the first project: one from GitHub and two with a prefix, so its card shows "1/5 taken". */
export function sampleTasks(): Record<string, MockTask[]> {
  const task = (n: number, title: string, done: boolean, issue: number | null = null, doing = false): MockTask => ({
    id: `0193a1c2-7d4e-7f00-8f00-${String(n).padStart(12, '0')}`,
    section_id: null,
    title,
    description: n === 3 ? 'Elke vijf minuten; issues met een sluitende PR gaan naar Klaar. Een lange toelichting wordt na drie regels afgekapt op het kaartje.' : null,
    status: done ? 'done' : doing ? 'doing' : 'todo',
    done,
    done_at: done ? stamp : null,
    position: n,
    github_issue_number: issue,
    report_id: null,
    // One task shows a builder at work (ADR 0037): a linked PR and a question in its conversation.
    pr_number: n === 3 ? 48 : null,
    pr_url: null,
    comment_count: n === 3 ? 1 : 0,
    archived_at: null,
    created_at: stamp,
    updated_at: stamp,
  })
  return {
    '0193a1c2-7d4e-7f00-8b00-000000000001': [
      task(1, 'Laravel-API opzetten', true),
      task(2, 'Takenlijst per project', false, 14),
      task(3, 'GitHub-issues synchroniseren', false, null, true),
      task(4, 'woning: switch plaatsen', false),
      task(5, 'woning: AP omzetten', false),
    ],
    // Meldingen are cards on their project's board (ADR 0033).
    [reportProjectId]: reportTasks.map((card, index) => ({
      ...task(31 + index, card.title, false),
      id: card.id,
      report_id: card.report_id,
      status: card.status,
    })),
  }
}

/** Project fields that follow from its tasks, as the backend computes them (ADR 0016). */
function withTaskCounts(project: MockProject, tasks: MockTask[] | undefined): MockProject {
  const total = tasks?.length ?? 0
  const done = tasks?.filter((t) => t.done).length ?? 0
  return total === 0
    ? { ...project, progress: project.manual_progress, progress_from_tasks: false, tasks_done: 0, tasks_doing: 0, tasks_total: 0 }
    : { ...project, progress: Math.round((100 * done) / total), progress_from_tasks: true, tasks_done: done, tasks_doing: tasks?.filter((t) => t.status === 'doing').length ?? 0, tasks_total: total }
}

/**
 * Default API answers for screens; tests override single routes where they need another state.
 * The returned state is mutable: a test (or a mocked login) can switch the visitor mid-flow.
 */
export async function mockApi(page: Page, visitor: Visitor = 'owner'): Promise<MockState> {
  const state: MockState = { visitor, projects: sampleProjects(), ideas: sampleIdeas(), tasks: sampleTasks(), tags: sampleTags(), sections: {}, pwaParts: ['start', 'projects', 'reports', 'capture', 'push'], pushSubscribed: false, pushTopics: ['questions', 'testing', 'mentions', 'new_reports', 'monitors', 'cook_timers', 'lists'].map((topic) => ({ topic, enabled: topic !== 'lists' })) }
  await mockProjects(page, state)
  await mockTags(page, state)
  await mockSearch(page, state)
  // Registered after the projects mock, so these routes win for /api/projects/activity and …/:id/activity.
  await mockActivity(page, state)
  await mockSummaries(page, state)
  await mockIdeas(page, state)
  await mockTasks(page, state)
  await mockDashboard(page, state)
  await mockLists(page)
  // Status monitor (ADR 0071): no monitors, so the screens show their empty state.
  await page.route('**/api/monitors', (route) => route.fulfill({ json: { data: [] } }))
  await mockExternalSources(page)
  await mockReports(page, () => state.visitor === 'owner-without-2fa')
  await page.route('**/sanctum/csrf-cookie', (route) =>
    route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=e2e; Path=/; SameSite=Lax' } }),
  )
  await page.route('**/api/me', (route) => {
    if (state.visitor === 'guest') {
      return route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
    }
    return route.fulfill({ json: { ...owner, two_factor_enabled: state.visitor === 'owner' } })
  })
  await page.route('**/api/auth/logout', (route) => {
    state.visitor = 'guest'
    return route.fulfill({ status: 204 })
  })
  // GitHub koppeling (ADR 0021): an installed app, the state with the most to show.
  await page.route('**/api/github/app', (route) =>
    route.fulfill({
      json: {
        data: {
          app: { name: 'Dashboard a1b2c3', slug: 'dashboard-a1b2c3', owner: 'eigenaar', html_url: 'https://github.com/apps/dashboard-a1b2c3', settings_url: 'https://github.com/settings/apps/dashboard-a1b2c3', created_at: '2026-12-07T10:00:00Z' },
          installation: {
            account: 'eigenaar',
            url: 'https://github.com/settings/installations/42',
            installed_at: '2026-12-07T10:05:00Z',
            permissions_checked_at: '2026-12-07T10:06:00Z',
            // One missing permission, so the koppeling screen shows the "accept on GitHub" steps (ADR 0022).
            missing_permissions: [{ name: 'actions', purpose: 'CI-status' }],
            permissions_url: 'https://github.com/settings/apps/dashboard-a1b2c3/permissions',
          },
          pending: null,
          error: null,
        },
      },
    }),
  )
  // Live house page (ADR 0077): an invented house and sensor, never the real one.
  await page.route('**/api/house/connection', (route) =>
    route.fulfill({ json: { data: { base_url: 'https://home.example.com', entity_id: 'sensor.voorbeeld_vermogen', token_hint: 'Ab12', error: null, checked_at: '2026-12-22T10:00:00Z' } } }),
  )
  await page.route('**/api/house/model', (route) => route.fulfill({ json: { data: { uploaded_at: '2026-12-22T10:00:00Z', model: exampleHouse } } }))
  await page.route('**/api/house/room', (route) => route.fulfill({ json: { data: [] } }))
  // Without a device file /huis shows only the house; /huis/voorbeeld has devices and values of its own.
  await page.route('**/api/house/devices', (route) => route.fulfill({ json: { data: null } }))
  await page.route('**/api/house/live', (route) =>
    route.fulfill({
      json: { data: { connected: true, live: true, error: null, value: { name: 'Voorbeeld vermogen', state: '412.5', unit: 'W', changed_at: '2026-12-22T10:00:00Z', seen_at: '2026-12-22T10:00:01Z' } } },
    }),
  )
  // AI-koppeling (ADR 0025): one connected client; revoking it succeeds.
  await page.route(/\/api\/mcp\/clients(\/[^/?]+)?$/, (route) =>
    route.request().method() === 'DELETE'
      ? route.fulfill({ status: 204 })
      : route.fulfill({
          json: { data: [{ id: '0193a1c2-7d4e-7f00-8f00-000000000001', name: 'Claude', redirect_host: 'claude.ai', connected_at: '2026-12-07T11:00:00Z', last_token_at: '2026-12-07T15:00:00Z' }] },
        }),
  )
  // Gebruikers (ADR 0026): the owner, a member with one project and a builder that is blocked.
  await page.route(/\/api\/users(\/[^/?]+)?$/, (route) =>
    route.fulfill({
      json: {
        data: [
          { ...owner, blocked_at: null, project_ids: [], tester_project_ids: [], created_at: '2026-12-01T10:00:00Z' },
          { id: '0193a1c2-7d4e-7f00-8a00-000000000002', name: 'Compagnon', email: 'lid@example.com', role: 'member', two_factor_enabled: true, blocked_at: null, project_ids: [state.projects[0]?.id ?? '0193a1c2-7d4e-7f00-8b00-000000000001'], tester_project_ids: [state.projects[0]?.id ?? '0193a1c2-7d4e-7f00-8b00-000000000001'], created_at: '2026-12-07T19:00:00Z' },
          { id: '0193a1c2-7d4e-7f00-8a00-000000000003', name: 'Bouwer', email: 'bouwer@example.com', role: 'builder', two_factor_enabled: false, blocked_at: '2026-12-07T20:00:00Z', project_ids: [], tester_project_ids: [], created_at: '2026-12-07T19:30:00Z' },
          { id: '0193a1c2-7d4e-7f00-8a00-000000000004', name: 'Webshop-bouwer', email: 'webshop-bouwer@example.com', role: 'builder', two_factor_enabled: false, blocked_at: null, project_ids: [], tester_project_ids: [], created_at: '2026-12-09T06:00:00Z' },
        ],
      },
    }),
  )
  // Bouwtokens (ADR 0034): one active token with a long name, one revoked; revoking succeeds.
  await page.route(/\/api\/builder-tokens(\/[^/?]+)?$/, (route) =>
    route.request().method() === 'DELETE'
      ? route.fulfill({ status: 204 })
      : route.fulfill({
          json: {
            data: [
              { id: '0193a1c2-7d4e-7f00-8f00-000000000011', user_id: '0193a1c2-7d4e-7f00-8a00-000000000004', user_name: 'Webshop-bouwer', name: 'Geplande meldingentaak die elk uur van 08:00 tot 22:00 draait', hint: 'Ab12', expires_at: null, last_used_at: '2026-12-09T07:00:00Z', revoked_at: null, created_at: '2026-12-09T06:30:00Z', active: true },
              { id: '0193a1c2-7d4e-7f00-8f00-000000000012', user_id: '0193a1c2-7d4e-7f00-8a00-000000000004', user_name: 'Webshop-bouwer', name: 'Proef', hint: 'Zz99', expires_at: null, last_used_at: null, revoked_at: '2026-12-09T06:20:00Z', created_at: '2026-12-09T06:10:00Z', active: false },
            ],
          },
        }),
  )
  await page.route('**/api/auth/user/confirmed-password-status', (route) => route.fulfill({ json: { confirmed: true } }))
  await page.route('**/api/account/notifications', (route) => route.fulfill({ json: { data: { notify_questions: true } } }))
  await page.route('**/api/pwa/config', (route) =>
    route.fulfill({ json: { data: { enabled: true, parts: state.pwaParts } } }),
  )
  await page.route('**/api/pwa/settings', (route) => {
    const part = (roles: string[]) => ({ enabled: true, roles })
    return route.fulfill({
      json: {
        data: {
          enabled: true,
          parts: { start: part(['owner', 'member']), projects: part(['owner', 'member']), reports: part(['owner', 'member']), capture: part(['owner']), push: part(['owner', 'member']) },
        },
      },
    })
  })
  await page.route('**/api/pwa/push*', (route) =>
    route.fulfill({ json: { data: { public_key: 'B'.repeat(87), subscribed: state.pushSubscribed, topics: state.pushTopics } } }),
  )
  await page.route('**/api/pwa/push/topics', (route) => {
    const { topic, enabled } = route.request().postDataJSON() as { topic: string; enabled: boolean }
    state.pushTopics = state.pushTopics.map((entry) => (entry.topic === topic ? { topic, enabled } : entry))
    return route.fulfill({ json: { data: { topics: state.pushTopics } } })
  })
  await page.route('**/api/access', (route) =>
    route.fulfill({ json: { data: { configured: false, enabled: true, through_access: false, updated_at: null } } }),
  )
  await page.route('**/api/oauth/pending', (route) =>
    route.fulfill({
      json: {
        data: {
          client_name: 'Claude',
          redirect_host: 'claude.ai',
          scopes: [{ id: 'mcp:use', description: 'Projecten, taken en ideeën lezen en bijwerken' }],
          auth_token: 'e2e-auth-token',
          csrf_token: 'e2e-csrf-token',
        },
      },
    }),
  )
  return state
}

/**
 * Mocked GitHub activity (ADR 0022) for every project with a repository: a failing CI run, open pull requests, a
 * release with commits after it and long commit messages, the content with the most to lay out.
 */
async function mockActivity(page: Page, state: MockState): Promise<void> {
  const stamp = '2026-12-07T10:00:00Z'
  const sha = 'a'.repeat(40)
  const full = (project: MockProject) => ({
    project_id: project.id,
    github_repo: project.github_repo,
    ci_state: 'failure',
    open_pulls: 3,
    release_tag: 'v0.12.0',
    commits_since_release: 4,
    unavailable: [],
    error: null,
    fetched_at: stamp,
    default_branch: 'master',
    ci_url: 'https://github.com/danieldh00/Basisproject/actions/runs/1',
    ci_at: stamp,
    pulls: [
      { number: 58, title: 'GitHub-activiteit en live versie per project op de kaart en in het zijpaneel', draft: true, author: 'danieldh00', at: stamp, url: 'https://github.com/danieldh00/Basisproject/pull/58' },
      { number: 57, title: 'Zoeken over projecten, taken en ideeën', draft: false, author: 'danieldh00', at: stamp, url: 'https://github.com/danieldh00/Basisproject/pull/57' },
    ],
    commits: [
      { sha, message: 'Een heel lange commitboodschap die op een smal scherm netjes moet afbreken zonder het paneel op te rekken', author: 'danieldh00', at: stamp, url: `https://github.com/danieldh00/Basisproject/commit/${sha}` },
      { sha: 'b'.repeat(40), message: 'Afhankelijkheden bijgewerkt', author: null, at: stamp, url: `https://github.com/danieldh00/Basisproject/commit/${'b'.repeat(40)}` },
    ],
    release_url: 'https://github.com/danieldh00/Basisproject/releases/tag/v0.12.0',
    release_at: stamp,
    attempted_at: stamp,
  })
  const linked = () => state.projects.filter((p) => p.github_repo !== null && p.archived_at === null)
  await page.route(/\/api\/projects\/activity$/, (route) => route.fulfill({ json: { data: linked().map(full) } }))
  await page.route(/\/api\/projects\/[^/]+\/activity$/, (route) => {
    const id = new URL(route.request().url()).pathname.split('/')[3]
    const project = state.projects.find((p) => p.id === id)
    if (project === undefined) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    return route.fulfill({ json: { data: project.github_repo === null ? null : full(project) } })
  })
}

/**
 * Mocked projects overview (ADR 0036), computed from the in-memory tasks like the backend: open tasks per status, open
 * report cards, and the first three open tasks (bezig, wacht, te doen, each in board order). Registered after the
 * projects mock, so it wins for /api/projects/summaries.
 */
async function mockSummaries(page: Page, state: MockState): Promise<void> {
  const rank: Record<MockTask['status'], number> = { doing: 1, waiting: 2, todo: 3, done: 4 }
  await page.route(/\/api\/projects\/summaries$/, (route) =>
    route.fulfill({
      json: {
        data: state.projects
          .filter((project) => project.archived_at === null)
          .map((project) => {
            const open = (state.tasks[project.id] ?? []).filter((task) => !task.done)
            const count = (status: MockTask['status']) => open.filter((task) => task.status === status).length
            return {
              project_id: project.id,
              todo: count('todo'),
              doing: count('doing'),
              waiting: count('waiting'),
              reports_open: open.filter((task) => task.report_id !== null).length,
              waiting_on_you: 0,
              top_tasks: [...open]
                .sort((left, right) => rank[left.status] - rank[right.status] || left.position - right.position)
                .slice(0, 3)
                .map((task) => ({
                  id: task.id,
                  title: task.title,
                  status: task.status,
                  report: task.report_id === null ? null : { id: task.report_id, code: task.title.slice(0, 8), waiting_on: null },
                })),
            }
          }),
      },
    }),
  )
}

/** Mocked projects API (ADR 0014): list, show, create, update, archive and restore on `state.projects`. */
async function mockProjects(page: Page, state: MockState): Promise<void> {
  const counted = (project: MockProject) => withTaskCounts(project, state.tasks[project.id])
  const one = (project: MockProject | undefined) => (project ? { json: { data: counted(project) } } : { status: 404, json: { message: 'Not found.' } })
  await page.route(/\/api\/projects(\/[^/?]+)?(\/archive|\/github-sync)?(\?.*)?$/, async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const [, , , id, action] = url.pathname.split('/')
    const archive = action === 'archive' ? action : undefined
    const project = state.projects.find((p) => p.id === id)
    const method = request.method()
    if (id === undefined && method === 'GET') {
      const archived = url.searchParams.get('archived') === '1'
      return route.fulfill({ json: { data: state.projects.filter((p) => (p.archived_at !== null) === archived).map(counted) } })
    }
    if (id === undefined && method === 'POST') {
      const n = state.projects.length + 1
      const { tags, ...body } = request.postDataJSON() as Partial<MockProject> & { tags?: string[] }
      const created: MockProject = {
        created_at: stamp,
        updated_at: stamp,
        archived_at: null,
        name: '',
        id: `0193a1c2-7d4e-7f00-8c00-${String(n).padStart(12, '0')}`,
        code: `PRJ-${String(n).padStart(4, '0')}`,
        description: null,
        priority: 'normal',
        status: 'planned',
        status_auto: true,
        claude_may_approve: false,
        progress: 0,
        manual_progress: 0,
        progress_from_tasks: false,
        tasks_done: 0,
        tasks_doing: 0,
        tasks_total: 0,
        github_repo: null,
        github_synced_at: null,
        github_sync_attempted_at: null,
        github_sync_error: null,
        ...body,
        tags: tagsNamed(state, tags ?? []),
      }
      created.manual_progress = created.progress
      state.projects.push(created)
      return route.fulfill({ status: 201, json: { data: created } })
    }
    if (project === undefined) return route.fulfill(one(undefined))
    if (action === 'github-sync') {
      // The queue would run the sync; the mock finishes it at once.
      const answer = counted(project)
      project.github_synced_at = '2026-12-06T12:00:00.000000Z'
      project.github_sync_attempted_at = project.github_synced_at
      return route.fulfill({ status: 202, json: { data: answer } })
    }
    if (archive !== undefined) {
      project.archived_at = method === 'POST' ? stamp : null
      return route.fulfill(one(project))
    }
    if (method === 'PATCH') {
      const { tags, ...body } = request.postDataJSON() as Partial<MockProject> & { tags?: string[] }
      Object.assign(project, body, body.progress === undefined ? {} : { manual_progress: body.progress })
      if (tags !== undefined) project.tags = tagsNamed(state, tags)
    }
    return route.fulfill(one(project))
  })
}

/** Mocked ideas API (ADR 0015): list, show, create, update, archive, restore and convert on `state.ideas`. */
async function mockIdeas(page: Page, state: MockState): Promise<void> {
  const one = (idea: MockIdea | undefined, status = 200) => (idea ? { status, json: { data: idea } } : { status: 404, json: { message: 'Not found.' } })
  await page.route(/\/api\/ideas(\/[^/?]+)?(\/archive|\/convert)?(\?.*)?$/, async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const [, , , id, action] = url.pathname.split('/')
    const idea = state.ideas.find((i) => i.id === id)
    const method = request.method()
    if (id === undefined && method === 'GET') {
      const archived = url.searchParams.get('archived') === '1'
      return route.fulfill({ json: { data: state.ideas.filter((i) => (i.archived_at !== null) === archived) } })
    }
    if (id === undefined && method === 'POST') {
      const n = state.ideas.length + 1
      const { tags, ...body } = request.postDataJSON() as Partial<MockIdea> & { tags?: string[] }
      const created: MockIdea = {
        id: `0193a1c2-7d4e-7f00-8e00-${String(n).padStart(12, '0')}`,
        code: `IDE-${String(n).padStart(4, '0')}`,
        title: '',
        description: null,
        status: 'new',
        project: null,
        converted_at: null,
        archived_at: null,
        created_at: stamp,
        updated_at: stamp,
        ...body,
        tags: tagsNamed(state, tags ?? []),
      }
      state.ideas.unshift(created)
      return route.fulfill(one(created, 201))
    }
    if (idea === undefined) return route.fulfill(one(undefined))
    if (action === 'archive') {
      idea.archived_at = method === 'POST' ? stamp : null
      return route.fulfill(one(idea))
    }
    if (action === 'convert') {
      if (idea.status === 'converted') return route.fulfill({ status: 409, json: { message: 'Al omgezet.', code: 'already_converted' } })
      const n = state.projects.length + 1
      const project: MockProject = {
        id: `0193a1c2-7d4e-7f00-8c00-${String(n).padStart(12, '0')}`,
        code: `PRJ-${String(n).padStart(4, '0')}`,
        name: idea.title,
        description: idea.description,
        status: 'planned',
        status_auto: true,
        claude_may_approve: false,
        priority: 'normal',
        progress: 0,
        manual_progress: 0,
        progress_from_tasks: false,
        tasks_done: 0,
        tasks_doing: 0,
        tasks_total: 0,
        github_repo: null,
        github_synced_at: null,
        github_sync_attempted_at: null,
        github_sync_error: null,
        archived_at: null,
        created_at: stamp,
        updated_at: stamp,
        tags: [],
      }
      state.projects.push(project)
      Object.assign(idea, { status: 'converted', project: { id: project.id, code: project.code, name: project.name }, converted_at: stamp })
      return route.fulfill(one(idea, 201))
    }
    if (method === 'PATCH') {
      const { tags, ...body } = request.postDataJSON() as Partial<MockIdea> & { tags?: string[] }
      Object.assign(idea, body)
      if (tags !== undefined) idea.tags = tagsNamed(state, tags)
    }
    return route.fulfill(one(idea))
  })
}

/** Mocked tasks API (ADR 0016, 0026): list, create, update, delete and move tasks; sections and the prefix conversion. */
async function mockTasks(page: Page, state: MockState): Promise<void> {
  const ordered = (tasks: MockTask[]): MockTask[] => [...tasks].sort((a, b) => a.position - b.position)
  const renumber = (tasks: MockTask[]): void => {
    tasks.forEach((t, i) => {
      t.position = i
    })
  }
  const prefix = /^\s*([^:\n]{1,40}?)\s*:\s*(\S.*)$/su

  await page.route(/\/api\/projects\/[^/]+\/task-sections(\/[^/?]+)?$/, async (route) => {
    const request = route.request()
    const [, , , projectId = '', , sectionId] = new URL(request.url()).pathname.split('/')
    const sections = (state.sections[projectId] ??= [])
    if (request.method() === 'POST') {
      const { name } = request.postDataJSON() as { name: string }
      const created = { id: `0193a1c2-7d4e-7f00-8f20-${String(sections.length + 1).padStart(12, '0')}`, name, position: sections.length }
      sections.push(created)
      return route.fulfill({ status: 201, json: { data: created } })
    }
    const section = sections.find((s) => s.id === sectionId)
    if (section === undefined) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    if (request.method() === 'DELETE') {
      state.sections[projectId] = sections.filter((s) => s.id !== sectionId)
      for (const t of state.tasks[projectId] ?? []) if (t.section_id === sectionId) t.section_id = null
      return route.fulfill({ status: 204 })
    }
    const body = request.postDataJSON() as { name?: string }
    if (body.name !== undefined) section.name = body.name
    return route.fulfill({ json: { data: section } })
  })

  // The conversation of a task (ADR 0037): a builder's question, and the owner's reply is added to it.
  const comments: Record<string, { id: string; author: string | null; via: 'mcp' | 'dashboard'; body: string; created_at: string }[]> = {}
  await page.route(/\/api\/projects\/[^/]+\/tasks\/[^/]+\/comments$/, async (route) => {
    const request = route.request()
    const taskId = new URL(request.url()).pathname.split('/')[5] ?? ''
    const task = Object.values(state.tasks).flat().find((t) => t.id === taskId)
    if (task === undefined) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    const list = (comments[taskId] ??= task.comment_count > 0
      ? [{ id: '0193a1c2-7d4e-7f00-8f30-000000000001', author: 'AquaTech-bouwer', via: 'mcp', body: 'Moet de sync ook gesloten issues ophalen?', created_at: stamp }]
      : [])
    if (request.method() === 'POST') {
      const body = request.postDataJSON() as { body: string }
      const created = { id: `0193a1c2-7d4e-7f00-8f30-${String(list.length + 2).padStart(12, '0')}`, author: 'Daniël', via: 'dashboard' as const, body: body.body, created_at: stamp }
      list.push(created)
      task.comment_count = list.length
      return route.fulfill({ status: 201, json: { data: created } })
    }
    return route.fulfill({ json: { data: list } })
  })

  await page.route(/\/api\/projects\/[^/]+\/tasks(\/[^/?]+)?(\/move|\/archive)?$/, async (route) => {
    const request = route.request()
    const [, , , projectId = '', , taskId, action] = new URL(request.url()).pathname.split('/')
    if (!state.projects.some((p) => p.id === projectId)) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    const tasks = (state.tasks[projectId] ??= [])
    const sections = (state.sections[projectId] ??= [])
    const method = request.method()
    // Archive (ADR 0039): archived tasks are off the board.
    const onBoard = tasks.filter((t) => t.archived_at === null)
    if (taskId === 'archive') return route.fulfill({ json: { data: tasks.filter((t) => t.archived_at !== null) } })
    if (taskId === 'archive-done') {
      const done = onBoard.filter((t) => t.done)
      for (const t of done) t.archived_at = stamp
      return route.fulfill({ json: { data: { archived: done.length } } })
    }
    if (taskId === undefined && method === 'GET') return route.fulfill({
        json: { data: ordered(onBoard), sections, reports: Object.fromEntries(Object.entries(reportCards()).filter(([id]) => tasks.some((t) => t.report_id === id))) },
      })
    if (taskId === 'sections-from-prefixes') {
      let moved = 0
      let made = 0
      for (const t of tasks) {
        const match = t.section_id === null && t.github_issue_number === null ? prefix.exec(t.title) : null
        if (match === null) continue
        const name = (match[1] ?? '').trim()
        let section = sections.find((s) => s.name.toLowerCase() === name.toLowerCase())
        if (section === undefined) {
          section = { id: `0193a1c2-7d4e-7f00-8f20-${String(sections.length + 1).padStart(12, '0')}`, name: name.charAt(0).toUpperCase() + name.slice(1), position: sections.length }
          sections.push(section)
          made++
        }
        t.section_id = section.id
        t.title = (match[2] ?? '').trim()
        moved++
      }
      return route.fulfill({ json: { data: { tasks: moved, sections: made } } })
    }
    if (taskId === undefined && method === 'POST') {
      const n = Object.values(state.tasks).flat().length + 100
      const body = request.postDataJSON() as { title: string; section_id?: string | null; description?: string; status?: MockTask['status'] }
      const status = body.status ?? 'todo'
      const created: MockTask = {
        id: `0193a1c2-7d4e-7f00-8f10-${String(n).padStart(12, '0')}`,
        section_id: body.section_id ?? null,
        title: body.title,
        description: body.description ?? null,
        status,
        done: status === 'done',
        done_at: status === 'done' ? stamp : null,
        position: tasks.length,
        github_issue_number: null,
        report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null,
        created_at: stamp,
        updated_at: stamp,
      }
      tasks.push(created)
      return route.fulfill({ status: 201, json: { data: created } })
    }
    const task = tasks.find((t) => t.id === taskId)
    if (task === undefined) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    if (action === 'move') {
      const { section_id: sectionId, before_id: beforeId = null } = request.postDataJSON() as { section_id: string | null; before_id?: string | null }
      const rest = ordered(tasks).filter((t) => t.id !== task.id)
      const before = beforeId === null ? -1 : rest.findIndex((t) => t.id === beforeId)
      const last = rest.map((t) => t.section_id).lastIndexOf(sectionId)
      rest.splice(before >= 0 ? before : last >= 0 ? last + 1 : rest.length, 0, task)
      task.section_id = sectionId
      renumber(rest)
      return route.fulfill({ json: { data: task } })
    }
    if (action === 'archive') {
      if (method === 'POST' && !task.done) return route.fulfill({ status: 422, json: { message: 'Alleen een afgeronde taak kan naar het archief.', errors: {} } })
      task.archived_at = method === 'POST' ? stamp : null
      return route.fulfill({ json: { data: task } })
    }
    if (method === 'DELETE') {
      state.tasks[projectId] = tasks.filter((t) => t.id !== taskId)
      return route.fulfill({ status: 204 })
    }
    const body = request.postDataJSON() as { done?: boolean; title?: string; description?: string | null; status?: MockTask['status'] }
    if (body.title !== undefined) task.title = body.title
    if (body.description !== undefined) task.description = body.description
    const status = body.status ?? (body.done === undefined ? undefined : body.done ? 'done' : 'todo')
    if (status !== undefined) {
      task.status = status
      task.done = status === 'done'
      task.done_at = task.done ? stamp : null
      if (!task.done) task.archived_at = null
    }
    return route.fulfill({ json: { data: task } })
  })
}

/** Mocked start screen API; projects and ideas are counted from the state, so they match the other screens. */
async function mockDashboard(page: Page, state: MockState): Promise<void> {
  await page.route('**/api/dashboard', (route) =>
    route.fulfill({
      json: {
        data: {
          lists: { lists: 2, open_items: 4 },
          tasks: { open: 6, waiting: 1 },
          recipes: 23,
          bottles: 31,
          active_projects: state.projects.filter((p) => p.archived_at === null && p.status === 'active').length,
          open_ideas: state.ideas.filter((i) => i.archived_at === null && i.status !== 'converted').length,
          sources: 1,
        },
      },
    }),
  )
}

/** The tags with these names; an unknown name becomes a new grey tag, as the API does. */
function tagsNamed(state: MockState, names: string[]): MockTag[] {
  return names.map((name) => {
    let tag = state.tags.find((candidate) => candidate.name === name)
    if (tag === undefined) {
      tag = { id: `0193a1c2-7d4e-7f00-8f00-${String(state.tags.length + 1).padStart(12, '0')}`, name, color: 'gray' }
      state.tags.push(tag)
    }
    return tag
  })
}

/** Mocked tags API (ADR 0024): list with use counts, rename/recolour and delete on `state.tags`. */
async function mockTags(page: Page, state: MockState): Promise<void> {
  const usage = (tag: MockTag) => ({
    ...tag,
    project_count: state.projects.filter((p) => p.tags.some((t) => t.id === tag.id)).length,
    idea_count: state.ideas.filter((i) => i.tags.some((t) => t.id === tag.id)).length,
  })
  await page.route(/\/api\/tags(\/[^/?]+)?$/, async (route) => {
    const request = route.request()
    const id = new URL(request.url()).pathname.split('/')[3]
    const method = request.method()
    if (id === undefined) {
      return route.fulfill({ json: { data: [...state.tags].sort((a, b) => a.name.localeCompare(b.name)).map(usage) } })
    }
    const tag = state.tags.find((candidate) => candidate.id === id)
    if (tag === undefined) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
    if (method === 'DELETE') {
      state.tags = state.tags.filter((candidate) => candidate.id !== id)
      for (const item of [...state.projects, ...state.ideas]) item.tags = item.tags.filter((t) => t.id !== id)
      return route.fulfill({ status: 204 })
    }
    if (method === 'PATCH') Object.assign(tag, request.postDataJSON() as Partial<MockTag>)
    return route.fulfill({ json: { data: usage(tag) } })
  })
}

/** Mocked search (ADR 0024): case-insensitive "contains" over projects, tasks and ideas, plus tag filter. */
async function mockSearch(page: Page, state: MockState): Promise<void> {
  await page.route(/\/api\/search(\?.*)?$/, (route) => {
    const params = new URL(route.request().url()).searchParams
    const term = (params.get('q') ?? '').toLowerCase()
    const tags = params.getAll('tags[]')
    const archived = params.get('archived') === '1'
    const limit = Number(params.get('limit') ?? '10')
    const matches = (text: string) => term === '' || text.toLowerCase().includes(term)
    const tagged = (item: { tags: MockTag[] }) => tags.every((name) => item.tags.some((t) => t.name === name))
    const inScope = (item: { archived_at: string | null }) => archived || item.archived_at === null
    const page = <T>(items: T[]) => ({ items: items.slice(0, limit), more: items.length > limit })
    const projects = state.projects.filter((p) => inScope(p) && tagged(p))
    return route.fulfill({
      json: {
        data: {
          projects: page(projects.filter((p) => matches(p.name) || matches(p.code)).map((p) => ({ id: p.id, code: p.code, name: p.name, status: p.status, archived: p.archived_at !== null, tags: p.tags }))),
          tasks: page(projects.flatMap((p) => (state.tasks[p.id] ?? []).filter((t) => matches(t.title)).map((t) => ({ id: t.id, title: t.title, done: t.done, project: { id: p.id, code: p.code, name: p.name } })))),
          ideas: page(state.ideas.filter((i) => inScope(i) && tagged(i) && (matches(i.title) || matches(i.code))).map((i) => ({ id: i.id, code: i.code, title: i.title, status: i.status, archived: i.archived_at !== null, tags: i.tags }))),
        },
      },
    })
  })
}
