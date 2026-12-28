import type { RouteLocationNormalizedLoaded, RouteLocationNormalized, RouteLocationRaw } from 'vue-router'

import type { AuthFailure } from '@/api/http'

import { refreshSession, session } from '@/session'

/** Approving an MCP connection for their own account (ADR 0028): every role may. */
const CONNECT_ROUTES: ReadonlySet<string> = new Set(['connect', 'connect-start'])

/** Pages a member may open (ADR 0026); the backend refuses everything else for them anyway. */
const MEMBER_ROUTES: ReadonlySet<string> = new Set(['projects', 'project', 'project-edit', 'project-report', 'reports', 'report', 'report-new', 'monitors', 'security', ...CONNECT_ROUTES])

/**
 * Navigation guard (ADR 0011):
 * - routes are private unless `meta.public`; guests go to the sign-in page with a return path;
 * - a signed-in user without confirmed 2FA can only reach the security page (2FA is mandatory);
 * - a signed-in user who opens the sign-in page goes home;
 * - a member only reaches the project pages, the meldingen (ADR 0029) and their own security page (ADR 0026).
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
  // An invitation link also works while someone is signed in (a member with a new link, the owner testing it);
  // accepting it signs every session out (ADR 0026).
  if (to.name === 'invitation') {
    return true
  }
  if (to.meta.public === true) {
    return { name: 'home' }
  }
  if (!user.two_factor_enabled && to.name !== 'security') {
    return { name: 'security' }
  }
  if (user.role === 'member' && !MEMBER_ROUTES.has(String(to.name))) {
    return { name: 'projects' }
  }
  // A builder works through MCP only; in the SPA it just manages its own account (ADR 0026).
  if (user.role === 'builder' && to.name !== 'security' && !CONNECT_ROUTES.has(String(to.name))) {
    return { name: 'security' }
  }
  // A recipes account uses the mobile app; on the desktop it just manages its own account and connects its own Claude (ADR 0062, 0069).
  if (user.role === 'recipes' && to.name !== 'security' && !CONNECT_ROUTES.has(String(to.name))) {
    return { name: 'security' }
  }
  return true
}

/**
 * Where to go when the API refuses a request mid-session (expired session, 2FA required).
 * Keeps the UI consistent with the server. Returns null when the current page is already right.
 */
export function onAuthFailure(
  reason: AuthFailure,
  current: RouteLocationNormalizedLoaded,
  session: { forget: () => void; markTwoFactorMissing: () => void; resync: () => void },
): RouteLocationRaw | null {
  if (reason === 'two-factor-required') {
    // Align the local state at once (so /instellingen/beveiliging offers the setup), then reload the user from the server.
    session.markTwoFactorMissing()
    session.resync()
    return current.name === 'security' ? null : { name: 'security' }
  }
  session.forget()
  // Several parallel requests can fail; once on the login page, keep the first return path.
  return current.name === 'login' ? null : { name: 'login', query: { terug: current.fullPath } }
}

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
  }
}
