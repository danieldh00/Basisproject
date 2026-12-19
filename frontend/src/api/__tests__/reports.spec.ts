import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { makeOption, makeReport, summaryOf } from '@/components/reports/__tests__/report-fixture'

import { ApiContractError } from '../errors'
import {
  attachmentUrl,
  authorNote,
  reportCardRoute,
  waitingLabel,
  chooseOption,
  commentOnReport,
  createReport,
  fetchReport,
  listReports,
  safeArtifactUrl,
  safePrUrl,
  setReportStatus,
  waitsFor,
} from '../reports'

describe('reports api', () => {
  it('lists, fetches and writes reports', async () => {
    const report = makeReport()
    const client = fakeApi({
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      'GET /api/reports?status=closed': [200, { data: [] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
      'POST /api/reports': [201, { data: report }],
      [`POST /api/reports/${report.id}/comments`]: [200, { data: report }],
      [`POST /api/reports/${report.id}/choice`]: [200, { data: report }],
      [`POST /api/reports/${report.id}/status`]: [200, { data: report }],
    })
    await expect(listReports('open', client)).resolves.toEqual([summaryOf(report)])
    await expect(listReports('closed', client)).resolves.toEqual([])
    await expect(fetchReport(report.id, client)).resolves.toEqual(report)
    await expect(
      createReport({ project: 'p', type: 'bug', priority: 'normal', title: 't', body: 'b', page: null, device: null, screenshots: [] }, client),
    ).resolves.toEqual(report)
    await expect(commentOnReport(report.id, 'hoi', client)).resolves.toEqual(report)
    await expect(chooseOption(report.id, 'a', client)).resolves.toEqual(report)
    await expect(setReportStatus(report.id, 'rejected', 'dubbel', client)).resolves.toEqual(report)
  })

  it('accepts a report whose author was moved to the recipes role', async () => {
    const report = makeReport()
    const comment = {
      id: '0193a1c2-7d4e-7f00-8a00-0000000000c1',
      kind: 'comment',
      author: 'Kok',
      author_role: 'recipes',
      via: 'dashboard',
      body: 'Hoi',
      created_at: '2026-12-08T10:00:00+00:00',
    }
    const client = fakeApi({ [`GET /api/reports/${report.id}`]: [200, { data: { ...report, comments: [comment] } }] })
    const fetched = await fetchReport(report.id, client)
    expect(fetched.comments[0]?.author_role).toBe('recipes')
  })

  it('rejects an answer with an unknown status', async () => {
    const report = makeReport()
    const client = fakeApi({ [`GET /api/reports/${report.id}`]: [200, { data: { ...report, status: 'nieuw' } }] })
    await expect(fetchReport(report.id, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('knows what waits for the user and for whom a question waits', () => {
    expect(waitsFor({ waiting_on: 'you' })).toBe(true)
    expect(waitsFor({ waiting_on: 'reporter' })).toBe(false)
    expect(waitsFor({ waiting_on: null })).toBe(false)
    expect(waitingLabel({ waiting_on: 'you', reporter: 'Compagnon' })).toBe('Wacht op jou')
    expect(waitingLabel({ waiting_on: 'reporter', reporter: 'Compagnon' })).toBe('Wacht op Compagnon')
    expect(waitingLabel({ waiting_on: 'reporter', reporter: null })).toBe('Wacht op de melder')
    expect(waitingLabel({ waiting_on: null, reporter: 'Compagnon' })).toBeNull()
  })

  it('says when a line was placed by a Claude', () => {
    expect(authorNote('builder', 'mcp')).toBe('bouwaccount (Claude)')
    expect(authorNote('owner', 'mcp')).toBe('via Claude')
    expect(authorNote('member', 'dashboard')).toBeNull()
    expect(authorNote(null, null)).toBeNull()
  })

  it('links a report to its card on the board', () => {
    const report = makeReport()
    expect(reportCardRoute(report)).toEqual({ name: 'project-report', params: { id: report.project_id, reportId: report.id } })
  })

  it('only links to claude.ai artifacts and github.com PRs', () => {
    expect(safeArtifactUrl('https://claude.ai/artifact/abc')).toBe('https://claude.ai/artifact/abc')
    expect(safeArtifactUrl('https://claude.com/x')).toBe('https://claude.com/x')
    expect(safeArtifactUrl('javascript:alert(1)')).toBeNull()
    expect(safeArtifactUrl('https://claude.ai.evil.example/x')).toBeNull()
    expect(safeArtifactUrl(null)).toBeNull()
    expect(safePrUrl('https://github.com/o/r/pull/1')).toBe('https://github.com/o/r/pull/1')
    expect(safePrUrl('http://github.com/o/r/pull/1')).toBeNull()
    expect(attachmentUrl('r', makeOption('A').id)).toMatch(/^\/api\/reports\/r\/attachments\//)
  })
})
