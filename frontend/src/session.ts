import { readonly, ref } from 'vue'

import { fetchMe, logout as apiLogout, type Me } from './api/auth'
import { ApiError } from './api/errors'
import type { ApiClient } from './api/http'

/**
 * The signed-in user, shared app-wide. `loaded` is false until the first /api/me call settled,
 * so the router guard can wait for it once instead of on every navigation.
 */
const user = ref<Me | null>(null)
const loaded = ref(false)

export const session = readonly({ user, loaded })

/** Reloads the user from the API. A 401 means "not signed in"; other errors propagate. */
export async function refreshSession(client?: ApiClient): Promise<Me | null> {
  try {
    user.value = await fetchMe(client)
  } catch (error) {
    if (!(error instanceof ApiError && error.status === 401)) {
      throw error
    }
    user.value = null
  } finally {
    loaded.value = true
  }
  return user.value
}

export async function signOut(client?: ApiClient): Promise<void> {
  try {
    await apiLogout(client)
  } finally {
    user.value = null
  }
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
  user.value = null
  loaded.value = false
}
