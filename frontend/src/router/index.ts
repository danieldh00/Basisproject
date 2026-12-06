import { createRouter, createWebHistory } from 'vue-router'

import { api, type AuthFailure } from '@/api/http'
import { forgetUser, markTwoFactorMissing, resyncSession } from '@/session'

import ProjectsView from '../views/ProjectsView.vue'
import { authGuard, onAuthFailure } from './guard'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      // Start screen "Vandaag" (P3): after signing in the owner lands here.
      path: '/',
      name: 'home',
      component: () => import('../views/HomeView.vue'),
    },
    {
      path: '/projecten',
      name: 'projects',
      component: ProjectsView,
      children: [
        {
          path: 'nieuw',
          name: 'project-new',
          component: () => import('../components/projects/ProjectPanel.vue'),
        },
        {
          path: ':id([0-9a-f-]{36})',
          name: 'project',
          component: () => import('../components/projects/ProjectPanel.vue'),
          props: true,
        },
      ],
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
      path: '/inloggen',
      name: 'login',
      component: () => import('../views/LoginView.vue'),
      meta: { public: true },
    },
    {
      path: '/beveiliging',
      name: 'security',
      component: () => import('../views/SecurityView.vue'),
    },
  ],
})

router.beforeEach(authGuard)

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

export default router
