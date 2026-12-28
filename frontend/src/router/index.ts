import { nextTick } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'

import { api, type AuthFailure } from '@/api/http'
import { authorizeTarget } from '@/api/oauth'
import { setAuthFailure, withoutPartHeader } from '@/pwa/client'
import { forgetUser, markTwoFactorMissing, resyncSession } from '@/session'

import ProjectsView from '../views/ProjectsView.vue'
import { authGuard, onAuthFailure } from './guard'
import { panelScroll } from './scroll'
import { reloadOnStaleBuild } from './staleBuild'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      // Start screen: a button per part of the dashboard; after signing in the owner lands here.
      path: '/',
      name: 'home',
      component: () => import('../views/HomeView.vue'),
    },
    {
      // Projects overview (ADR 0036): one row per project with its task figures; a new project opens beside it.
      path: '/projecten',
      name: 'projects',
      component: ProjectsView,
      children: [
        {
          path: 'nieuw',
          name: 'project-new',
          component: () => import('../components/projects/ProjectPanel.vue'),
        },
      ],
    },
    {
      // Project page (ADR 0036): the task board on the full width; editing and an opened report card open beside it.
      path: '/projecten/:id([0-9a-f-]{36})',
      name: 'project',
      component: () => import('../views/ProjectView.vue'),
      props: true,
      children: [
        {
          path: 'bewerken',
          name: 'project-edit',
          component: () => import('../components/projects/ProjectPanel.vue'),
          props: true,
        },
        {
          // An opened report card on the board (ADR 0033): the board stays, the report with its conversation beside it.
          path: 'melding/:reportId([0-9a-f-]{36})',
          name: 'project-report',
          component: () => import('../components/reports/ReportConversation.vue'),
          props: (route) => ({
            id: String(route.params.reportId),
            closeTo: { name: 'project', params: { id: String(route.params.id) } },
          }),
        },
      ],
    },
    // The task board used to live under /taken (ADR 0031, 0033); links in mails and bookmarks keep working.
    { path: '/projecten/:id([0-9a-f-]{36})/taken', redirect: (to) => ({ name: 'project', params: { id: to.params.id }, query: to.query, hash: to.hash }) },
    {
      path: '/projecten/:id([0-9a-f-]{36})/taken/melding/:reportId([0-9a-f-]{36})',
      redirect: (to) => ({ name: 'project-report', params: { id: to.params.id, reportId: to.params.reportId }, query: to.query, hash: to.hash }),
    },
    {
      path: '/ideeen',
      name: 'ideas',
      component: () => import('../views/IdeasView.vue'),
      children: [
        {
          path: ':id([0-9a-f-]{36})',
          name: 'idea',
          component: () => import('../components/ideas/IdeaPanel.vue'),
          props: true,
        },
      ],
    },
    {
      // Lijstjes (ADR 0075): all lists with the opened one beside them. The panel shows the screens of the phone app, so
      // the route names are the same as in `src/pwa/router.ts`.
      path: '/lijstjes',
      name: 'lists',
      component: () => import('../views/ListsView.vue'),
      children: [
        { path: ':id([0-9a-f-]{36})', name: 'list', component: () => import('../pwa/views/ListView.vue'), props: true },
        { path: ':id([0-9a-f-]{36})/item/:item([0-9a-f-]{36})', name: 'list-item', component: () => import('../pwa/views/ListItemView.vue'), props: true },
        { path: ':id([0-9a-f-]{36})/instellingen', name: 'list-settings', component: () => import('../pwa/views/ListSettingsView.vue'), props: true },
        { path: ':id([0-9a-f-]{36})/sjabloon', name: 'list-template-new', component: () => import('../pwa/views/ListTemplateNewView.vue'), props: true },
      ],
    },
    {
      // Taken (ADR 0029, 0057): every task of every project with filter chips and the conversation beside it; owner and
      // members. Meldingen and tasks are one thing; the route names keep their old words.
      path: '/taken',
      name: 'reports',
      component: () => import('../views/TasksView.vue'),
      children: [
        {
          path: 'nieuw',
          name: 'report-new',
          component: () => import('../components/reports/ReportForm.vue'),
        },
        {
          path: ':id([0-9a-f-]{36})',
          name: 'report',
          component: () => import('../components/reports/ReportConversation.vue'),
          props: true,
        },
      ],
    },
    // The screen used to be called Meldingen (links in mails, push messages and bookmarks keep working).
    { path: '/meldingen', redirect: (to) => ({ name: 'reports', query: to.query, hash: to.hash }) },
    { path: '/meldingen/nieuw', redirect: (to) => ({ name: 'report-new', query: to.query, hash: to.hash }) },
    { path: '/meldingen/:id([0-9a-f-]{36})', redirect: (to) => ({ name: 'report', params: { id: to.params.id }, query: to.query, hash: to.hash }) },
    {
      // Full results of the header search (ADR 0024).
      path: '/zoeken',
      name: 'search',
      component: () => import('../views/SearchView.vue'),
    },
    {
      // Status monitor (ADR 0071): applications checked every 15 minutes. The owner edits in the side panel; a member
      // only sees the list of their own projects.
      path: '/status',
      name: 'monitors',
      component: () => import('../views/MonitorsView.vue'),
      children: [
        {
          path: 'nieuw',
          name: 'monitor-new',
          component: () => import('../components/monitors/MonitorPanel.vue'),
        },
        {
          path: ':monitorId([0-9a-f-]{36})',
          name: 'monitor',
          component: () => import('../components/monitors/MonitorPanel.vue'),
          props: true,
        },
      ],
    },
    {
      // External sources (ADR 0018), daily use: the data per source; setting them up lives under Instellingen.
      path: '/bronnen',
      name: 'external-sources',
      component: () => import('../views/SourcesView.vue'),
    },
    {
      path: '/bronnen/:sourceId([0-9a-f-]{36})/:collection([A-Za-z][A-Za-z0-9_-]{0,63})',
      name: 'external-collection',
      component: () => import('../views/SourceCollectionView.vue'),
      props: true,
      children: [
        {
          path: 'nieuw',
          name: 'external-record-new',
          component: () => import('../components/external/RecordPanel.vue'),
          props: true,
        },
        {
          path: 'r/:recordId',
          name: 'external-record',
          component: () => import('../components/external/RecordPanel.vue'),
          props: true,
        },
      ],
    },
    {
      // An invited member chooses a password (ADR 0026); the link holds a one-time token.
      path: '/uitnodiging',
      name: 'invitation',
      component: () => import('../views/InvitationView.vue'),
      meta: { public: true },
    },
    {
      path: '/inloggen',
      name: 'login',
      component: () => import('../views/LoginView.vue'),
      meta: { public: true },
    },
    {
      // Instellingen (ADR 0025): everything that is set up once, apart from the daily screens, with its own side menu.
      path: '/instellingen',
      component: () => import('../views/SettingsView.vue'),
      children: [
        { path: '', name: 'settings', redirect: { name: 'koppelingen' } },
        {
          // Koppelingen (ADR 0021). GitHub sends the owner back to the two callback paths (set in the app manifest).
          path: 'koppelingen',
          name: 'koppelingen',
          component: () => import('../views/KoppelingenView.vue'),
          children: [
            {
              path: 'github',
              name: 'github-koppeling',
              component: () => import('../components/koppelingen/GithubPanel.vue'),
            },
            {
              path: 'github/aangemaakt',
              name: 'github-koppeling-aangemaakt',
              component: () => import('../components/koppelingen/GithubPanel.vue'),
              props: { callback: 'created' },
            },
            {
              path: 'github/geinstalleerd',
              name: 'github-koppeling-geinstalleerd',
              component: () => import('../components/koppelingen/GithubPanel.vue'),
              props: { callback: 'installed' },
            },
            {
              // Microsoft 365 (ADR 0045): shared mailbox for outgoing mail and replies by mail.
              path: 'microsoft',
              name: 'microsoft-koppeling',
              component: () => import('../components/koppelingen/MicrosoftPanel.vue'),
            },
            {
              // Home Assistant (ADR 0077): address, token and sensor of the live house page under /huis.
              path: 'home-assistant',
              name: 'home-assistant-koppeling',
              component: () => import('../components/koppelingen/HomeAssistantPanel.vue'),
            },
            {
              // Bouwtokens (ADR 0034): long-lived AI-koppeling tokens for builder accounts.
              path: 'bouwtokens',
              name: 'bouwtokens',
              component: () => import('../components/koppelingen/BuilderTokensPanel.vue'),
            },
          ],
        },
        {
          path: 'bronnen',
          name: 'external-sources-manage',
          component: () => import('../views/SourcesView.vue'),
          props: { manage: true },
          children: [
            {
              path: 'nieuw',
              name: 'external-source-new',
              component: () => import('../components/external/SourcePanel.vue'),
            },
            {
              path: ':sourceId([0-9a-f-]{36})',
              name: 'external-source',
              component: () => import('../components/external/SourcePanel.vue'),
              props: true,
            },
          ],
        },
        {
          // Tag management (ADR 0024), part of Instellingen since ADR 0025.
          path: 'tags',
          name: 'tags',
          component: () => import('../views/TagsView.vue'),
          children: [
            {
              path: ':id([0-9a-f-]{36})',
              name: 'tag',
              component: () => import('../components/tags/TagPanel.vue'),
              props: true,
            },
          ],
        },
        {
          path: 'ai-koppeling',
          name: 'mcp-clients',
          component: () => import('../views/McpClientsView.vue'),
        },
        {
          // The mobile app under /pwa: module switch, parts and roles (ADR 0053).
          path: 'app',
          name: 'pwa-settings',
          component: () => import('../views/PwaSettingsView.vue'),
        },
        {
          // Installed and latest version of the app (ADR 0044).
          path: 'versie',
          name: 'app-version',
          component: () => import('../views/VersionView.vue'),
        },
        {
          // Outgoing mail and whether it went out (ADR 0049).
          path: 'maillog',
          name: 'mail-log',
          component: () => import('../views/MailLogView.vue'),
        },
        {
          // Accounts and their projects (ADR 0026), owner only.
          path: 'gebruikers',
          name: 'users',
          component: () => import('../views/UsersView.vue'),
          children: [
            {
              path: 'nieuw',
              name: 'user-new',
              component: () => import('../components/users/UserPanel.vue'),
            },
            {
              path: ':userId([0-9a-f-]{36})',
              name: 'user',
              component: () => import('../components/users/UserPanel.vue'),
              props: true,
            },
          ],
        },
        {
          path: 'beveiliging',
          name: 'security',
          component: () => import('../views/SecurityView.vue'),
        },
      ],
    },
    // Old addresses (bookmarks, the callback URLs of an existing GitHub App) keep working.
    {
      path: '/koppelingen/:rest(.*)*',
      redirect: (to) => ({ path: `/instellingen${to.path}`, query: to.query, hash: to.hash }),
    },
    { path: '/bronnen/nieuw', redirect: { name: 'external-source-new' } },
    { path: '/bronnen/:sourceId([0-9a-f-]{36})', redirect: (to) => ({ name: 'external-source', params: to.params, query: to.query, hash: to.hash }) },
    { path: '/tags/:rest(.*)*', redirect: (to) => ({ path: `/instellingen${to.path}`, query: to.query, hash: to.hash }) },
    { path: '/beveiliging', redirect: (to) => ({ path: '/instellingen/beveiliging', query: to.query, hash: to.hash }) },
    {
      // MCP connector (ADR 0019): /oauth/authorize sends a visitor without a session here. The global guard has
      // already signed the owner in (with 2FA); now reopen the authorize URL as a real page load, so the session
      // cookie (SameSite=Strict) goes along. Anything but that one path goes home.
      path: '/koppelen/start',
      name: 'connect-start',
      component: { render: () => null },
      beforeEnter: (to) => {
        const target = authorizeTarget(to.query.terug)
        if (target === null) return { name: 'home' }
        window.location.assign(target)
        return false
      },
    },
    {
      // Consent screen; Passport redirects here once the request is valid and the owner is signed in.
      path: '/koppelen',
      name: 'connect',
      component: () => import('../views/ConnectView.vue'),
    },
  ],
})

router.beforeEach(authGuard)
reloadOnStaleBuild(router)

// List + panel on a narrow screen (ADR 0032): open a panel at the top, close it back at the same spot in the list.
// A hook instead of `scrollBehavior` (deprecated in this router version); it runs after the new screen rendered.
router.afterEach((to, from, failure) => {
  // An aborted or cancelled navigation (e.g. the unsaved-changes question) leaves the screen as it was.
  if (failure) return
  const top = panelScroll(to.path, from.path)
  if (top !== false) void nextTick(() => { window.scrollTo({ top }); })
})

function handleAuthFailure(reason: AuthFailure): void {
  const target = onAuthFailure(reason, router.currentRoute.value, {
    forget: forgetUser,
    markTwoFactorMissing,
    // A session that expired between the 403 and the reload is handled like any expired session.
    resync: () => void resyncSession(undefined, () => {
      handleAuthFailure('unauthenticated')
    }),
  })
  if (target !== null) void router.replace(target)
}
api.setAuthFailureHandler(handleAuthFailure)
// The Lijstjes screens call the API through the phone app's client.
setAuthFailure(handleAuthFailure)
withoutPartHeader()

export default router
