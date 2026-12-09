import type { Page } from '@playwright/test'

/** Meldingen for the screen checks (ADR 0029): one question waiting for the visitor with two options, one other. */
const base = {
  project: 'PRJ-0003 AquaTech',
  page: 'Offertes',
  device: 'pc',
  pr: null,
  version: null,
  rejection_reason: null,
  created_at: '2026-12-08T09:00:00+00:00',
  updated_at: '2026-12-08T11:00:00+00:00',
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
  comments: [
    { id: '0193a1c2-7d4e-7f00-8c10-000000000001', kind: 'status', author: 'AquaTech-bouwer', body: 'Optie A toegevoegd: groene knop rechts.', created_at: '2026-12-08T10:30:00+00:00' },
    { id: '0193a1c2-7d4e-7f00-8c10-000000000002', kind: 'comment', author: 'AquaTech-bouwer', body: 'Welke variant heeft je voorkeur?', created_at: '2026-12-08T10:31:00+00:00' },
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
  comments: [],
  attachments: [],
}

/** The list row of a report: everything but body, reporter and attachments, with the number of replies. */
const summary = (report: typeof waiting | typeof other) => ({
  id: report.id, code: report.code, project: report.project, type: report.type, priority: report.priority, status: report.status,
  title: report.title, page: report.page, device: report.device, pr: report.pr, version: report.version,
  rejection_reason: report.rejection_reason, created_at: report.created_at, updated_at: report.updated_at, mine: report.mine,
  comments: report.comments.filter((comment) => comment.kind === 'comment').length,
})

/** A 1x1 PNG, enough to load as an image. */
const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYPj/HwADAgH/eL9ZWQAAAABJRU5ErkJggg==', 'base64')

export async function mockReports(page: Page): Promise<void> {
  await page.route(/\/api\/reports\/[^/]+\/attachments\/[^/]+$/, (route) => route.fulfill({ contentType: 'image/png', body: pixel }))
  await page.route(/\/api\/reports(\/[^/?]+)?(\?.*)?$/, (route) => {
    const path = new URL(route.request().url()).pathname
    const id = path.split('/')[3]
    if (id === undefined) {
      return route.fulfill({ json: { data: [summary(waiting), summary(other)] } })
    }
    const report = [waiting, other].find((item) => item.id === id)
    return report === undefined ? route.fulfill({ status: 404, json: { message: 'Not found.' } }) : route.fulfill({ json: { data: report } })
  })
}

export const reportIds = { waiting: waiting.id, other: other.id }
