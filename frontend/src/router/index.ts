import { createRouter, createWebHistory } from 'vue-router'

import { api } from '@/api/http'
import { forgetUser, markTwoFactorMissing } from '@/session'

import ProjectsView from '../views/ProjectsView.vue'
import { authGuard, onAuthFailure } from './guard'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      // The board is the home screen: after signing in the owner lands on their projects.
      path: '/',
      name: 'home',
      redirect: { name: 'projects' },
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
api.setAuthFailureHandler((reason) => {
  const target = onAuthFailure(reason, router.currentRoute.value, { forget: forgetUser, markTwoFactorMissing })
  if (target !== null) void router.replace(target)
})

export default router
