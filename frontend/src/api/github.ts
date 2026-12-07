import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the GitHub koppeling as a GitHub App (ADR 0021). The SPA never sees secrets: only the app, the
 * installation and what the queue is busy with. Creating and removing the app need a recent password confirmation
 * (HTTP 423 otherwise).
 */
const utcTimestamp = z.iso.datetime()

export const githubAppSchema = z.object({
  app: z
    .object({
      name: z.string().max(200),
      slug: z.string().max(200),
      owner: z.string().max(200).nullable(),
      html_url: z.url(),
      settings_url: z.url(),
      created_at: utcTimestamp,
    })
    .nullable(),
  installation: z
    .object({
      account: z.string().max(200).nullable(),
      url: z.url().nullable(),
      installed_at: utcTimestamp.nullable(),
      /** Null until the first installation token said which permissions the installation has (ADR 0022). */
      permissions_checked_at: utcTimestamp.nullable(),
      missing_permissions: z.array(z.object({ name: z.string().max(50), purpose: z.string().max(100) })).max(20),
      permissions_url: z.url(),
    })
    .nullable(),
  pending: z.enum(['creating', 'installing']).nullable(),
  error: z.string().max(32).nullable(),
})
export type GithubAppStatus = z.infer<typeof githubAppSchema>

const manifestSchema = z.object({
  action: z.url().refine((url) => url.startsWith('https://github.com/'), 'Onverwacht adres voor GitHub.'),
  manifest: z.string().min(2).max(10_000),
})
export type GithubManifestForm = z.infer<typeof manifestSchema>

const installSchema = z.object({
  url: z.url().refine((url) => url.startsWith('https://github.com/'), 'Onverwacht adres voor GitHub.'),
})

const oneStatus = z.object({ data: githubAppSchema }).transform((answer) => answer.data)
const oneManifest = z.object({ data: manifestSchema }).transform((answer) => answer.data)
const oneInstall = z.object({ data: installSchema }).transform((answer) => answer.data.url)

/** Dutch texts for what went wrong while creating or installing the app. */
const flowErrorLabels: Record<string, string> = {
  unauthorized: 'GitHub weigert de app. Maak de koppeling opnieuw aan.',
  not_found: 'GitHub kent deze app of installatie niet (meer). Probeer het opnieuw.',
  rate_limited: 'GitHub vraagt om even te wachten. Probeer het over een paar minuten opnieuw.',
  unreachable: 'GitHub was niet bereikbaar. Probeer het opnieuw.',
  invalid_response: 'GitHub gaf een onverwacht antwoord. Probeer het opnieuw.',
}

export function githubFlowErrorLabel(code: string | null): string | null {
  if (code === null) return null
  return flowErrorLabels[code] ?? `Fout bij GitHub (${code}).`
}

const base = '/api/github/app'

export function fetchGithubApp(client: ApiClient = api): Promise<GithubAppStatus> {
  return client.request(base, { schema: oneStatus })
}

/** The form to post to GitHub; GitHub shows the app with its permissions and creates it on one click. */
export function startGithubApp(client: ApiClient = api): Promise<GithubManifestForm> {
  return client.request(`${base}/manifest`, { method: 'POST', schema: oneManifest })
}

/** GitHub sent the owner back with a one-time code; the queue converts it into the app. */
export function completeGithubApp(code: string, state: string, client: ApiClient = api): Promise<GithubAppStatus> {
  return client.request(`${base}/created`, { method: 'POST', body: { code, state }, schema: oneStatus })
}

/** Where to pick repositories on GitHub. */
export function startGithubInstall(client: ApiClient = api): Promise<string> {
  return client.request(`${base}/install`, { method: 'POST', schema: oneInstall })
}

export function completeGithubInstall(installationId: number, state: string, client: ApiClient = api): Promise<GithubAppStatus> {
  return client.request(`${base}/installed`, {
    method: 'POST',
    body: { installation_id: installationId, state },
    schema: oneStatus,
  })
}

export function deleteGithubApp(client: ApiClient = api): Promise<GithubAppStatus> {
  return client.request(base, { method: 'DELETE', schema: oneStatus })
}

/** After accepting new permissions on GitHub: the queue fetches a fresh token, which records what is granted now. */
export function refreshGithubPermissions(client: ApiClient = api): Promise<GithubAppStatus> {
  return client.request(`${base}/permissions`, { method: 'POST', schema: oneStatus })
}
