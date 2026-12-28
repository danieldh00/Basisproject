import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import ReportComposer from '@/components/reports/ReportComposer.vue'
import ReportForm from '@/components/reports/ReportForm.vue'
import { forgetUser, refreshSession, resetSessionForTests, signOut } from '@/session'

import { forgetKeptDrafts } from '../useKeptDraft'

const project = {
  id: '0193a1c2-7d4e-7f00-8b00-000000000001', code: 'PRJ-0001', name: 'Dashboard', description: null, status: 'active', status_auto: false,
  priority: 'normal', progress: 10, manual_progress: 10, progress_from_tasks: false, tasks_done: 0, tasks_doing: 0, tasks_total: 0,
  github_repo: null, github_synced_at: null, github_sync_attempted_at: null, github_sync_error: null, tags: [],
  archived_at: null, created_at: '2026-12-01T10:00:00Z', updated_at: '2026-12-01T10:00:00Z',
}
const other = { ...owner, id: '0193a1c2-7d4e-7f00-8a00-0000000000ff' }

async function signIn(user: typeof owner): Promise<void> {
  await refreshSession(fakeApi({ 'GET /api/me': [200, user] }))
}
const composer = (reportId = 'r1') => mount(ReportComposer, { props: { reportId, answersQuestion: false, people: [] } })
const text = (wrapper: ReturnType<typeof composer>) => wrapper.get('textarea').element.value

describe('text on the screen when the session expires', () => {
  beforeEach(async () => {
    sessionStorage.clear()
    resetSessionForTests()
    await signIn(owner)
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    resetSessionForTests()
  })

  async function typeAndExpire(): Promise<void> {
    const wrapper = composer()
    await wrapper.get('textarea').setValue('Een lange reactie')
    forgetUser()
    wrapper.unmount()
  }

  it('comes back once, for the same report', async () => {
    await typeAndExpire()
    await signIn(owner)
    expect(text(composer('r2'))).toBe('')
    expect(text(composer())).toBe('Een lange reactie')
    expect(text(composer())).toBe('')
  })

  it('is not shown to somebody else, and goes when they sign in', async () => {
    await typeAndExpire()
    await signIn(other)
    expect(text(composer())).toBe('')
    forgetKeptDrafts(other.id)
    await signIn(owner)
    expect(text(composer())).toBe('')
  })

  it('is not kept when someone leaves the form or signs out', async () => {
    const left = composer()
    await left.get('textarea').setValue('Toch niet')
    left.unmount()
    const signedOut = composer()
    await signedOut.get('textarea').setValue('Ook niet')
    await signOut(fakeApi({ 'POST /api/auth/logout': [204] }))
    signedOut.unmount()
    expect(sessionStorage).toHaveLength(0)
  })

  it('fills the new report again and asks for the screenshots', async () => {
    stubFetch({ 'GET /api/projects': [200, { data: [project] }] })
    const first = mount(ReportForm, { global: { stubs: ['RouterLink'] } })
    await flushPromises()
    await first.get('#report-title').setValue('Knop doet niets')
    await first.get('#report-priority').setValue('high')
    const image = new File(['x'], 'scherm.png', { type: 'image/png' })
    Object.defineProperty(first.get('#report-screenshots').element, 'files', { value: [image] })
    await first.get('#report-screenshots').trigger('change')
    forgetUser()
    first.unmount()

    await signIn(owner)
    const again = mount(ReportForm, { global: { stubs: ['RouterLink'] } })
    await flushPromises()
    expect(again.get<HTMLInputElement>('#report-title').element.value).toBe('Knop doet niets')
    expect(again.get<HTMLSelectElement>('#report-priority').element.value).toBe('high')
    expect(again.get('[role="status"]').text()).toMatch(/Je tekst van voor het uitloggen staat er weer\.\s*Kies de schermafbeeldingen opnieuw\./)
  })
})
