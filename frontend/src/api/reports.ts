import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the meldingen (ADR 0028, screen ADR 0029). The backend sends Dutch labels for status, type, priority and
 * device (the same words MCP uses); input goes back as the English keys. Times are ISO 8601 in UTC.
 */
export const reportStatuses = ['akkoord', 'vraag open', 'in bouw', 'PR open', 'klaar', 'afgewezen'] as const
export const reportStatusSchema = z.enum(reportStatuses)

const utcTimestamp = z.iso.datetime({ offset: true })

const summaryShape = {
  id: z.uuid(),
  code: z.string().regex(/^TAK-\d{4,}$/),
  project: z.string().nullable(),
  type: z.enum(['bug', 'wens']),
  priority: z.enum(['laag', 'normaal', 'hoog']),
  status: reportStatusSchema,
  title: z.string(),
  page: z.string().nullable(),
  device: z.enum(['telefoon', 'pc']).nullable(),
  pr: z.object({ number: z.number().int(), url: z.string().nullable() }).nullable(),
  version: z.string().nullable(),
  rejection_reason: z.string().nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
  mine: z.boolean(),
}

export const reportSummarySchema = z.object({ ...summaryShape, comments: z.number().int() })

export const reportCommentSchema = z.object({
  id: z.uuid(),
  kind: z.enum(['comment', 'status']),
  author: z.string().nullable(),
  body: z.string(),
  created_at: utcTimestamp,
})

export const reportAttachmentSchema = z.object({
  id: z.uuid(),
  kind: z.enum(['screenshot', 'option']),
  label: z.string().nullable(),
  title: z.string().nullable(),
  artifact_url: z.string().nullable(),
  mime: z.string(),
  width: z.number().int(),
  height: z.number().int(),
  author: z.string().nullable(),
  created_at: utcTimestamp,
})

export const reportDetailSchema = z.object({
  ...summaryShape,
  body: z.string(),
  reporter: z.string().nullable(),
  comments: z.array(reportCommentSchema),
  attachments: z.array(reportAttachmentSchema),
})

export type ReportStatus = z.infer<typeof reportStatusSchema>
export type ReportSummary = z.infer<typeof reportSummarySchema>
export type ReportDetail = z.infer<typeof reportDetailSchema>
export type ReportComment = z.infer<typeof reportCommentSchema>
export type ReportAttachment = z.infer<typeof reportAttachmentSchema>
export type ReportFilter = 'open' | 'closed' | 'all'

export interface ReportInput {
  project: string
  type: 'bug' | 'wish'
  priority: 'low' | 'normal' | 'high'
  title: string
  body: string
  page: string | null
  device: 'phone' | 'pc' | null
  /** Base64 without the data: prefix (png, jpg or webp). */
  screenshots: string[]
}

const listSchema = z.object({ data: z.array(reportSummarySchema) }).transform((answer) => answer.data)
const oneSchema = z.object({ data: reportDetailSchema }).transform((answer) => answer.data)

export function listReports(filter: ReportFilter = 'open', client: ApiClient = api): Promise<ReportSummary[]> {
  const suffix = filter === 'open' ? '' : `?status=${filter}`
  return client.request(`/api/reports${suffix}`, { schema: listSchema })
}

export function fetchReport(id: string, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}`, { schema: oneSchema })
}

export function createReport(input: ReportInput, client: ApiClient = api): Promise<ReportDetail> {
  return client.request('/api/reports', { method: 'POST', body: input, schema: oneSchema })
}

export function commentOnReport(id: string, body: string, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/comments`, { method: 'POST', body: { body }, schema: oneSchema })
}

export function chooseOption(id: string, attachment: string, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/choice`, { method: 'POST', body: { attachment }, schema: oneSchema })
}

/** Owner only: back to akkoord, or afgewezen with a reason. */
export function setReportStatus(id: string, status: 'accepted' | 'rejected', reason: string | null, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/status`, { method: 'POST', body: { status, reason }, schema: oneSchema })
}

/** Address of an image; the browser sends the session cookie along (same origin). */
export function attachmentUrl(reportId: string, attachmentId: string): string {
  return `/api/reports/${encodeURIComponent(reportId)}/attachments/${encodeURIComponent(attachmentId)}`
}

/**
 * Whether a report waits for this user: an open question on a report they filed (they answer or choose an option).
 */
export function waitsFor(report: Pick<ReportSummary, 'status' | 'mine'>): boolean {
  return report.status === 'vraag open' && report.mine
}

/** Only links to claude.ai or claude.com artifacts are shown as links (the backend only stores those). */
export function safeArtifactUrl(url: string | null): string | null {
  if (url === null) return null
  try {
    const parsed = new URL(url)
    const host = parsed.hostname
    return parsed.protocol === 'https:' && (host === 'claude.ai' || host === 'claude.com' || host.endsWith('.claude.ai') || host.endsWith('.claude.com')) ? parsed.href : null
  } catch {
    return null
  }
}

/** Same rule for a PR link: only github.com. */
export function safePrUrl(url: string | null): string | null {
  if (url === null) return null
  try {
    const parsed = new URL(url)
    return parsed.protocol === 'https:' && parsed.hostname === 'github.com' ? parsed.href : null
  } catch {
    return null
  }
}
