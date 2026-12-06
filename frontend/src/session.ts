import { readonly, ref } from 'vue'

import { fetchMe, logout as apiLogout, type Me } from './api/auth'
import { ApiError } from './api/errors'
import type { ApiClient } from './api/http'

/**
 * The signed-in user, shared app-wide. `loaded` turns true once /api/me gave an answer (the user or
 * a 401), so the router guard fetches it once; after a failure (5xx, network) it retries next time.
 */
const user = ref<Me | null>(null)
const loaded = ref(false)

export const session = readonly({ user, loaded })

/** Reloads the user from the API. A 401 means "not signed in"; other errors propagate. */
export async function refreshSession(client?: ApiClient): Promise<Me | null> {
  try {
    user.value = await fetchMe(client)
  } catch (error) {
    if (!isUnauthenticated(error)) {
      throw error
    }
    user.value = null
  }
  loaded.value = true
  return user.value
}

/**
 * Ends the session on the server. The user is only cleared locally once the server confirmed it
 * (or answers 401: already signed out); otherwise the error propagates and the session stays, so
 * the UI never claims a sign-out that did not happen.
 */
export async function signOut(client?: ApiClient): Promise<void> {
  try {
    await apiLogout(client)
  } catch (error) {
    if (!isUnauthenticated(error)) {
      throw error
    }
  }
  user.value = null
}

/** The API reported the session as gone (expired elsewhere): forget the user without a request. */
export function forgetUser(): void {
  user.value = null
}

/** The API says 2FA is missing although the local session thinks otherwise: align it, so /beveiliging offers the setup. */
export function markTwoFactorMissing(): void {
  if (user.value !== null) {
    user.value = { ...user.value, two_factor_enabled: false }
  }
}

let pendingResync: Promise<unknown> | null = null

/**
 * Reloads the user in the background after the API contradicted the local session (403
 * `two_factor_required`). Parallel failures share one request; errors are swallowed, because the
 * request that failed already reports its own error.
 */
export function resyncSession(client?: ApiClient): Promise<unknown> {
  pendingResync ??= refreshSession(client)
    .catch(() => undefined)
    .finally(() => {
      pendingResync = null
    })
  return pendingResync
}

function isUnauthenticated(error: unknown): boolean {
  return error instanceof ApiError && error.status === 401
}

/** Only same-origin app paths are accepted as a post-login destination (no open redirect). */
export function safeRedirect(target: unknown): string {
  if (typeof target !== 'string' || !target.startsWith('/') || target.startsWith('//') || target.includes('\\')) {
    return '/'
  }
  return target
}

/** Test helper: reset the module state between tests. */
export function resetSessionForTests(): void {
  pendingResync = null
  user.value = null
  loaded.value = false
}
