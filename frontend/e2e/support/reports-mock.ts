import type { Page } from '@playwright/test'

/**
 * Meldingen for the screen checks (ADR 0029, 0033): one question waiting for the visitor with two options, one other.
 * Both are cards on the board of PRJ-0003 (see sampleTasks).
 */
export const reportProjectId = '0193a1c2-7d4e-7f00-8b00-000000000003'

const base = {
  project_id: reportProjectId,
  reported: true,
  project: 'PRJ-0003 Zonnepanelen monitoren',
  page: 'Offertes',
  device: 'pc',
  pr: null,
  version: null,
  rejection_reason: null,
  created_at: '2026-12-08T09:00:00+00:00',
  updated_at: '2026-12-08T11:00:00+00:00',
  people: [{ name: 'Compagnon', you: false }, { name: 'Eigenaar', you: true }],
}

const attachment = (id: string, kind: 'screenshot' | 'option', label: string | null, title: string | null) => ({
  id,
  kind,
  label,
  title,
  artifact_url: kind === 'option' ? 'https://claude.ai/artifact/voorbeeld' : null,
  mime: 'image/png',
  width: 400,
  height: 300,
  author: 'AquaTech-bouwer',
  created_at: '2026-12-08T10:30:00+00:00',
})

const waiting = {
  ...base,
  id: '0193a1c2-7d4e-7f00-8c00-000000000001',
  code: 'TAK-0012',
  type: 'wens',
  priority: 'normaal',
  status: 'vraag open',
  title: 'Knop "Offerte versturen" duidelijker maken',
  mine: true,
  body: 'De knop valt weg tussen de andere knoppen. Graag opvallender, en ook op de telefoon goed te raken.',
  reporter: 'Compagnon',
  waiting_on: 'you',
  task_id: '0193a1c2-7d4e-7f00-8f00-000000000031',
  open_question: {
    body: 'Welke variant heeft je voorkeur? En moet de knop op de telefoon onderaan vast blijven staan?',
    asked_by: 'AquaTech-bouwer',
    asked_by_role: 'builder',
    via: 'mcp',
    asked_at: '2026-12-08T10:31:00+00:00',
    owner_answers: true,
  },
  comments: [
    { id: '0193a1c2-7d4e-7f00-8c10-000000000001', kind: 'status', author: 'AquaTech-bouwer', author_role: 'builder', via: 'mcp', body: 'Optie A toegevoegd: groene knop rechts.', created_at: '2026-12-08T10:30:00+00:00' },
    { id: '0193a1c2-7d4e-7f00-8c10-000000000002', kind: 'comment', author: 'AquaTech-bouwer', author_role: 'builder', via: 'mcp', body: 'Welke variant heeft je voorkeur? En moet de knop op de telefoon onderaan vast blijven staan?', created_at: '2026-12-08T10:31:00+00:00' },
    { id: '0193a1c2-7d4e-7f00-8c10-000000000003', kind: 'status', author: 'AquaTech-bouwer', author_role: 'builder', via: 'mcp', body: 'Status: akkoord → vraag open.', created_at: '2026-12-08T10:31:01+00:00' },
  ],
  attachments: [
    attachment('0193a1c2-7d4e-7f00-8c20-000000000001', 'screenshot', null, null),
    attachment('0193a1c2-7d4e-7f00-8c20-000000000002', 'option', 'A', 'Groene knop rechts'),
    attachment('0193a1c2-7d4e-7f00-8c20-000000000003', 'option', 'B', 'Vaste balk onderaan'),
  ],
}

const other = {
  ...base,
  id: '0193a1c2-7d4e-7f00-8c00-000000000002',
  code: 'TAK-0011',
  type: 'bug',
  priority: 'hoog',
  status: 'in bouw',
  title: 'Totaal klopt niet na korting',
  mine: false,
  body: 'Bij een korting van 10% wijkt het totaal een cent af.',
  reporter: 'Eigenaar',
  waiting_on: null,
  task_id: '0193a1c2-7d4e-7f00-8f00-000000000032',
  open_question: null,
  comments: [
    { id: '0193a1c2-7d4e-7f00-8c10-000000000004', kind: 'comment', author: 'Eigenaar', author_role: 'owner', via: 'dashboard', body: '**Vraag**: kijk jij even mee, @Compagnon?', mentions: ['@Compagnon'], created_at: '2026-12-08T10:40:00+00:00' },
  ],
  attachments: [],
}

/** A task to test (ADR 0074); only opened by its address, so the list and board flows keep their two reports. */
const testing = {
  ...other,
  id: '0193a1c2-7d4e-7f00-8c00-000000000003',
  code: 'TAK-0013',
  status: 'te testen',
  title: 'Totaal klopt na korting',
  mine: true,
  may_judge: true,
  waiting_on: 'you',
  test: { url: 'https://test.example.com/bestellingen/een-heel-lang-pad-zonder-spaties', instructions: '1. Open een bestelling.\n2. Geef 10% korting.\n3. Het totaal klopt op de cent.', round: 1 },
  approval: { state: 'waiting', approved_by: null, approved_at: null },
}

/** The same task, approved by Claude with its test report (ADR 0094). */
const approvedByClaude = {
  ...testing,
  id: '0193a1c2-7d4e-7f00-8c00-000000000004',
  code: 'TAK-0014',
  waiting_on: null,
  may_withdraw: true,
  approval: { state: 'approved', approved_by: 'AquaTech-bouwer', approved_at: '2026-12-23T10:00:00+00:00', approved_via: 'mcp', connection_account: 'AquaTech-bouwer', test_report_comment_id: '0193a1c2-7d4e-7f00-8c10-000000000005' },
  comments: [
    { id: '0193a1c2-7d4e-7f00-8c10-000000000005', kind: 'comment', author: 'AquaTech-bouwer', author_role: 'builder', via: 'mcp', body: '## Testverslag van Claude\n\nBestelling geopend op https://test.example.com/bestellingen/een-heel-lang-pad-zonder-spaties, 10% korting gegeven op 1440 en 375 px. Het totaal klopt op de cent.\n\n## Niet getest\n\nNiet op een echte telefoon.', mentions: [], created_at: '2026-12-23T10:00:00+00:00' },
  ],
}

/** The list row of a report: everything but body, reporter and attachments, with the number of replies. */
const summary = (report: typeof waiting | typeof other) => ({
  id: report.id, project_id: report.project_id, reporter: report.reporter, waiting_on: report.waiting_on, code: report.code, reported: true, project: report.project, type: report.type, priority: report.priority, status: report.status,
  title: report.title, page: report.page, device: report.device, pr: report.pr, version: report.version,
  rejection_reason: report.rejection_reason, created_at: report.created_at, updated_at: report.updated_at, mine: report.mine,
  comments: report.comments.filter((comment) => comment.kind === 'comment').length,
})

/** A 1x1 PNG, enough to load as an image. */
const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYPj/HwADAgH/eL9ZWQAAAABJRU5ErkJggg==', 'base64')

/** `refuses`: whether the server turns the visitor away, as it does until 2FA is on. */
export async function mockReports(page: Page, refuses: () => boolean): Promise<void> {
  await page.route(/\/api\/reports\/[^/]+\/attachments\/[^/]+$/, (route) => route.fulfill({ contentType: 'image/png', body: pixel }))
  await page.route(/\/api\/reports(\/[^/?]+)?(\?.*)?$/, (route) => {
    if (refuses()) {
      return route.fulfill({ status: 403, json: { message: 'Tweestapsverificatie is verplicht.', code: 'two_factor_required' } })
    }
    const path = new URL(route.request().url()).pathname
    const id = path.split('/')[3]
    if (id === undefined) {
      return route.fulfill({ json: { data: [summary(waiting), summary(other)] } })
    }
    if (id === 'waiting') {
      return route.fulfill({ json: { data: { count: [waiting, other].filter((item) => item.waiting_on === 'you').length } } })
    }
    const report = [waiting, other, testing, approvedByClaude].find((item) => item.id === id)
    return report === undefined ? route.fulfill({ status: 404, json: { message: 'Not found.' } }) : route.fulfill({ json: { data: report } })
  })
}

export const reportIds = { waiting: waiting.id, other: other.id }

/** The board's card details per report id, as GET /api/projects/{id}/tasks sends them (ADR 0033). */
export function reportCards(): Record<string, { id: string; code: string; status: string; waiting_on: string | null; reporter: string | null; reported: boolean; mine: boolean }> {
  return Object.fromEntries(
    [waiting, other].map((report) => [report.id, { id: report.id, code: report.code, status: report.status, waiting_on: report.waiting_on, reporter: report.reporter, reported: true, mine: report.mine }]),
  )
}

/** The two report cards on the board of PRJ-0003. */
export const reportTasks = [
  { id: waiting.task_id, report_id: waiting.id, title: `${waiting.code} · ${waiting.title}`, status: 'waiting' as const },
  { id: other.task_id, report_id: other.id, title: `${other.code} · ${other.title}`, status: 'doing' as const },
]
