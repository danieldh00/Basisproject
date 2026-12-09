import { describe, expect, it } from 'vitest'

import type { Task } from '@/api/tasks'

import { buildProjectPrompt } from '../prompt'
import { makeProject } from './project-fixture'

function task(title: string, done: boolean, issue: number | null = null): Task {
  return {
    id: '0193a1c2-7d4e-7f00-8a00-000000000300',
    title,
    done,
    done_at: done ? '2026-12-06T11:00:00Z' : null,
    position: 0,
    github_issue_number: issue,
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

  it('says the task list is missing instead of claiming there are no tasks', () => {
    const prompt = buildProjectPrompt(makeProject(), null)
    expect(prompt).toContain('takenlijst kon niet geladen worden')
    expect(prompt).not.toContain('## Open taken')
  })
})
