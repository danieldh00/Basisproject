import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the Microsoft 365 koppeling (ADR 0045): a shared mailbox the dashboard sends from and reads replies in.
 * The SPA never sees secrets: only the connection, what the setup is busy with and the code the owner types on the
 * Microsoft sign-in page. Connecting and removing need a recent password confirmation (HTTP 423 otherwise).
 */
const utcTimestamp = z.iso.datetime()

export const microsoftStatusSchema = z.object({
  connection: z
    .object({
      mailbox: z.string().max(254),
      stage: z.enum(['graph', 'mailbox', 'verified']),
      error: z.string().max(40).nullable(),
      error_detail: z.string().max(300).nullable(),
      secret_expires_at: utcTimestamp.nullable(),
      verified_at: utcTimestamp.nullable(),
      last_polled_at: utcTimestamp.nullable(),
      app_url: z.url(),
    })
    .nullable(),
  flow: z.object({
    step: z.enum(['graph_login', 'graph_busy', 'exchange_login', 'exchange_busy', 'verifying']).nullable(),
    user_code: z.string().max(40).nullable(),
    verification_uri: z.url().refine((url) => url.startsWith('https://'), 'Onverwacht adres voor Microsoft.').nullable(),
    expires_at: utcTimestamp.nullable(),
    error: z.string().max(40).nullable(),
    detail: z.string().max(300).nullable(),
  }),
  inbound: z.object({ accepted: z.number().int().min(0), ignored: z.number().int().min(0) }),
})
export type MicrosoftStatus = z.infer<typeof microsoftStatusSchema>

const oneStatus = z.object({ data: microsoftStatusSchema }).transform((answer) => answer.data)

/** Dutch texts for what went wrong during the setup or the check. */
const errorLabels: Record<string, string> = {
  unreachable: 'Microsoft was niet bereikbaar. Probeer het opnieuw.',
  login_failed: 'Inloggen bij Microsoft is mislukt.',
  login_declined: 'Het inloggen is geweigerd. Probeer het opnieuw.',
  login_expired: 'De code is verlopen. Begin opnieuw.',
  not_admin: 'Microsoft weigert dit. Log in met een Global admin-account.',
  name_taken: 'Er bestaat in Entra al een app "Dashboard mail" die niet door het dashboard is gemaakt. Hernoem of verwijder die en probeer opnieuw.',
  graph_failed: 'Microsoft gaf een fout bij het maken van de app.',
  exchange_denied: 'Exchange weigert dit. Log in met een Global admin of Exchange-beheerder.',
  exchange_failed: 'Exchange gaf een fout bij het maken van het postvak of de beperking.',
  verify_pending: 'Het gedeelde postvak is nog niet bereikbaar voor de app. Exchange kan er een half uur over doen. Controleer later opnieuw.',
  scope_too_wide: 'De app kan ook andere postvakken lezen. Daarom is de koppeling niet geactiveerd. Controleer de rechten van de app in Exchange.',
  unexpected: 'Er ging iets mis op de server. Probeer het opnieuw.',
}

export function microsoftErrorLabel(code: string | null): string | null {
  if (code === null) return null
  return errorLabels[code] ?? `Fout bij Microsoft (${code}).`
}

const base = '/api/microsoft'

export function fetchMicrosoft(client: ApiClient = api): Promise<MicrosoftStatus> {
  return client.request(base, { schema: oneStatus })
}

/** Starts the setup: the server asks Microsoft for a code the owner types on the Microsoft sign-in page. */
export function connectMicrosoft(mailbox: string, client: ApiClient = api): Promise<MicrosoftStatus> {
  return client.request(`${base}/connect`, { method: 'POST', body: { mailbox }, schema: oneStatus })
}

/** Runs the mailbox step again (a second sign-in, as Exchange admin). */
export function retryMicrosoftMailbox(client: ApiClient = api): Promise<MicrosoftStatus> {
  return client.request(`${base}/mailbox`, { method: 'POST', schema: oneStatus })
}

/** Checks again that the app reaches its mailbox and no other. */
export function verifyMicrosoft(client: ApiClient = api): Promise<MicrosoftStatus> {
  return client.request(`${base}/verify`, { method: 'POST', schema: oneStatus })
}

export function disconnectMicrosoft(client: ApiClient = api): Promise<MicrosoftStatus> {
  return client.request(base, { method: 'DELETE', schema: oneStatus })
}
