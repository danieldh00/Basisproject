import { createApiClient, type ApiClient } from '@/api/http'
import type { PwaPartName } from '@/api/pwa'

/**
 * API clients for the mobile app (ADR 0053). Same endpoints, same cookie session as the desktop app; the only
 * difference is the `X-Pwa-Part` header, which makes the server refuse the call when that part is off or not linked to
 * the user's role. One client per part, so a slow request from a screen you just left still names its own part.
 */
const clients = new Map<string, ApiClient>()

/** Off on the desktop: the part switches belong to the phone app, so they must not close a desktop screen. */
let namesPart = true

/** For the desktop app, which shows some screens of the phone app (Lijstjes, ADR 0075): calls no longer name a part. */
export function withoutPartHeader(): void {
  namesPart = false
}

/** Called for a session-level refusal (401, 2FA required); set once by the app. */
let onAuthFailure: Parameters<ApiClient['setAuthFailureHandler']>[0] = null

export function setAuthFailure(handler: Parameters<ApiClient['setAuthFailureHandler']>[0]): void {
  onAuthFailure = handler
  for (const client of clients.values()) client.setAuthFailureHandler(handler)
}

export function clientFor(part: PwaPartName | null): ApiClient {
  const key = part ?? ''
  let client = clients.get(key)
  if (client === undefined) {
    client = createApiClient({
      fetcher: (input, init) => {
        const headers = new Headers(init?.headers)
        if (part !== null && namesPart) headers.set('X-Pwa-Part', part)
        return fetch(input, { ...init, headers })
      },
    })
    client.setAuthFailureHandler(onAuthFailure)
    clients.set(key, client)
  }
  return client
}
