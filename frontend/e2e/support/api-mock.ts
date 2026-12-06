import type { Page } from '@playwright/test'

export const owner = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  name: 'Eigenaar',
  email: 'eigenaar@example.com',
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
}

export interface MockProject {
  id: string
  code: string
  name: string
  description: string | null
  status: 'planned' | 'active' | 'on_hold' | 'done'
  priority: 'low' | 'normal' | 'high'
  progress: number
  archived_at: string | null
  created_at: string
  updated_at: string
}

const stamp = '2026-12-06T11:40:00.000000Z'

/** A believable board: every column filled, one high priority, one archived. */
export function sampleProjects(): MockProject[] {
  const make = (n: number, name: string, status: MockProject['status'], progress: number, extra: Partial<MockProject> = {}): MockProject => ({
    id: `0193a1c2-7d4e-7f00-8b00-${String(n).padStart(12, '0')}`,
    code: `PRJ-${String(n).padStart(4, '0')}`,
    name,
    description: null,
    status,
    priority: 'normal',
    progress,
    archived_at: null,
    created_at: stamp,
    updated_at: stamp,
    ...extra,
  })
  return [
    make(1, 'Dashboard-fundament', 'active', 45, { priority: 'high', description: 'Laravel-API en Vue-SPA.' }),
    make(2, 'Thuisnetwerk vernieuwen met VLAN\'s voor IoT en gasten', 'active', 70),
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
    ...extra,
  })
  return [
    make(5, 'Kassasysteem voor de sportclub koppelen aan iDEAL en de ledenadministratie', 'new'),
    make(4, 'Back-up van de NAS ook naar een tweede locatie', 'exploring', { description: 'Restic naar een Storage Box.' }),
    make(3, 'Thuisautomatisering: verwarming per kamer', 'parked'),
    make(2, 'Statuspagina voor klantomgevingen', 'converted', {
      project: { id: '0193a1c2-7d4e-7f00-8b00-000000000005', code: 'PRJ-0005', name: 'Website klant' },
      converted_at: stamp,
    }),
    make(1, 'Oude printer verkopen', 'new', { archived_at: stamp }),
  ]
}

/**
 * Default API answers for screens; tests override single routes where they need another state.
 * The returned state is mutable: a test (or a mocked login) can switch the visitor mid-flow.
 */
export async function mockApi(page: Page, visitor: Visitor = 'owner'): Promise<MockState> {
  const state: MockState = { visitor, projects: sampleProjects(), ideas: sampleIdeas() }
  await mockProjects(page, state)
  await mockIdeas(page, state)
  await mockDashboard(page, state)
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
  await page.route('**/api/auth/user/confirmed-password-status', (route) => route.fulfill({ json: { confirmed: true } }))
  return state
}

/** Mocked projects API (ADR 0014): list, show, create, update, archive and restore on `state.projects`. */
async function mockProjects(page: Page, state: MockState): Promise<void> {
  const one = (project: MockProject | undefined) => (project ? { json: { data: project } } : { status: 404, json: { message: 'Not found.' } })
  await page.route(/\/api\/projects(\/[^/?]+)?(\/archive)?(\?.*)?$/, async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const [, , , id, archive] = url.pathname.split('/')
    const project = state.projects.find((p) => p.id === id)
    const method = request.method()
    if (id === undefined && method === 'GET') {
      const archived = url.searchParams.get('archived') === '1'
      return route.fulfill({ json: { data: state.projects.filter((p) => (p.archived_at !== null) === archived) } })
    }
    if (id === undefined && method === 'POST') {
      const n = state.projects.length + 1
      const body = request.postDataJSON() as Partial<MockProject>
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
        progress: 0,
        ...body,
      }
      state.projects.push(created)
      return route.fulfill({ status: 201, json: { data: created } })
    }
    if (project === undefined) return route.fulfill(one(undefined))
    if (archive !== undefined) {
      project.archived_at = method === 'POST' ? stamp : null
      return route.fulfill(one(project))
    }
    if (method === 'PATCH') Object.assign(project, request.postDataJSON() as Partial<MockProject>)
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
      const body = request.postDataJSON() as Partial<MockIdea>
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
        priority: 'normal',
        progress: 0,
        archived_at: null,
        created_at: stamp,
        updated_at: stamp,
      }
      state.projects.push(project)
      Object.assign(idea, { status: 'converted', project: { id: project.id, code: project.code, name: project.name }, converted_at: stamp })
      return route.fulfill(one(idea, 201))
    }
    if (method === 'PATCH') Object.assign(idea, request.postDataJSON() as Partial<MockIdea>)
    return route.fulfill(one(idea))
  })
}

/** Mocked start screen API, derived from `state.projects` and `state.ideas` so it matches the other screens. */
async function mockDashboard(page: Page, state: MockState): Promise<void> {
  await page.route('**/api/dashboard', (route) => {
    const current = state.projects.filter((p) => p.archived_at === null)
    const count = (status: MockProject['status']) => current.filter((p) => p.status === status).length
    const rank = { high: 0, normal: 1, low: 2 } as const
    const active = current.filter((p) => p.status === 'active').sort((a, b) => rank[a.priority] - rank[b.priority])
    return route.fulfill({
      json: {
        data: {
          project_counts: { planned: count('planned'), active: count('active'), on_hold: count('on_hold'), done: count('done') },
          active_projects: active.slice(0, 8),
          // state.ideas is kept newest first (a new idea is unshifted), like the API orders them.
          recent_ideas: state.ideas.filter((i) => i.archived_at === null && i.status !== 'converted').slice(0, 5),
        },
      },
    })
  })
}
