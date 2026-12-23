import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ReportComposer from '../ReportComposer.vue'
import { makeReport } from './report-fixture'

const report = makeReport()
const route = `POST /api/reports/${report.id}/comments`

function composer(answersQuestion = false) {
  return mount(ReportComposer, { props: { reportId: report.id, answersQuestion, people: [] } })
}

describe('ReportComposer', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('sends the reply, empties the box and hands over the new report', async () => {
    const calls = stubFetch({ [route]: [201, { data: report }] })
    const wrapper = composer()
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()

    await wrapper.get('textarea').setValue('  Optie 2 graag.  ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toEqual([route])
    expect(wrapper.emitted('changed')?.[0]).toEqual([report])
    expect(wrapper.get('textarea').element.value).toBe('')
  })

  it('sends nothing for blanks only', async () => {
    const calls = stubFetch({})
    const wrapper = composer()
    await wrapper.get('textarea').setValue('   ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toEqual([])
  })

  it('keeps the text and says why when the server refuses it', async () => {
    stubFetch({ [route]: [422, { message: 'Ongeldig', errors: { body: ['De reactie is te lang.'] } }] })
    const wrapper = composer(true)
    expect(wrapper.text()).toContain('beantwoordt de open vraag')
    await wrapper.get('textarea').setValue('Tekst')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('De reactie is te lang.')
    expect(wrapper.get('textarea').element.value).toBe('Tekst')
    expect(wrapper.emitted('changed')).toBeUndefined()
  })
})
