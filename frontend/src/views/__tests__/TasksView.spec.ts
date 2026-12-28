import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import ReportConversation from '@/components/reports/ReportConversation.vue'
import ReportForm from '@/components/reports/ReportForm.vue'
import { makeOption, makeReport, summaryOf } from '@/components/reports/__tests__/report-fixture'
import { refreshSession, resetSessionForTests } from '@/session'

import TasksView from '../TasksView.vue'

async function mountAt(path: string, routes: Routes, role: 'owner' | 'member' = 'member') {
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, role }] }))
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/taken',
        name: 'reports',
        component: TasksView,
        children: [
          { path: 'nieuw', name: 'report-new', component: ReportForm },
          { path: ':id', name: 'report', component: ReportConversation, props: true },
        ],
      },
      // The opened card on a project's board (ADR 0033), here without the board around it.
      {
        path: '/projecten/:id/melding/:reportId',
        name: 'project-report',
        component: ReportConversation,
        props: (route) => ({ id: String(route.params.reportId) }),
      },
      { path: '/projecten/:id', name: 'project', component: { template: '<p>bord</p>' } },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').filter((b) => b.text() === text)

describe('TasksView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetSessionForTests()
    document.body.innerHTML = ''
  })

  it('puts the open question on your own report on top, says for whom it waits and links to the card', async () => {
    const waiting = makeReport({ title: 'Kies een kleur', status: 'vraag open', waiting_on: 'you' })
    const other = makeReport({ title: 'Andermans melding', status: 'vraag open', mine: false, waiting_on: 'reporter', reporter: 'Compagnon' })
    const { wrapper } = await mountAt('/taken', { 'GET /api/reports': [200, { data: [other, waiting].map(summaryOf) }] })

    const groups = wrapper.findAll('section.group')
    expect(groups.map((group) => group.get('h2').text())).toEqual(['Wacht op jou (1)', 'Wacht op anderen (1)'])
    expect(groups[0]?.text()).toContain('Kies een kleur')
    expect(groups[0]?.get('.waiting-on').text()).toBe('Wacht op jou')
    expect(groups[1]?.get('.waiting-on').text()).toBe('Wacht op Compagnon')
    expect(wrapper.get('h1').text()).toContain('1 wacht op jou')
    expect(groups[0]?.get('a').attributes('href')).toBe(`/projecten/${waiting.project_id}/melding/${waiting.id}`)
  })

  it('groups the other tasks per status and lights up only what waits for you', async () => {
    const all = [
      makeReport({ title: 'Kies een kleur', status: 'vraag open', waiting_on: 'you' }),
      makeReport({ title: 'Nog te doen', status: 'akkoord' }),
      makeReport({ title: 'Wordt gebouwd', status: 'in bouw' }),
      makeReport({ title: 'Staat in een PR', status: 'PR open' }),
    ]
    const { wrapper } = await mountAt('/taken', { 'GET /api/reports': [200, { data: all.map(summaryOf) }] })

    expect(wrapper.findAll('section.group h2').map((title) => title.text())).toEqual(['Wacht op jou (1)', 'Te doen (1)', 'Bezig (2)'])
    expect(wrapper.findAll('.row.lit .title').map((title) => title.text())).toEqual(['Kies een kleur'])
  })

  it('shows the open question on top, with the asker and an answer box for the reporter', async () => {
    const report = makeReport({
      status: 'vraag open',
      waiting_on: 'you',
      open_question: { body: 'Welke knop bedoel je?', asked_by: 'Daniël', asked_by_role: 'owner', via: 'mcp', asked_at: '2026-12-08T11:00:00+00:00', owner_answers: false },
      comments: [
        { id: '0193a1c2-7d4e-7f00-8c00-000000000011', kind: 'comment', author: 'Daniël', author_role: 'owner', via: 'mcp', body: 'Welke knop bedoel je?', mentions: [], created_at: '2026-12-08T11:00:00+00:00' },
        { id: '0193a1c2-7d4e-7f00-8c00-000000000012', kind: 'status', author: 'Daniël', author_role: 'owner', via: 'mcp', body: 'Status: akkoord → vraag open.', mentions: [], created_at: '2026-12-08T11:00:01+00:00' },
      ],
    })
    const answered = { ...report, status: 'akkoord' as const, waiting_on: null, open_question: null }
    const { calls, wrapper } = await mountAt(`/taken/${report.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
      [`POST /api/reports/${report.id}/comments`]: [200, { data: answered }],
    })

    const block = wrapper.get('.open-question')
    expect(block.get('h3').text()).toBe('Open vraag aan jou')
    expect(block.text()).toContain('Gesteld door Daniël (via Claude)')
    expect(block.text()).toContain('Welke knop bedoel je?')
    // The block comes before the report itself and the conversation.
    expect(wrapper.html().indexOf('open-question')).toBeLessThan(wrapper.html().indexOf('aria-label="Gesprek"'))
    expect(wrapper.get('.timeline .via').text()).toBe('via Claude')
    // One answer box: the general reply box is hidden while the reporter answers above.
    expect(wrapper.find('#report-reply').exists()).toBe(false)

    await wrapper.get('#open-question-answer').setValue('De opslaanknop.')
    await wrapper.get('.open-question form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`POST /api/reports/${report.id}/comments`)
    expect(wrapper.find('.open-question').exists()).toBe(false)
    expect(wrapper.find('#report-reply').exists()).toBe(true)
  })

  it('tells everyone else that the question waits for the reporter', async () => {
    const report = makeReport({
      status: 'vraag open',
      mine: false,
      waiting_on: 'reporter',
      reporter: 'Compagnon',
      open_question: { body: 'Welke knop?', asked_by: 'AquaTech-bouwer', asked_by_role: 'builder', via: 'mcp', asked_at: '2026-12-08T11:00:00+00:00', owner_answers: true },
    })
    const { wrapper } = await mountAt(
      `/taken/${report.id}`,
      { 'GET /api/reports': [200, { data: [summaryOf(report)] }], [`GET /api/reports/${report.id}`]: [200, { data: report }] },
      'owner',
    )
    const block = wrapper.get('.open-question')
    expect(block.get('h3').text()).toBe('Open vraag aan Compagnon')
    expect(block.text()).toContain('AquaTech-bouwer (bouwaccount (Claude))')
    expect(block.text()).toContain('Wacht op antwoord van Compagnon.')
    expect(block.text()).toContain('Of beslis zelf')
    expect(block.find('textarea').exists()).toBe(false)
    expect(wrapper.get('#report-reply-hint').text()).toContain('beantwoordt de open vraag')
  })

  it('keeps a question the owner asked open for the reporter only', async () => {
    const report = makeReport({
      status: 'vraag open',
      mine: false,
      waiting_on: 'reporter',
      reporter: 'Compagnon',
      open_question: { body: 'Welke knop?', asked_by: 'Daniël', asked_by_role: 'owner', via: 'dashboard', asked_at: '2026-12-08T11:00:00+00:00', owner_answers: false },
    })
    const { wrapper } = await mountAt(
      `/taken/${report.id}`,
      { 'GET /api/reports': [200, { data: [summaryOf(report)] }], [`GET /api/reports/${report.id}`]: [200, { data: report }] },
      'owner',
    )
    expect(wrapper.get('.open-question').text()).not.toContain('Of beslis zelf')
    expect(wrapper.find('#report-reply-hint').exists()).toBe(false)
  })

  it('shows an empty state, and loads closed tasks on the Klaar chip', async () => {
    const { calls, wrapper } = await mountAt('/taken', {
      'GET /api/reports': [200, { data: [] }],
      'GET /api/reports?status=closed': [200, { data: [] }],
    })
    expect(wrapper.text()).toContain('Geen open taken.')
    await button(wrapper, 'Klaar')[0]?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/reports?status=closed')
  })

  it('lets the reporter choose an option, which answers the question', async () => {
    const options = [makeOption('A'), makeOption('B')]
    const question = { body: null, asked_by: 'Bouwer', asked_by_role: 'builder' as const, via: 'mcp' as const, asked_at: '2026-12-08T11:00:00+00:00', owner_answers: true }
    const report = makeReport({ status: 'vraag open', waiting_on: 'you', open_question: question, attachments: options })
    const chosen = { ...report, status: 'akkoord' as const, waiting_on: null, open_question: null, comments: [{ id: '0193a1c2-7d4e-7f00-8c00-000000000001', kind: 'comment' as const, author: 'Compagnon', author_role: 'member' as const, via: 'dashboard' as const, body: 'Ik kies optie B: Variant B.', created_at: '2026-12-08T12:00:00+00:00' }] }
    const { calls, wrapper } = await mountAt(`/taken/${report.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
      [`POST /api/reports/${report.id}/choice`]: [200, { data: chosen }],
    })

    expect(wrapper.get('.open-question').text()).toContain('Kies een van de opties hieronder.')
    expect(wrapper.findAll('.option .thumb img').map((img) => img.attributes('src'))).toEqual(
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
    const report = makeReport({ status: 'vraag open', mine: false, waiting_on: 'reporter', attachments: [makeOption('A')] })
    const { wrapper } = await mountAt(`/taken/${report.id}`, {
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
    const { wrapper } = await mountAt(`/taken/${report.id}`, {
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
      `/taken/${report.id}`,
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

  it('keeps the conversation when only the hash of the address changes, as "Antwoord geven" does (B-023)', async () => {
    const report = makeReport({ mine: false })
    const { calls, router, wrapper } = await mountAt(
      `/taken/${report.id}`,
      { 'GET /api/reports': [200, { data: [summaryOf(report)] }], [`GET /api/reports/${report.id}`]: [200, { data: report }] },
      'owner',
    )
    await wrapper.get('#report-reply').setValue('Half getypt')
    await router.push(`/taken/${report.id}#report-reply`)
    await flushPromises()
    expect(calls.filter((call) => call === `GET /api/reports/${report.id}`)).toHaveLength(1)
    expect((wrapper.get('#report-reply').element as HTMLTextAreaElement).value).toBe('Half getypt')
  })

  it('starts fresh when another report is opened', async () => {
    const first = makeReport({ mine: false })
    const second = makeReport({ title: 'Tweede', mine: false })
    const { router, wrapper } = await mountAt(
      `/taken/${first.id}`,
      {
        'GET /api/reports': [200, { data: [summaryOf(first), summaryOf(second)] }],
        [`GET /api/reports/${first.id}`]: [200, { data: first }],
        [`GET /api/reports/${second.id}`]: [200, { data: second }],
      },
      'owner',
    )
    await button(wrapper, 'Afwijzen…')[0]?.trigger('click')
    await wrapper.get('#report-reason').setValue('Dubbel')
    await router.push(`/taken/${second.id}`)
    await flushPromises()
    expect(wrapper.text()).toContain('Tweede')
    expect(wrapper.find('#report-reason').exists()).toBe(false)
  })

  it('files a new report and opens its card', async () => {
    const created = makeReport({ title: 'Nieuwe knop' })
    const project = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa' }
    const { calls, router, wrapper } = await mountAt('/taken/nieuw', {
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
    expect(router.currentRoute.value.name).toBe('project-report')
    expect(router.currentRoute.value.params.reportId).toBe(created.id)
  })
  it('lets the reporter paste a screenshot with a description, and shows the description as caption', async () => {
    URL.createObjectURL = vi.fn(() => 'blob:voorbeeld')
    URL.revokeObjectURL = vi.fn()
    const report = makeReport()
    const shot = { ...makeOption('A'), kind: 'screenshot' as const, label: null, title: 'Foutmelding na opslaan' }
    const withShot = { ...report, attachments: [shot] }
    const { calls, wrapper } = await mountAt(`/taken/${report.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(report)] }],
      [`GET /api/reports/${report.id}`]: [200, { data: report }],
      [`POST /api/reports/${report.id}/attachments`]: [201, { data: withShot }],
    })

    expect(wrapper.get('.add-shot').text()).toContain('Nog 5 mogelijk')
    const pasted = new File([new Uint8Array([137, 80, 78, 71])], 'image.png', { type: 'image/png' })
    const paste = new Event('paste', { cancelable: true })
    Object.defineProperty(paste, 'clipboardData', { value: { items: [{ kind: 'file', type: 'image/png', getAsFile: () => pasted }] } })
    window.dispatchEvent(paste)
    await flushPromises()
    expect(paste.defaultPrevented).toBe(true)
    expect(wrapper.get('.add-shot .preview').attributes('src')).toBe('blob:voorbeeld')

    await wrapper.get('#add-shot-description').setValue('Foutmelding na opslaan')
    await wrapper.get('.add-shot').trigger('submit')
    // FileReader answers on a later tick than a promise.
    await vi.waitFor(() => {
      expect(calls).toContain(`POST /api/reports/${report.id}/attachments`)
    })
    await flushPromises()

    expect(wrapper.get('.shots .caption').text()).toBe('Foutmelding na opslaan')
    expect(wrapper.get('.shots img').attributes('alt')).toBe('Schermafbeelding 1: Foutmelding na opslaan')
    expect(wrapper.get('.add-shot').text()).toContain('Nog 4 mogelijk')
  })

  it('offers no screenshot upload on a closed report or a report of someone else', async () => {
    const closed = makeReport({ status: 'klaar', version: '1.2.0' })
    const { wrapper } = await mountAt(`/taken/${closed.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(closed)] }],
      [`GET /api/reports/${closed.id}`]: [200, { data: closed }],
    })
    expect(wrapper.find('.add-shot').exists()).toBe(false)

    const other = makeReport({ mine: false })
    const second = await mountAt(`/taken/${other.id}`, {
      'GET /api/reports': [200, { data: [summaryOf(other)] }],
      [`GET /api/reports/${other.id}`]: [200, { data: other }],
    })
    expect(second.wrapper.find('.add-shot').exists()).toBe(false)
  })
})
