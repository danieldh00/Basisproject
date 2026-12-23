import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { ReportComment } from '@/api/reports'

import ReportFacts from '../ReportFacts.vue'
import ReportTimeline from '../ReportTimeline.vue'
import { makeReport } from './report-fixture'

let counter = 0

function line(kind: ReportComment['kind'], body: string): ReportComment {
  counter += 1
  return {
    id: `0193a1c2-7d4e-7f00-8e00-${String(counter).padStart(12, '0')}`,
    kind,
    author: 'Melder',
    author_role: 'member',
    via: null,
    body,
    mentions: [],
    created_at: '2026-12-08T10:00:00+00:00',
  }
}

describe('ReportTimeline', () => {
  it('merges consecutive edit lines into one counted line', () => {
    const wrapper = mount(ReportTimeline, {
      props: { comments: [line('status', 'Melding aangepast: titel.'), line('status', 'Melding aangepast: beschrijving.'), line('status', 'Melding aangepast: beschrijving.')] },
    })
    const lines = wrapper.findAll('.status-line')
    expect(lines).toHaveLength(1)
    expect(lines[0]?.text()).toContain('Melding 3× aangepast.')
  })

  it('keeps a single edit and edits separated by a reply apart', () => {
    const single = mount(ReportTimeline, { props: { comments: [line('status', 'Melding aangepast: titel.')] } })
    expect(single.find('.status-line').text()).toContain('Melding aangepast: titel.')

    const split = mount(ReportTimeline, {
      props: { comments: [line('status', 'Melding aangepast: titel.'), line('comment', 'Ok'), line('status', 'Melding aangepast: titel.')] },
    })
    expect(split.findAll('.status-line')).toHaveLength(2)
    expect(split.text()).not.toContain('2× aangepast')
  })
})

describe('ReportFacts description', () => {
  it('is open without a conversation or open question', () => {
    const wrapper = mount(ReportFacts, { props: { report: makeReport() } })
    expect(wrapper.find('details').attributes('open')).toBeDefined()
  })

  it('is closed once a conversation exists', () => {
    const wrapper = mount(ReportFacts, { props: { report: makeReport({ comments: [line('comment', 'Hoi')] }) } })
    expect(wrapper.find('details').attributes('open')).toBeUndefined()
  })
})
