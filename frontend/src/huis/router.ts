import { createRouter, createWebHistory, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router'

import { reloadOnStaleBuild } from '@/router/staleBuild'
import { refreshSession, session } from '@/session'

import HouseView from './HouseView.vue'

/** Only the owner with confirmed 2FA gets the house; the server refuses everybody else anyway (ADR 0077). */
export async function houseGuard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  if (!session.loaded) {
    try {
      await refreshSession()
    } catch {
      return true // unreachable: the page itself reports it and keeps trying
    }
  }
  const user = session.user
  const target = user === null ? 'login' : user.role === 'owner' && user.two_factor_enabled ? 'house' : 'unavailable'
  // The example house shows no private data, but it is still behind the same sign-in.
  if (target === 'house' && to.name === 'example') return true
  return to.name === target ? true : { name: target, replace: true }
}

const router = createRouter({
  history: createWebHistory('/huis/'),
  routes: [
    { path: '/', name: 'house', component: HouseView },
    { path: '/voorbeeld', name: 'example', component: HouseView, props: { example: true } },
    // The same sign-in screen as the dashboard: one session, one set of rules.
    { path: '/inloggen', name: 'login', component: () => import('@/views/LoginView.vue') },
    { path: '/niet-beschikbaar', name: 'unavailable', component: () => import('./UnavailableView.vue') },
    { path: '/:rest(.*)*', redirect: { name: 'house' } },
  ],
})

router.beforeEach(houseGuard)
reloadOnStaleBuild(router)

export default router
