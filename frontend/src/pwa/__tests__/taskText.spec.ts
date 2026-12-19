import { describe, expect, it } from 'vitest'

import { taskSections, taskSummary } from '../taskText'

describe('taskText', () => {
  it('splits a description at headings', () => {
    expect(taskSections('## Where\nA > B\n## Done when\nIt works')).toEqual([
      { heading: 'Where', body: 'A > B' },
      { heading: 'Done when', body: 'It works' },
    ])
  })

  it('keeps text before the first heading', () => {
    expect(taskSections('Intro\n## Where\nX')).toEqual([
      { heading: null, body: 'Intro' },
      { heading: 'Where', body: 'X' },
    ])
  })

  it('returns nothing for no description', () => {
    expect(taskSections(null)).toEqual([])
    expect(taskSummary(null)).toBe('')
  })

  it('makes a plain one-line summary without heading marks', () => {
    const summary = taskSummary('## Where\nArtikelen\n## Current situation\n**Units** shown as chips')
    expect(summary).toBe('Artikelen Units shown as chips')
    expect(summary).not.toContain('#')
  })

  it('cuts long text at a word boundary', () => {
    const summary = taskSummary('word '.repeat(100), 40)
    expect(summary.length).toBeLessThanOrEqual(41)
    expect(summary.endsWith('…')).toBe(true)
  })
})
