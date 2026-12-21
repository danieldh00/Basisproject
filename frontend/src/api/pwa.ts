import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * The mobile app under /pwa (ADR 0053). `config` says what the signed-in user may open; `settings` is the owner's
 * switchboard: the module as a whole and, per part, on/off and the roles that may use it. A change needs a recent
 * password confirmation (HTTP 423 otherwise).
 */
export const pwaPartNames = ['start', 'projects', 'reports', 'capture', 'recipes', 'lists', 'push'] as const
export type PwaPartName = (typeof pwaPartNames)[number]

export const pwaPartLabels: Record<PwaPartName, { label: string; hint: string }> = {
  start: { label: 'Start', hint: 'Vandaag: actieve projecten en open vragen' },
  projects: { label: 'Projecten', hint: 'Projecten en takenbord' },
  reports: { label: 'Meldingen', hint: 'Inbox en gesprek, antwoorden' },
  capture: { label: 'Vastleggen', hint: 'Snel een idee of taak toevoegen' },
  recipes: { label: 'Recepten', hint: 'Recepten per kookapparaat en kookmodus' },
  lists: { label: 'Lijstjes', hint: 'Boodschappenlijst en andere lijstjes, ook zonder bereik' },
  push: { label: 'Pushmeldingen', hint: 'Melding op de telefoon bij open vraag of nieuwe melding' },
}

export const pwaRoles = ['owner', 'member'] as const
export type PwaRole = (typeof pwaRoles)[number]
export const pwaRoleLabels: Record<PwaRole, string> = { owner: 'Eigenaar', member: 'Leden' }

const configSchema = z.object({ enabled: z.boolean(), parts: z.array(z.enum(pwaPartNames)) })
export type PwaConfig = z.infer<typeof configSchema>

const partSettingSchema = z.object({ enabled: z.boolean(), roles: z.array(z.enum(pwaRoles)) })
const settingsSchema = z.object({
  enabled: z.boolean(),
  parts: z.object({
    start: partSettingSchema,
    projects: partSettingSchema,
    reports: partSettingSchema,
    capture: partSettingSchema,
    recipes: partSettingSchema,
    lists: partSettingSchema,
    push: partSettingSchema,
  }),
})
export type PwaSettings = z.infer<typeof settingsSchema>

export function fetchPwaConfig(client: ApiClient = api): Promise<PwaConfig> {
  return client.request('/api/pwa/config', { schema: z.object({ data: configSchema }).transform((answer) => answer.data) })
}

const oneSchema = z.object({ data: settingsSchema }).transform((answer) => answer.data)

export function fetchPwaSettings(client: ApiClient = api): Promise<PwaSettings> {
  return client.request('/api/pwa/settings', { schema: oneSchema })
}

export function savePwaSettings(settings: PwaSettings, client: ApiClient = api): Promise<PwaSettings> {
  return client.request('/api/pwa/settings', { method: 'PUT', body: settings, schema: oneSchema })
}

/** Mails one user the link to the app with the install steps (owner only). */
export function sendPwaInvite(userId: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/pwa/users/${encodeURIComponent(userId)}/invite`, { method: 'POST', schema: z.object({ data: z.object({ sent: z.literal(true) }) }) }).then(() => undefined)
}

/** Per-user rights for the app (ADR 0065): per part follow the role (default), always allow or never allow. */
export type PwaRightMode = 'follow' | 'allow' | 'deny'
export const pwaRightModes: readonly PwaRightMode[] = ['follow', 'allow', 'deny']

const modeSchema = z.enum(pwaRightModes)
const rightsSchema = z
  .object({
    data: z.object({
      parts: z.object({ start: modeSchema, projects: modeSchema, reports: modeSchema, capture: modeSchema, recipes: modeSchema, lists: modeSchema, push: modeSchema }),
      role_allows: z.object({ start: z.boolean(), projects: z.boolean(), reports: z.boolean(), capture: z.boolean(), recipes: z.boolean(), lists: z.boolean(), push: z.boolean() }),
    }),
  })
  .transform((answer) => answer.data)
export type PwaUserRights = z.infer<typeof rightsSchema>

export function fetchPwaUserRights(userId: string, client: ApiClient = api): Promise<PwaUserRights> {
  return client.request(`/api/pwa/users/${encodeURIComponent(userId)}/rights`, { schema: rightsSchema })
}

export function savePwaUserRights(userId: string, parts: Record<PwaPartName, PwaRightMode>, client: ApiClient = api): Promise<PwaUserRights> {
  return client.request(`/api/pwa/users/${encodeURIComponent(userId)}/rights`, { method: 'PUT', body: { parts }, schema: rightsSchema })
}
