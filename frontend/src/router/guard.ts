import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router'

import { refreshSession, session } from '@/session'

/**
 * Navigation guard (ADR 0011):
 * - routes are private unless `meta.public`; guests go to the sign-in page with a return path;
 * - a signed-in user without confirmed 2FA can only reach the security page (2FA is mandatory);
 * - a signed-in user who opens the sign-in page goes home.
 * The backend enforces the same rules; this guard only keeps the UI consistent.
 */
export async function authGuard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  if (!session.loaded) {
    try {
      await refreshSession()
    } catch {
      // API unreachable: show the requested page; its own API calls will report the error.
      return true
    }
  }
  const user = session.user
  if (user === null) {
    return to.meta.public === true ? true : { name: 'login', query: { terug: to.fullPath } }
  }
  if (to.meta.public === true) {
    return { name: 'home' }
  }
  if (!user.two_factor_enabled && to.name !== 'security') {
    return { name: 'security' }
  }
  return true
}

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
  }
}
