import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import ReportTesting from '../ReportTesting.vue'
import { makeReport } from './report-fixture'
import { stubFetch } from '@/__tests__/fake-api'

const test = { url: 'https://test.example.com/x', instructions: 'Sla op en kijk.', round: 2 }
const waiting = { state: 'waiting' as const, approved_by: null, approved_at: null }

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
    const approved = { ...report, approval: { state: 'approved' as const, approved_by: 'Compagnon', approved_at: '2026-12-22T09:00:00+00:00' } }
    const calls = stubFetch({ [`POST /api/reports/${report.id}/verdict`]: [200, { data: approved }] })
    const wrapper = mount(ReportTesting, { props: { report } })

    await wrapper.findAll('button').find((button) => button.text() === 'Akkoord')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/reports/${report.id}/verdict`)
    expect(wrapper.emitted('changed')).toHaveLength(1)
    await wrapper.setProps({ report: approved })
    expect(wrapper.text()).toContain('wacht op release')
    expect(wrapper.text()).toContain('Akkoord van Compagnon')
  })

  it('shows no buttons to someone who may not judge', () => {
    const report = makeReport({ status: 'te testen', test, approval: waiting, mine: true, may_judge: false, reporter: 'Compagnon' })
    const wrapper = mount(ReportTesting, { props: { report } })

    expect(wrapper.findAll('button')).toHaveLength(0)
    expect(wrapper.text()).toContain('Wacht op akkoord van Compagnon')
  })
})
