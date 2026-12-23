import { reportSummarySchema, type ReportAttachment, type ReportDetail, type ReportSummary } from '@/api/reports'

let counter = 0

/** A report as the API sends it; ids count up so several fixtures do not collide. */
export function makeReport(overrides: Partial<ReportDetail> = {}): ReportDetail {
  counter += 1
  const suffix = String(counter).padStart(12, '0')
  return {
    id: `0193a1c2-7d4e-7f00-8a00-${suffix}`,
    project_id: '0193a1c2-7d4e-7f00-8c00-000000000003',
    code: `TAK-${String(counter).padStart(4, '0')}`,
    project: 'PRJ-0003 AquaTech',
    type: 'bug',
    priority: 'normaal',
    status: 'akkoord',
    reported: true,
    title: 'Knop werkt niet',
    page: null,
    device: null,
    pr: null,
    version: null,
    rejection_reason: null,
    created_at: '2026-12-08T10:00:00+00:00',
    updated_at: '2026-12-08T10:00:00+00:00',
    mine: true,
    body: 'Na opslaan gebeurt er niets.',
    reporter: 'Compagnon',
    waiting_on: null,
    task_id: '0193a1c2-7d4e-7f00-8d00-000000000001',
    open_question: null,
    approval: null,
    test: null,
    may_judge: false,
    may_withdraw: false,
    people: [],
    comments: [],
    attachments: [],
    ...overrides,
  }
}

export function summaryOf(report: ReportDetail): ReportSummary {
  return reportSummarySchema.parse({ ...report, comments: report.comments.filter((comment) => comment.kind === 'comment').length })
}

export function makeOption(label: string, overrides: Partial<ReportAttachment> = {}): ReportAttachment {
  counter += 1
  return {
    id: `0193a1c2-7d4e-7f00-8b00-${String(counter).padStart(12, '0')}`,
    kind: 'option',
    label,
    title: `Variant ${label}`,
    artifact_url: null,
    mime: 'image/png',
    width: 400,
    height: 300,
    author: 'Bouwer',
    created_at: '2026-12-08T11:00:00+00:00',
    ...overrides,
  }
}
