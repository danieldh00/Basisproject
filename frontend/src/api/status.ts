/**
 * Client for the backend's status endpoint (GET /api/status).
 * Used as a smoke test that the SPA can reach the API through the shared origin.
 */
export interface ApiStatus {
  status: 'ok'
  version: string
}

function isApiStatus(value: unknown): value is ApiStatus {
  if (typeof value !== 'object' || value === null) {
    return false
  }
  const candidate = value as Record<string, unknown>
  return candidate.status === 'ok' && typeof candidate.version === 'string'
}

export async function fetchStatus(fetcher: typeof fetch = fetch): Promise<ApiStatus> {
  const response = await fetcher('/api/status', { headers: { Accept: 'application/json' } })
  if (!response.ok) {
    throw new Error(`Status request failed with HTTP ${String(response.status)}`)
  }
  const body: unknown = await response.json()
  if (!isApiStatus(body)) {
    throw new Error('Status response has an unexpected shape')
  }
  return body
}
