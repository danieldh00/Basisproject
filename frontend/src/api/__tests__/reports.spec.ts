import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { makeOption, makeReport, summaryOf } from '@/components/reports/__tests__/report-fixture'

import { ApiContractError } from '../errors'
import {
  attachmentUrl,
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

  it('rejects an answer with an unknown status', async () => {
    const report = makeReport()
    const client = fakeApi({ [`GET /api/reports/${report.id}`]: [200, { data: { ...report, status: 'nieuw' } }] })
    await expect(fetchReport(report.id, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('knows what waits for the user', () => {
    expect(waitsFor({ status: 'vraag open', mine: true })).toBe(true)
    expect(waitsFor({ status: 'vraag open', mine: false })).toBe(false)
    expect(waitsFor({ status: 'akkoord', mine: true })).toBe(false)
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
