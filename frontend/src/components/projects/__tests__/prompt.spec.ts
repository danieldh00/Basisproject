import { describe, expect, it } from 'vitest'

import type { Task, TaskSection } from '@/api/tasks'

import { buildProjectPrompt } from '../prompt'
import { makeProject } from './project-fixture'

function task(title: string, done: boolean, issue: number | null = null, sectionId: string | null = null): Task {
  return {
    id: '0193a1c2-7d4e-7f00-8a00-000000000300',
    section_id: sectionId,
    title,
    description: null,
    status: done ? 'done' : 'todo',
    done,
    done_at: done ? '2026-12-06T11:00:00Z' : null,
    position: 0,
    github_issue_number: issue,
    report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null,
    created_at: '2026-12-06T10:00:00Z',
    updated_at: '2026-12-06T10:00:00Z',
  }
}

describe('buildProjectPrompt', () => {
  it('lists context, open and done tasks with issue numbers, and the instruction', () => {
    const project = makeProject({
      code: 'PRJ-0001',
      name: 'Dashboard',
      description: 'Persoonlijk dashboard.',
      status: 'active',
      priority: 'high',
      progress: 50,
      progress_from_tasks: true,
      tasks_done: 1,
      tasks_doing: 0,
      tasks_total: 2,
    })
    const prompt = buildProjectPrompt(project, [task('API', true), task('Takenlijst\nper project', false, 14)])

    expect(prompt).toContain('# PRJ-0001: Dashboard')
    expect(prompt).toContain('- Status: Actief')
    expect(prompt).toContain('- Prioriteit: Hoog')
    expect(prompt).toContain('- Voortgang: 50% (1 van 2 taken afgerond)')
    expect(prompt).toContain('Persoonlijk dashboard.')
    expect(prompt).toContain('## Open taken (1)\n\n- [ ] Takenlijst per project (#14)')
    expect(prompt).toContain('## Afgeronde taken (1)\n\n- [x] API')
    expect(prompt).toContain('Geef daarna de volledige bijgewerkte takenlijst terug')
  })

  it('says when there is no description or there are no tasks', () => {
    const prompt = buildProjectPrompt(makeProject({ description: '  ', progress: 20 }), [])
    expect(prompt).toContain('(geen omschrijving)')
    expect(prompt).toContain('## Open taken (0)\n\n(geen)')
    expect(prompt).toContain('- Voortgang: 20%\n')
  })

  it('groups open tasks under a heading per section', () => {
    const woning: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000400', name: 'Woning', position: 0 }
    const schuur: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000401', name: 'Schuur', position: 1 }
    const prompt = buildProjectPrompt(
      makeProject(),
      [task('Los', false), task('Switch', false, null, woning.id), task('AP', true, null, schuur.id)],
      [woning, schuur],
    )
    expect(prompt).toContain('## Open taken (2)\n\n### Woning\n\n- [ ] Switch\n\n### Zonder sectie\n\n- [ ] Los')
    expect(prompt).not.toContain('### Schuur')
    expect(prompt).toContain('dezelfde `###`-kopjes per sectie')
  })

  it('marks tasks in progress or waiting and adds the description under an open task', () => {
    const prompt = buildProjectPrompt(makeProject(), [
      { ...task('Kabels', false), status: 'doing', description: 'Cat6\ntrekken' },
      { ...task('Offerte', false), status: 'waiting' },
    ])
    expect(prompt).toContain('- [ ] Kabels (bezig)\n  Cat6 trekken\n- [ ] Offerte (wacht)')
  })

  it('says the task list is missing instead of claiming there are no tasks', () => {
    const prompt = buildProjectPrompt(makeProject(), null)
    expect(prompt).toContain('takenlijst kon niet geladen worden')
    expect(prompt).not.toContain('## Open taken')
  })
})
