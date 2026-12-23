import type { Visitor } from './api-mock'

/**
 * Every screen (route) of the SPA, with the view file that renders it and the API mocks it
 * needs. Layout and axe tests run per screen; add a screen here when adding a route.
 */
export interface Screen {
  name: string
  path: string
  /** View file relative to `frontend/`, used to select screens touched by a PR. */
  view: string
  /** Who is signed in when the screen is checked (see `mockApi`); defaults to the owner. */
  visitor?: Visitor
}

export const screens: Screen[] = [
  // The mobile app under /pwa (ADR 0053).
  { name: 'pwa-start', path: '/pwa/', view: 'src/pwa/views/StartView.vue' },
  { name: 'pwa-projects', path: '/pwa/projecten', view: 'src/pwa/views/ProjectsView.vue' },
  { name: 'pwa-project', path: '/pwa/projecten/0193a1c2-7d4e-7f00-8b00-000000000001', view: 'src/pwa/views/ProjectView.vue' },
  { name: 'pwa-reports', path: '/pwa/meldingen', view: 'src/pwa/views/ReportsView.vue' },
  { name: 'pwa-report', path: '/pwa/meldingen/0193a1c2-7d4e-7f00-8c00-000000000001', view: 'src/pwa/views/ReportView.vue' },
  { name: 'pwa-report-testing', path: '/pwa/meldingen/0193a1c2-7d4e-7f00-8c00-000000000003', view: 'src/pwa/views/ReportView.vue' },
  { name: 'pwa-capture', path: '/pwa/vastleggen', view: 'src/pwa/views/CaptureView.vue' },
  { name: 'pwa-more', path: '/pwa/meer', view: 'src/pwa/views/MoreView.vue' },
  { name: 'pwa-login', path: '/pwa/inloggen', view: 'src/pwa/views/LoginView.vue', visitor: 'guest' },
  { name: 'pwa-settings', path: '/instellingen/app', view: 'src/views/PwaSettingsView.vue' },
  { name: 'home', path: '/', view: 'src/views/HomeView.vue' },
  { name: 'lists', path: '/lijstjes', view: 'src/views/ListsView.vue' },
  { name: 'list', path: '/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001', view: 'src/views/ListsView.vue' },
  { name: 'list-item', path: '/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001/item/0193a1c2-7d4e-7f00-9100-000000000001', view: 'src/views/ListsView.vue' },
  { name: 'list-settings', path: '/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001/instellingen', view: 'src/views/ListsView.vue' },
  { name: 'list-template-new', path: '/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001/sjabloon', view: 'src/views/ListsView.vue' },
  { name: 'projects', path: '/projecten', view: 'src/views/ProjectsView.vue' },
  { name: 'project', path: '/projecten/0193a1c2-7d4e-7f00-8b00-000000000001', view: 'src/views/ProjectView.vue' },
  { name: 'pwa-report-approved-by-claude', path: '/pwa/meldingen/0193a1c2-7d4e-7f00-8c00-000000000004', view: 'src/pwa/views/ReportView.vue' },
  { name: 'project-edit', path: '/projecten/0193a1c2-7d4e-7f00-8b00-000000000002/bewerken', view: 'src/views/ProjectView.vue' },
  { name: 'project-new', path: '/projecten/nieuw', view: 'src/views/ProjectsView.vue' },
  { name: 'ideas', path: '/ideeen', view: 'src/views/IdeasView.vue' },
  { name: 'idea-edit', path: '/ideeen/0193a1c2-7d4e-7f00-8d00-000000000004', view: 'src/views/IdeasView.vue' },
  { name: 'idea-converted', path: '/ideeen/0193a1c2-7d4e-7f00-8d00-000000000002', view: 'src/views/IdeasView.vue' },
  { name: 'reports', path: '/taken', view: 'src/views/TasksView.vue' },
  { name: 'report', path: '/taken/0193a1c2-7d4e-7f00-8c00-000000000001', view: 'src/views/TasksView.vue' },
  { name: 'report-testing', path: '/taken/0193a1c2-7d4e-7f00-8c00-000000000003', view: 'src/views/TasksView.vue' },
  { name: 'report-approved-by-claude', path: '/taken/0193a1c2-7d4e-7f00-8c00-000000000004', view: 'src/views/TasksView.vue' },
  { name: 'report-new', path: '/taken/nieuw', view: 'src/views/TasksView.vue' },
  { name: 'project-report', path: '/projecten/0193a1c2-7d4e-7f00-8b00-000000000003/melding/0193a1c2-7d4e-7f00-8c00-000000000001', view: 'src/views/ProjectView.vue' },
  { name: 'project-report-board', path: '/projecten/0193a1c2-7d4e-7f00-8b00-000000000003', view: 'src/views/ProjectView.vue' },
  { name: 'search', path: '/zoeken?q=thuis', view: 'src/views/SearchView.vue' },
  { name: 'tags', path: '/instellingen/tags', view: 'src/views/TagsView.vue' },
  { name: 'tag-edit', path: '/instellingen/tags/0193a1c2-7d4e-7f00-8f00-000000000001', view: 'src/views/TagsView.vue' },
  { name: 'sources', path: '/bronnen', view: 'src/views/SourcesView.vue' },
  { name: 'sources-manage', path: '/instellingen/bronnen', view: 'src/views/SourcesView.vue' },
  { name: 'source-edit', path: '/instellingen/bronnen/0193a1c2-7d4e-7f00-8e00-000000000001', view: 'src/views/SourcesView.vue' },
  { name: 'source-new', path: '/instellingen/bronnen/nieuw', view: 'src/views/SourcesView.vue' },
  { name: 'source-collection', path: '/bronnen/0193a1c2-7d4e-7f00-8e00-000000000001/books', view: 'src/views/SourceCollectionView.vue' },
  { name: 'source-record', path: '/bronnen/0193a1c2-7d4e-7f00-8e00-000000000001/books/r/b1', view: 'src/views/SourceCollectionView.vue' },
  { name: 'source-record-readonly', path: '/bronnen/0193a1c2-7d4e-7f00-8e00-000000000001/authors/r/a1', view: 'src/views/SourceCollectionView.vue' },
  { name: 'koppelingen', path: '/instellingen/koppelingen', view: 'src/views/KoppelingenView.vue' },
  { name: 'koppeling-github', path: '/instellingen/koppelingen/github', view: 'src/views/KoppelingenView.vue' },
  { name: 'koppeling-home-assistant', path: '/instellingen/koppelingen/home-assistant', view: 'src/views/KoppelingenView.vue' },
  // The live house page (ADR 0077): own entry, shown inside Home Assistant.
  { name: 'house', path: '/huis/', view: 'src/huis/HouseView.vue' },
  { name: 'house-example', path: '/huis/voorbeeld', view: 'src/huis/HouseView.vue' },
  { name: 'house-login', path: '/huis/inloggen', view: 'src/views/LoginView.vue', visitor: 'guest' },
  { name: 'koppeling-bouwtokens', path: '/instellingen/koppelingen/bouwtokens', view: 'src/views/KoppelingenView.vue' },
  { name: 'mcp-clients', path: '/instellingen/ai-koppeling', view: 'src/views/McpClientsView.vue' },
  { name: 'login', path: '/inloggen', view: 'src/views/LoginView.vue', visitor: 'guest' },
  { name: 'security', path: '/instellingen/beveiliging', view: 'src/views/SecurityView.vue' },
  { name: 'security-setup', path: '/instellingen/beveiliging', view: 'src/views/SecurityView.vue', visitor: 'owner-without-2fa' },
  { name: 'connect', path: '/koppelen', view: 'src/views/ConnectView.vue' },
  { name: 'users', path: '/instellingen/gebruikers', view: 'src/views/UsersView.vue' },
  { name: 'user-new', path: '/instellingen/gebruikers/nieuw', view: 'src/views/UsersView.vue' },
  { name: 'user-edit', path: '/instellingen/gebruikers/0193a1c2-7d4e-7f00-8a00-000000000002', view: 'src/views/UsersView.vue' },
  { name: 'invitation', path: '/uitnodiging#email=lid%40example.com&token=e2e', view: 'src/views/InvitationView.vue', visitor: 'guest' },
]

/** Files outside `src/views/` that can change how every screen looks or is tested. */
const sharedPrefixes = ['.github/workflows/e2e.yml', 'src/', 'e2e/', 'public/', 'index.html', 'package.json', 'package-lock.json', 'vite.config.ts', 'playwright.config.ts', 'tsconfig', '.env']

/**
 * On a PR only the changed screens are checked (E2E_CHANGED_FILES, newline separated, paths
 * relative to `frontend/`). A change to shared code (components, styles, router, App.vue,
 * the test setup or dependencies) can affect every screen, so then all screens run.
 * Without the variable (nightly, master) all screens run; set but empty (a PR that does not
 * touch the frontend) runs none.
 */
export function selectScreens(changedFiles: string | undefined, all: Screen[] = screens): Screen[] {
  if (changedFiles === undefined) {
    return all
  }
  const files = changedFiles.split('\n').map((f) => f.trim()).filter((f) => f !== '')
  const screenViews = new Set(all.map((screen) => screen.view))
  const views = files.filter((f) => screenViews.has(f))
  // Anything else under src/views/ (a helper or sub-component next to a view) may affect any screen.
  const shared = files.filter((f) => !screenViews.has(f) && sharedPrefixes.some((p) => f.startsWith(p)))
  if (shared.length > 0) {
    return all
  }
  return all.filter((screen) => views.includes(screen.view))
}
