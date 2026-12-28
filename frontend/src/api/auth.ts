import { z } from 'zod'

import { forgetHouse } from './houseStore'
import { api, type ApiClient } from './http'

/**
 * Client for sign-in, two-factor authentication and password management.
 * The backend runs Laravel Fortify headless under /api/auth (ADR 0009); /api/me returns the signed-in user.
 */

export const meSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  email: z.string(),
  // owner | member | builder (ADR 0026): a member only sees the projects shared with them, a builder only its own account.
  role: z.enum(['owner', 'member', 'builder', 'recipes']),
  two_factor_enabled: z.boolean(),
})
export type Me = z.infer<typeof meSchema>

const loginResultSchema = z.object({ two_factor: z.boolean() })
export type LoginResult = z.infer<typeof loginResultSchema>

const qrCodeSchema = z.object({ svg: z.string().startsWith('<svg'), url: z.string().startsWith('otpauth://') })
export type TwoFactorQrCode = z.infer<typeof qrCodeSchema>

const recoveryCodesSchema = z.array(z.string().min(1))
const passwordStatusSchema = z.object({ confirmed: z.boolean() })

export function fetchMe(client: ApiClient = api): Promise<Me> {
  return client.request('/api/me', { schema: meSchema })
}

/**
 * First sign-in step. `remember` = "Ingelogd blijven" (ADR 0030): after the 2FA step the browser gets a cookie that keeps
 * this device signed in for at most 30 days.
 */
export function login(email: string, password: string, remember: boolean, client: ApiClient = api): Promise<LoginResult> {
  return client.request('/api/auth/login', { method: 'POST', body: { email, password, remember }, schema: loginResultSchema })
}

/** Second sign-in step: either a TOTP code from the authenticator app or a one-time recovery code. */
export function completeTwoFactorChallenge(input: { code: string } | { recovery_code: string }, client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/two-factor-challenge', { method: 'POST', body: input })
}

const endedSessionsSchema = z.object({ ended_sessions: z.number().int().nonnegative() })

/**
 * "Overal elders uitloggen" (ADR 0030): withdraws "Ingelogd blijven" everywhere and ends the other sessions and their push
 * messages. `pushEndpoint` is the subscription of this browser, which stays.
 */
export async function endOtherSessions(pushEndpoint: string | null, client: ApiClient = api): Promise<number> {
  const result = await client.request('/api/account/sessions/end-others', { method: 'POST', body: { push_endpoint: pushEndpoint }, schema: endedSessionsSchema })
  return result.ended_sessions
}

export function logout(client: ApiClient = api): Promise<void> {
  forgetHouse()
  return client.request('/api/auth/logout', { method: 'POST' })
}

/** Whether the password was confirmed recently; 2FA changes require that (Fortify `confirmPassword`). */
export async function isPasswordConfirmed(client: ApiClient = api): Promise<boolean> {
  const status = await client.request('/api/auth/user/confirmed-password-status', { schema: passwordStatusSchema })
  return status.confirmed
}

export function confirmPassword(password: string, client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/confirm-password', { method: 'POST', body: { password } })
}

export function enableTwoFactor(client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/two-factor-authentication', { method: 'POST' })
}

export function fetchTwoFactorQrCode(client: ApiClient = api): Promise<TwoFactorQrCode> {
  return client.request('/api/auth/user/two-factor-qr-code', { schema: qrCodeSchema })
}

export function confirmTwoFactor(code: string, client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/confirmed-two-factor-authentication', { method: 'POST', body: { code } })
}

export function fetchRecoveryCodes(client: ApiClient = api): Promise<string[]> {
  return client.request('/api/auth/user/two-factor-recovery-codes', { schema: recoveryCodesSchema })
}

export function regenerateRecoveryCodes(client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/two-factor-recovery-codes', { method: 'POST' })
}

/** Also ends push messages on the other devices; `push_endpoint` is the subscription of this browser, which stays. */
export function updatePassword(
  input: { current_password: string; password: string; password_confirmation: string; push_endpoint: string | null },
  client: ApiClient = api,
): Promise<void> {
  return client.request('/api/auth/user/password', { method: 'PUT', body: input })
}

/** The manual-entry key from an otpauth:// URL, for authenticator apps that cannot scan the QR code. */
export function secretFromOtpauthUrl(url: string): string | null {
  try {
    return new URL(url).searchParams.get('secret')
  } catch {
    return null
  }
}

const notificationsSchema = z
  .object({ data: z.object({ notify_questions: z.boolean(), reply_by_mail: z.boolean() }) })
  .transform((answer) => ({ notifyQuestions: answer.data.notify_questions, replyByMail: answer.data.reply_by_mail }))

export type NotificationSettingsState = z.infer<typeof notificationsSchema>

/** Whether you get a mail when a question waits for you (ADR 0044) and whether replying by mail works (ADR 0045). */
export function fetchNotifyQuestions(client: ApiClient = api): Promise<NotificationSettingsState> {
  return client.request('/api/account/notifications', { schema: notificationsSchema })
}

/** Switches the mail about an open question on or off (ADR 0044). */
export function setNotifyQuestions(value: boolean, client: ApiClient = api): Promise<NotificationSettingsState> {
  return client.request('/api/account/notifications', { method: 'PUT', body: { notify_questions: value }, schema: notificationsSchema })
}
