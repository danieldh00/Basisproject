import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Accounts and their projects (ADR 0026), owner only. Every change needs a recent password confirmation
 * (HTTP 423 otherwise). Creating a member or a new invitation returns a one-time link that is shown once.
 */
export const userSchema = z.object({
  id: z.uuid(),
  name: z.string().max(100),
  // The server checks an address when it is typed in. One odd address must never hide the whole list.
  email: z.string().max(255),
  role: z.enum(['owner', 'member', 'builder', 'recipes']),
  two_factor_enabled: z.boolean(),
  blocked_at: z.iso.datetime().nullable(),
  project_ids: z.array(z.uuid()).max(200),
  /** Projects where this member may approve or refuse every task to test (ADR 0076). */
  tester_project_ids: z.array(z.uuid()).max(200),
  created_at: z.iso.datetime().nullable(),
})
export type User = z.infer<typeof userSchema>

const listSchema = z.object({ data: z.array(userSchema).max(200) }).transform((answer) => answer.data)
const oneSchema = z.object({ data: userSchema }).transform((answer) => answer.data)
const withLinkSchema = z.object({ data: userSchema, invitation_url: z.url() })
export type UserWithLink = z.infer<typeof withLinkSchema>

export interface UserInput {
  name: string
  email: string
  role: InvitableRole
  project_ids: string[]
  tester_project_ids: string[]
}

/** Roles the owner can give: a member (person), a builder (an AI builder's own account, MCP only) or recipes (only recipes in the app). */
export type InvitableRole = 'member' | 'builder' | 'recipes'

export function listUsers(client: ApiClient = api): Promise<User[]> {
  return client.request('/api/users', { schema: listSchema })
}

export function createUser(input: UserInput, client: ApiClient = api): Promise<UserWithLink> {
  return client.request('/api/users', { method: 'POST', body: input, schema: withLinkSchema })
}

export function updateUser(id: string, input: { name?: string; role?: InvitableRole; project_ids?: string[]; tester_project_ids?: string[] }, client: ApiClient = api): Promise<User> {
  return client.request(`/api/users/${encodeURIComponent(id)}`, { method: 'PATCH', body: input, schema: oneSchema })
}

export function newInvitation(id: string, client: ApiClient = api): Promise<UserWithLink> {
  return client.request(`/api/users/${encodeURIComponent(id)}/invitation`, { method: 'POST', schema: withLinkSchema })
}

export function setBlocked(id: string, blocked: boolean, client: ApiClient = api): Promise<User> {
  return client.request(`/api/users/${encodeURIComponent(id)}/block`, { method: blocked ? 'POST' : 'DELETE', schema: oneSchema })
}

export function resetTwoFactor(id: string, client: ApiClient = api): Promise<User> {
  return client.request(`/api/users/${encodeURIComponent(id)}/two-factor`, { method: 'DELETE', schema: oneSchema })
}

/**
 * Deletes a member or builder (ADR 0034): sessions, AI-koppelingen and bouwtokens end at once; reports and the log keep
 * the name. Cannot be undone.
 */
export function deleteUser(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/users/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function acceptInvitation(
  input: { email: string; token: string; password: string; password_confirmation: string },
  client: ApiClient = api,
): Promise<void> {
  return client.request('/api/invitations/accept', { method: 'POST', body: input })
}
