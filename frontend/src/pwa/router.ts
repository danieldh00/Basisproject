import { createRouter, createWebHistory, type RouteLocationRaw } from 'vue-router'

import type { PwaPartName } from '@/api/pwa'
import { reloadOnStaleBuild } from '@/router/staleBuild'
import { refreshSession, session } from '@/session'

import { clientFor } from './client'
import { mayBeginCook } from './recipes/cookSession'
import { scrollToTop } from './scroll'
import { firstPart, hasPart, loadConfig, pwaConfig } from './state'

/** Where each part starts; the tab bar and the redirects use the same list. */
export const partRoutes: Record<Exclude<PwaPartName, 'push'>, string> = {
  start: 'start',
  projects: 'projects',
  reports: 'reports',
  capture: 'capture',
  recipes: 'recipes',
  lists: 'lists',
}

declare module 'vue-router' {
  interface RouteMeta {
    public?: boolean
    /** The part this screen belongs to; the server refuses the calls when it is off. */
    part?: PwaPartName
    /** Detail screen: shows the back arrow. */
    detail?: boolean
    title?: string
  }
}

const router = createRouter({
  history: createWebHistory('/pwa/'),
  routes: [
    { path: '/inloggen', name: 'login', component: () => import('./views/LoginView.vue'), meta: { public: true } },
    { path: '/', name: 'start', component: () => import('./views/StartView.vue'), meta: { part: 'start', title: 'Start' } },
    { path: '/projecten', name: 'projects', component: () => import('./views/ProjectsView.vue'), meta: { part: 'projects', title: 'Projecten' } },
    {
      path: '/projecten/:id([0-9a-f-]{36})',
      name: 'project',
      component: () => import('./views/ProjectView.vue'),
      props: true,
      meta: { part: 'projects', detail: true, title: 'Project' },
    },
    { path: '/status', name: 'status', component: () => import('./views/StatusView.vue'), meta: { part: 'projects', detail: true, title: 'Status' } },
    { path: '/meldingen', name: 'reports', component: () => import('./views/ReportsView.vue'), meta: { part: 'reports', title: 'Taken' } },
    {
      path: '/meldingen/:id([0-9a-f-]{36})',
      name: 'report',
      component: () => import('./views/ReportView.vue'),
      props: true,
      meta: { part: 'reports', detail: true, title: 'Taak' },
    },
    { path: '/vastleggen', name: 'capture', component: () => import('./views/CaptureView.vue'), meta: { part: 'capture', title: 'Vastleggen' } },
    { path: '/recepten', name: 'recipes', component: () => import('./views/RecipesView.vue'), meta: { part: 'recipes', title: 'Keuken' } },
    {
      path: '/recepten/nieuw',
      name: 'recipe-new',
      component: () => import('./views/NewRecipeView.vue'),
      meta: { part: 'recipes', detail: true, title: 'Nieuw recept' },
    },
    {
      path: '/recepten/:appliance(kamado|instant_pot_pro|le_creuset|stainless_pan|sauce)',
      name: 'recipe-list',
      component: () => import('./views/RecipeListView.vue'),
      props: true,
      meta: { part: 'recipes', detail: true, title: 'Recepten' },
    },
    {
      path: '/recepten/:id([0-9a-f-]{36})',
      name: 'recipe',
      component: () => import('./views/RecipeView.vue'),
      props: true,
      meta: { part: 'recipes', detail: true, title: 'Recept' },
    },
    {
      path: '/recepten/:id([0-9a-f-]{36})/koken',
      name: 'cook',
      component: () => import('./views/CookView.vue'),
      props: true,
      beforeEnter: (to) => mayBeginCook(String(to.params.id)) || { name: 'recipe', params: { id: to.params.id }, query: { n: to.query.n } },
      meta: { part: 'recipes', detail: true, title: 'Koken' },
    },
    // Wijnkelder (ADR 0066) lives under the recipes part: same rights, owner only.
    { path: '/wijn', name: 'wines', component: () => import('./views/WinesView.vue'), meta: { part: 'recipes', detail: true, title: 'Wijnkelder' } },
    { path: '/wijn/nieuw', name: 'wine-new', component: () => import('./views/NewWineView.vue'), meta: { part: 'recipes', detail: true, title: 'Wijn toevoegen' } },
    { path: '/wijn/quiz', name: 'quiz', component: () => import('./views/QuizView.vue'), meta: { part: 'recipes', detail: true, title: 'Smaakquiz' } },
    { path: '/wijn/smaak', name: 'taste', component: () => import('./views/TasteView.vue'), meta: { part: 'recipes', detail: true, title: 'Mijn smaak' } },
    {
      path: '/wijn/:id([0-9a-f-]{36})',
      name: 'wine',
      component: () => import('./views/WineView.vue'),
      props: true,
      meta: { part: 'recipes', detail: true, title: 'Wijn' },
    },
    { path: '/lijstjes', name: 'lists', component: () => import('./views/ListsView.vue'), meta: { part: 'lists', title: 'Lijstjes' } },
    { path: '/lijstjes/:id([0-9a-f-]{36})', name: 'list', component: () => import('./views/ListView.vue'), props: true, meta: { part: 'lists', detail: true, title: 'Lijstje' } },
    {
      path: '/lijstjes/:id([0-9a-f-]{36})/item/:item([0-9a-f-]{36})',
      name: 'list-item',
      component: () => import('./views/ListItemView.vue'),
      props: true,
      meta: { part: 'lists', detail: true, title: 'Item' },
    },
    {
      path: '/lijstjes/:id([0-9a-f-]{36})/instellingen',
      name: 'list-settings',
      component: () => import('./views/ListSettingsView.vue'),
      props: true,
      meta: { part: 'lists', detail: true, title: 'Instellingen' },
    },
    {
      path: '/lijstjes/:id([0-9a-f-]{36})/sjabloon',
      name: 'list-template-new',
      component: () => import('./views/ListTemplateNewView.vue'),
      props: true,
      meta: { part: 'lists', detail: true, title: 'Nieuw sjabloon' },
    },
    { path: '/meer', name: 'more', component: () => import('./views/MoreView.vue'), meta: { title: 'Meer' } },
    { path: '/niet-beschikbaar', name: 'unavailable', component: () => import('./views/UnavailableView.vue'), meta: { title: 'Niet beschikbaar' } },
    { path: '/:rest(.*)*', redirect: { name: 'start' } },
  ],
})

/** Where a user goes whose part is off: the first part they have, else More. */
function fallback(): RouteLocationRaw {
  const part = firstPart.value
  return part === null ? { name: 'more' } : { name: partRoutes[part] }
}

router.beforeEach(async (to) => {
  if (!session.loaded) {
    try {
      await refreshSession(clientFor(null))
    } catch {
      return true // unreachable: the screen reports its own error, and offline answers come from the cache
    }
  }
  const user = session.user
  if (user === null) return to.meta.public === true ? true : { name: 'login', query: { terug: to.fullPath } }
  if (to.meta.public === true) return { name: 'start' }

  // Builders work over MCP only; without 2FA the server refuses everything.
  if (user.role === 'builder' || !user.two_factor_enabled) return to.name === 'unavailable' ? true : { name: 'unavailable' }

  if (!pwaConfig.loaded) {
    try {
      await loadConfig()
    } catch {
      return true
    }
  }
  if (!pwaConfig.enabled) return to.name === 'unavailable' ? true : { name: 'unavailable' }
  if (to.name === 'unavailable') return fallback()
  const part = to.meta.part
  // Recipes and the wine cellar are private per account (ADR 0069): the owner and a recipes account have them, nobody else.
  if ((to.name === 'recipe-new' || to.name === 'wines' || to.name === 'taste' || to.name === 'quiz' || to.name === 'wine-new' || to.name === 'wine') && user.role !== 'owner' && user.role !== 'recipes') return { name: 'recipes' }
  if (part !== undefined && !hasPart(part)) return to.name === 'more' ? true : fallback()
  return true
})

reloadOnStaleBuild(router)
router.afterEach(() => {
  scrollToTop()
})

export default router
