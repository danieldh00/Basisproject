import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the tasks, which are the meldingen too (ADR 0028, 0057; screen ADR 0029). The backend sends Dutch labels for status, type, priority and
 * device (the same words MCP uses); input goes back as the English keys. Times are ISO 8601 in UTC.
 */
export const reportStatuses = ['akkoord', 'vraag open', 'in bouw', 'PR open', 'te testen', 'klaar', 'afgewezen'] as const
export const reportStatusSchema = z.enum(reportStatuses)

const utcTimestamp = z.iso.datetime({ offset: true })

/** Who has to act on an open question (ADR 0033): `you` (you filed it) or `reporter` (someone else must answer). */
export const waitingOnSchema = z.enum(['you', 'reporter']).nullable()

/**
 * Approval of a task to test (ADR 0074): null when it is not in testing and was never approved. `approved_via` is mcp when
 * Claude approved it after its own test (ADR 0094); the comment with that id holds the test report. The defaults keep
 * answers stored by an older version readable.
 */
const approvalSchema = z
  .object({
    state: z.enum(['waiting', 'approved']),
    approved_by: z.string().nullable(),
    approved_at: utcTimestamp.nullable(),
    approved_via: z.enum(['dashboard', 'mcp']).nullable().default(null),
    connection_account: z.string().nullable().default(null),
    test_report_comment_id: z.uuid().nullable().default(null),
  })
  .nullable()
  .default(null)

/** What to test (ADR 0074); `round` goes back with the verdict, so an old screen cannot approve a newer build. */
const testSchema = z.object({ url: z.string().nullable(), instructions: z.string().nullable(), round: z.number().int() }).nullable().default(null)

const summaryShape = {
  approval: approvalSchema,
  id: z.uuid(),
  project_id: z.uuid(),
  code: z.string().regex(/^TAK-\d{4,}$/),
  project: z.string().nullable(),
  /** Null for a task nobody filed (the owner's own, a GitHub issue; ADR 0057). */
  type: z.enum(['bug', 'wens']).nullable(),
  priority: z.enum(['laag', 'normaal', 'hoog']).nullable(),
  status: reportStatusSchema,
  /** Whether a reporter filed it: the filter "Van melders". */
  reported: z.boolean(),
  title: z.string(),
  page: z.string().nullable(),
  device: z.enum(['telefoon', 'pc']).nullable(),
  pr: z.object({ number: z.number().int(), url: z.string().nullable() }).nullable(),
  version: z.string().nullable(),
  rejection_reason: z.string().nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
  mine: z.boolean(),
  reporter: z.string().nullable(),
  waiting_on: waitingOnSchema,
}

export const reportSummarySchema = z.object({ ...summaryShape, comments: z.number().int() })

/** Account roles as the backend sends them; a builder is the account of an AI builder (ADR 0026). */
const roleSchema = z.enum(['owner', 'member', 'builder', 'recipes']).nullable()
/** Where a line came from (ADR 0033): through the AI connection (a Claude), the dashboard, a reply by e-mail (ADR 0045), or unknown (older lines). */
const viaSchema = z.enum(['mcp', 'dashboard', 'mail']).nullable()

export const reportCommentSchema = z.object({
  id: z.uuid(),
  kind: z.enum(['comment', 'status', 'choice']),
  author: z.string().nullable(),
  author_role: roleSchema,
  via: viaSchema,
  body: z.string(),
  /** The tags in the text as written, "@Anna" (ADR 0088); the default keeps answers stored by an older version readable. */
  mentions: z.array(z.string()).default([]),
  created_at: utcTimestamp,
})

/** Someone who can be tagged with @name; `you` is the signed-in user. */
const personSchema = z.object({ name: z.string(), you: z.boolean() })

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

/** The question that waits for the reporter (ADR 0033); `body` is null when only options were added. */
export const openQuestionSchema = z.object({
  body: z.string().nullable(),
  asked_by: z.string().nullable(),
  asked_by_role: roleSchema,
  via: viaSchema,
  asked_at: utcTimestamp,
  /** The owner's reply answers it too: someone else (a builder) opened the question (ADR 0041). */
  owner_answers: z.boolean(),
})

export const reportDetailSchema = z.object({
  ...summaryShape,
  body: z.string().nullable(),
  test: testSchema,
  /** Whether to offer "Akkoord" and "Niet goed" (ADR 0076); the default keeps answers stored by an older version readable. */
  may_judge: z.boolean().default(false),
  /** Whether to offer "Akkoord intrekken" (ADR 0094). */
  may_withdraw: z.boolean().default(false),
  task_id: z.uuid().nullable(),
  open_question: openQuestionSchema.nullable(),
  people: z.array(personSchema).default([]),
  comments: z.array(reportCommentSchema),
  attachments: z.array(reportAttachmentSchema),
})

export type ReportStatus = z.infer<typeof reportStatusSchema>
export type ReportSummary = z.infer<typeof reportSummarySchema>
export type ReportDetail = z.infer<typeof reportDetailSchema>
export type ReportComment = z.infer<typeof reportCommentSchema>
export type ReportPerson = z.infer<typeof personSchema>
export type ReportAttachment = z.infer<typeof reportAttachmentSchema>
export type OpenQuestion = z.infer<typeof openQuestionSchema>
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

const waitingSchema = z.object({ data: z.object({ count: z.number().int().min(0) }) }).transform((answer) => answer.data.count)

/** How many open questions wait for you as reporter: the counter next to Taken in the menu (ADR 0035). */
export function fetchWaitingCount(client: ApiClient = api): Promise<number> {
  return client.request('/api/reports/waiting', { schema: waitingSchema })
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

/** The reporter (or the owner) adds one screenshot to an open report (ADR 0040); base64 without the data: prefix. */
export function addScreenshot(id: string, image: string, description: string | null, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/attachments`, { method: 'POST', body: { image, description }, schema: oneSchema })
}

export function chooseOption(id: string, attachment: string, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/choice`, { method: 'POST', body: { attachment }, schema: oneSchema })
}

/** "Akkoord" or "Niet goed" of the reporter or the owner on a task to test (ADR 0074). */
export function giveVerdict(id: string, round: number, verdict: 'approve' | 'reject', reason: string | null, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/verdict`, { method: 'POST', body: { round, verdict, reason }, schema: oneSchema })
}

/** "Akkoord intrekken" of the owner or a tester, until the task is done (ADR 0094). */
export function withdrawApproval(id: string, client: ApiClient = api): Promise<ReportDetail> {
  return client.request(`/api/reports/${encodeURIComponent(id)}/approval`, { method: 'DELETE', schema: oneSchema })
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
export function waitsFor(report: Pick<ReportSummary, 'waiting_on'>): boolean {
  return report.waiting_on === 'you'
}

/** The status as a person reads it: an approved test waits for the release (ADR 0074). */
export function statusLabel(status: ReportStatus, approved: boolean): string {
  return status === 'te testen' && approved ? 'goedgekeurd · wacht op release' : status
}

/** Short text for whom an open question waits: "Wacht op jou" or "Wacht op <melder>"; null without open question. */
export function waitingLabel(report: Pick<ReportSummary, 'waiting_on' | 'reporter'>): string | null {
  if (report.waiting_on === 'you') return 'Wacht op jou'
  if (report.waiting_on === 'reporter') return `Wacht op ${report.reporter ?? 'de melder'}`
  return null
}

/**
 * How the author of a line is introduced (ADR 0033): a builder account is an AI builder, and a line through the AI
 * connection was placed by a Claude on behalf of that account. Null = nothing to add.
 */
export function authorNote(role: ReportComment['author_role'], via: ReportComment['via']): string | null {
  if (role === 'builder') return 'bouwaccount (Claude)'
  if (via === 'mcp') return 'via Claude'
  if (via === 'mail') return 'via e-mail'
  return null
}

/** The address of a report's card on its project's board (ADR 0033). */
export function reportCardRoute(report: Pick<ReportSummary, 'id' | 'project_id'>): { name: 'project-report'; params: { id: string; reportId: string } } {
  return { name: 'project-report', params: { id: report.project_id, reportId: report.id } }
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
