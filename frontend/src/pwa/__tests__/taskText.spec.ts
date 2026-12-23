import { describe, expect, it } from 'vitest'

import { taskDetails, taskSections, taskStatusToShow, taskSummary } from '../taskText'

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

  it('shows a status only when it says more than the column', () => {
    expect(taskStatusToShow('te testen')).toBe('te testen')
    expect(taskStatusToShow('PR open')).toBe('PR open')
    expect(taskStatusToShow('afgewezen')).toBe('afgewezen')
    expect(taskStatusToShow('akkoord')).toBeNull()
    expect(taskStatusToShow('klaar')).toBeNull()
    expect(taskStatusToShow(null)).toBeNull()
  })

  it('lists code, section, issue, PR and replies, without repeating the code of the title', () => {
    const task = { title: 'Lamp', github_issue_number: 14, pr_number: 48, comment_count: 1 }
    expect(taskDetails(task, 'TAK-0002', 'Woning')).toEqual(['TAK-0002', 'Woning', '#14', 'PR #48', '1 reactie'])
    expect(taskDetails({ title: 'TAK-0002 · Lamp', github_issue_number: null, pr_number: null, comment_count: 0 }, 'TAK-0002', null)).toEqual([])
  })
})
