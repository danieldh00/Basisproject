import { z } from 'zod'

import { api, type ApiClient } from './http'

/** The maillog (ADR 0049, Instellingen → Maillog): the latest send attempts of outgoing mail, owner only. */
export const mailLogEntrySchema = z.object({
  id: z.uuid(),
  status: z.enum(['sent', 'failed']),
  recipients: z.string().max(500),
  subject: z.string().max(300),
  error: z.string().max(300).nullable(),
  created_at: z.iso.datetime({ offset: true }),
  report: z.object({ id: z.uuid(), code: z.string().max(20), project_id: z.uuid() }).nullable(),
})
export type MailLogEntry = z.infer<typeof mailLogEntrySchema>

export function fetchMailLog(failedOnly: boolean, client: ApiClient = api): Promise<MailLogEntry[]> {
  const query = failedOnly ? '?status=failed' : ''
  return client.request(`/api/mail-log${query}`, { schema: z.object({ data: z.array(mailLogEntrySchema) }).transform((answer) => answer.data) })
}
