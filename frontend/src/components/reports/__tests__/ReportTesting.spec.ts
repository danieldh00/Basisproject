import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import ReportTesting from '../ReportTesting.vue'
import { makeReport } from './report-fixture'
import { stubFetch } from '@/__tests__/fake-api'

const test = { url: 'https://test.example.com/x', instructions: 'Sla op en kijk.', round: 2 }
const waiting = { state: 'waiting' as const, approved_by: null, approved_at: null, approved_via: null, connection_account: null, test_report_comment_id: null }
const commentId = '0193a1c2-7d4e-7f00-8c10-000000000099'
const byClaude = { state: 'approved' as const, approved_by: 'Bouwer', approved_at: '2026-12-23T09:00:00+00:00', approved_via: 'mcp' as const, connection_account: 'Bouwer', test_report_comment_id: commentId }
const comment = { id: commentId, kind: 'comment' as const, author: 'Bouwer', author_role: 'builder' as const, via: 'mcp' as const, body: '## Testverslag van Claude\n\nOpgeslagen op 375 px.', mentions: [], created_at: '2026-12-23T09:00:00+00:00' }

describe('ReportTesting', () => {
  beforeEach(() => {
    vi.unstubAllGlobals()
  })

  it('offers who may judge Akkoord and Niet goed, and requires a reason', async () => {
    const report = makeReport({ status: 'te testen', test, approval: waiting, mine: false, may_judge: true })
    const wrapper = mount(ReportTesting, { props: { report } })

    expect(wrapper.text()).toContain('Sla op en kijk.')
    expect(wrapper.get('a').attributes('href')).toBe(test.url)
    const refuse = wrapper.findAll('button').find((button) => button.text() === 'Niet goed')
    await refuse?.trigger('click')
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
  })

  it('sends the round the person looked at', async () => {
    const report = makeReport({ status: 'te testen', test, approval: waiting, mine: false, may_judge: true })
    const approved = { ...report, approval: { ...waiting, state: 'approved' as const, approved_by: 'Compagnon', approved_at: '2026-12-22T09:00:00+00:00', approved_via: 'dashboard' as const } }
    const calls = stubFetch({ [`POST /api/reports/${report.id}/verdict`]: [200, { data: approved }] })
    const wrapper = mount(ReportTesting, { props: { report } })

    await wrapper.findAll('button').find((button) => button.text() === 'Akkoord')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/reports/${report.id}/verdict`)
    expect(wrapper.emitted('changed')).toHaveLength(1)
    await wrapper.setProps({ report: approved })
    expect(wrapper.text()).toContain('wacht op release')
    expect(wrapper.text()).toContain('Akkoord van Compagnon')
    expect(wrapper.text()).not.toContain('Claude')
    expect(wrapper.find('.test-report').exists()).toBe(false)
  })

  it('keeps a half typed reason when the report is refreshed, and clears it for a new round (B-021)', async () => {
    const report = makeReport({ status: 'te testen', test, approval: waiting, mine: false, may_judge: true })
    const wrapper = mount(ReportTesting, { props: { report } })
    await wrapper.findAll('button').find((button) => button.text() === 'Niet goed')?.trigger('click')
    await wrapper.get('textarea').setValue('De knop doet')

    await wrapper.setProps({ report: { ...report, comments: [comment] } })
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('De knop doet')

    await wrapper.setProps({ report: { ...report, test: { ...test, round: 3 } } })
    expect(wrapper.find('textarea').exists()).toBe(false)
  })

  it('shows no buttons to someone who may not judge', () => {
    const report = makeReport({ status: 'te testen', test, approval: waiting, mine: true, may_judge: false, reporter: 'Compagnon' })
    const wrapper = mount(ReportTesting, { props: { report } })

    expect(wrapper.findAll('button')).toHaveLength(0)
    expect(wrapper.text()).toContain('Wacht op akkoord van Compagnon')
  })

  it('says that Claude approved it, for whom, with the test report', () => {
    const report = makeReport({ status: 'te testen', test, approval: byClaude, comments: [comment] })
    const wrapper = mount(ReportTesting, { props: { report } })

    expect(wrapper.text()).toContain('Goedgekeurd door Claude namens Bouwer')
    expect(wrapper.get('.test-report').text()).toContain('Opgeslagen op 375 px.')
    expect(wrapper.findAll('button')).toHaveLength(0)
  })

  it('takes an approval back for who may withdraw it', async () => {
    const report = makeReport({ status: 'te testen', test, approval: byClaude, comments: [comment], may_judge: true, may_withdraw: true })
    const withdrawn = { ...report, approval: waiting, may_withdraw: false }
    const calls = stubFetch({ [`DELETE /api/reports/${report.id}/approval`]: [200, { data: withdrawn }] })
    const wrapper = mount(ReportTesting, { props: { report } })

    await wrapper.findAll('button').find((button) => button.text() === 'Akkoord intrekken')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`DELETE /api/reports/${report.id}/approval`)
    expect(wrapper.emitted('changed')).toEqual([[withdrawn]])
  })
})
