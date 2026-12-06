import { createRouter, createWebHistory } from 'vue-router'

import { api } from '@/api/http'
import { forgetUser, markTwoFactorMissing } from '@/session'

import HomeView from '../views/HomeView.vue'
import { authGuard, onAuthFailure } from './guard'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'home',
      component: HomeView,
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
