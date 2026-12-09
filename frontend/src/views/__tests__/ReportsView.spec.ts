import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import ReportConversation from '@/components/reports/ReportConversation.vue'
import ReportForm from '@/components/reports/ReportForm.vue'
import { makeOption, makeReport, summaryOf } from '@/components/reports/__tests__/report-fixture'
import { refreshSession, resetSessionForTests } from '@/session'

import ReportsView from '../ReportsView.vue'

async function mountAt(path: string, routes: Routes, role: 'owner' | 'member' = 'member') {
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, role }] }))
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/meldingen',
        name: 'reports',
        component: ReportsView,
        children: [
          { path: 'nieuw', name: 'report-new', component: ReportForm },
          { path: ':id', name: 'report', component: ReportConversation, props: true },
        ],
      },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').filter((b) => b.text() === text)

describe('ReportsView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetSessionForTests()
    document.body.innerHTML = ''
  })

  it('puts the open question on your own report on top', async () => {
    const waiting = makeReport({ title: 'Kies een kleur', status: 'vraag open' })
    const other = makeReport({ title: 'Andermans melding', status: 'vraag open', mine: false })
    const { wrapper } = await mountAt('/meldingen', { 'GET /api/reports': [200, { data: [other, waiting].map(summaryOf) }] })

    const groups = wrapper.findAll('section.group')
    expect(groups.map((group) => group.get('h2').text())).toEqual(['Wacht op jou (1)', 'Overige meldingen (1)'])
    expect(groups[0]?.text()).toContain('Kies een kleur')
    expect(wrapper.get('h1').text()).toContain('1 wacht op jou')
  })

  it('shows an empty state, and loads closed reports on request', async () => {
    const { calls, wrapper } = await mountAt('/meldingen', {
      'GET /api/reports': [200, { data: [] }],
      'GET /api/reports?status=closed': [200, { data: [] }],
    })
    expect(wrapper.text()).toContain('Geen open meldingen.')
    await button(wrapper, 'Afgesloten')[0]?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/reports?status=closed')
  })

  it('lets the reporter choose an option, which answers the question', async () => {
    const options = [makeOption('A'), makeOption('B')]
    const report = makeReport({ status: 'vraag open', attachments: options })
    const chosen = { ...report, status: 'akkoord' as const, comments: [{ id: '0193a1c2-7d4e-7f00-8c00-000000000001', kind: 'comment' as const, author: 'Compagnon', body: 'Ik kies optie B: Variant B.', created_at: '2026-12-08T12:00:00+00:00' }] }
    const { calls, wrapper } = await mountAt(`/meldingen/${report.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
      [`POST /api/reports/${report.id}/choice`]: [200, { data: chosen }],
    })

    expect(wrapper.text()).toContain('Er wacht een keuze op je')
    expect(wrapper.findAll('.option img').map((img) => img.attributes('src'))).toEqual(
      options.map((option) => `/api/reports/${report.id}/attachments/${option.id}`),
    )
    const choose = button(wrapper, 'Kies deze optie')
    expect(choose).toHaveLength(2)
    await choose[1]?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/reports/${report.id}/choice`)
    expect(button(wrapper, 'Kies deze optie')).toHaveLength(0)
    expect(wrapper.text()).toContain('Ik kies optie B: Variant B.')
    expect(wrapper.find('section.waiting').exists()).toBe(false)
  })

  it('shows no choice to another member and no owner actions', async () => {
    const report = makeReport({ status: 'vraag open', mine: false, attachments: [makeOption('A')] })
    const { wrapper } = await mountAt(`/meldingen/${report.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
    })
    expect(button(wrapper, 'Kies deze optie')).toHaveLength(0)
    expect(wrapper.text()).not.toContain('Als eigenaar')
  })

  it('renders text as text, never as HTML, and links only safe addresses', async () => {
    const report = makeReport({
      body: '<img src=x onerror="alert(1)">',
      attachments: [makeOption('A', { artifact_url: 'javascript:alert(1)' })],
      pr: { number: 7, url: 'javascript:alert(1)' },
    })
    const { wrapper } = await mountAt(`/meldingen/${report.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
    })
    expect(wrapper.get('.body').text()).toBe('<img src=x onerror="alert(1)">')
    expect(wrapper.find('img[onerror]').exists()).toBe(false)
    // Every link is an https address or a path in the app; no other scheme gets through.
    const hrefs = wrapper.findAll('a').map((link) => link.attributes('href') ?? '')
    expect(hrefs.filter((href) => !href.startsWith('https://') && !href.startsWith('/'))).toEqual([])
  })

  it('lets the owner reject with a reason, which takes it out of the open list', async () => {
    const report = makeReport({ mine: false })
    const rejected = { ...report, status: 'afgewezen' as const, rejection_reason: 'Dubbel' }
    const { calls, wrapper } = await mountAt(
      `/meldingen/${report.id}`,
      {
        'GET /api/reports': [200, { data: [summaryOf(report)] }],
        [`GET /api/reports/${report.id}`]: [200, { data: report }],
        [`POST /api/reports/${report.id}/status`]: [200, { data: rejected }],
      },
      'owner',
    )
    await button(wrapper, 'Afwijzen…')[0]?.trigger('click')
    await wrapper.get('#report-reason').setValue('Dubbel')
    await wrapper.get('.owner form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`POST /api/reports/${report.id}/status`)
    expect(wrapper.text()).toContain('Afgewezen: Dubbel')
    expect(wrapper.find('.row').exists()).toBe(false)
  })

  it('starts fresh when another report is opened', async () => {
    const first = makeReport({ mine: false })
    const second = makeReport({ title: 'Tweede', mine: false })
    const { router, wrapper } = await mountAt(
      `/meldingen/${first.id}`,
      {
        'GET /api/reports': [200, { data: [summaryOf(first), summaryOf(second)] }],
        [`GET /api/reports/${first.id}`]: [200, { data: first }],
        [`GET /api/reports/${second.id}`]: [200, { data: second }],
      },
      'owner',
    )
    await button(wrapper, 'Afwijzen…')[0]?.trigger('click')
    await wrapper.get('#report-reason').setValue('Dubbel')
    await router.push(`/meldingen/${second.id}`)
    await flushPromises()
    expect(wrapper.text()).toContain('Tweede')
    expect(wrapper.find('#report-reason').exists()).toBe(false)
  })

  it('files a new report and opens it', async () => {
    const created = makeReport({ title: 'Nieuwe knop' })
    const project = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa' }
    const { calls, router, wrapper } = await mountAt('/meldingen/nieuw', {
      'GET /api/reports': [200, { data: [] }],
      'GET /api/projects': [200, { data: [] }],
      'POST /api/reports': [201, { data: created }],
      [`GET /api/reports/${created.id}`]: [200, { data: created }],
    })
    expect(wrapper.text()).toContain('Nieuwe melding')
    // The project list is empty in this stub; pick by value so the required select is satisfied.
    const select = wrapper.get('#report-project').element as HTMLSelectElement
    select.add(new Option('PRJ-0003', project.id))
    await wrapper.get('#report-project').setValue(project.id)
    await wrapper.get('#report-title').setValue('Nieuwe knop')
    await wrapper.get('#report-body').setValue('Graag een knop.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/reports')
    expect(router.currentRoute.value.name).toBe('report')
    expect(wrapper.text()).toContain('Nieuwe knop')
  })
})
