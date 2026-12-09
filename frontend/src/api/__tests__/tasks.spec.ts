import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import {
  addTaskComment,
  createSection,
  createTask,
  deleteSection,
  deleteTask,
  listTaskComments,
  listTasks,
  moveTask,
  sectionsFromPrefixes,
  updateSection,
  updateTask,
  type Task,
  type TaskSection,
} from '../tasks'

const projectId = '0193a1c2-7d4e-7f00-8a00-000000000010'
const task: Task = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000020',
  section_id: null,
  title: 'Back-up testen',
  description: null,
  status: 'todo',
  done: false,
  done_at: null,
  position: 0,
  github_issue_number: 12,
  report_id: null, pr_number: null, pr_url: null, comment_count: 0, archived_at: null,
  created_at: '2026-12-06T10:00:00Z',
  updated_at: '2026-12-06T10:00:00Z',
}
const base = `/api/projects/${projectId}/tasks`
const sectionBase = `/api/projects/${projectId}/task-sections`
const section: TaskSection = { id: '0193a1c2-7d4e-7f00-8a00-000000000030', name: 'Woning', position: 0 }

describe('tasks api', () => {
  it('lists, creates, updates and deletes tasks of a project', async () => {
    const done = { ...task, status: 'done' as const, done: true, done_at: '2026-12-06T11:00:00Z' }
    const client = fakeApi({
      [`GET ${base}`]: [200, { data: [task], sections: [section], reports: {} }],
      [`POST ${base}`]: [201, { data: task }],
      [`PATCH ${base}/${task.id}`]: [200, { data: done }],
      [`DELETE ${base}/${task.id}`]: [204],
    })
    await expect(listTasks(projectId, client)).resolves.toEqual({ tasks: [task], sections: [section], reports: {} })
    await expect(createTask(projectId, { title: 'Back-up testen' }, client)).resolves.toEqual(task)
    await expect(updateTask(projectId, task.id, { done: true }, client)).resolves.toEqual(done)
    await expect(deleteTask(projectId, task.id, client)).resolves.toBeUndefined()
  })

  it('manages sections and moves tasks', async () => {
    const moved = { ...task, section_id: section.id }
    const client = fakeApi({
      [`POST ${sectionBase}`]: [201, { data: section }],
      [`PATCH ${sectionBase}/${section.id}`]: [200, { data: { ...section, name: 'Huis' } }],
      [`DELETE ${sectionBase}/${section.id}`]: [204],
      [`POST ${base}/${task.id}/move`]: [200, { data: moved }],
      [`POST ${base}/sections-from-prefixes`]: [200, { data: { tasks: 3, sections: 2 } }],
    })
    await expect(createSection(projectId, 'Woning', client)).resolves.toEqual(section)
    await expect(updateSection(projectId, section.id, { name: 'Huis' }, client)).resolves.toMatchObject({ name: 'Huis' })
    await expect(moveTask(projectId, task.id, section.id, null, client)).resolves.toEqual(moved)
    await expect(sectionsFromPrefixes(projectId, client)).resolves.toEqual({ tasks: 3, sections: 2 })
    await expect(deleteSection(projectId, section.id, client)).resolves.toBeUndefined()
  })

  it('rejects a list without sections', async () => {
    const client = fakeApi({ [`GET ${base}`]: [200, { data: [task] }] })
    await expect(listTasks(projectId, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it.each([
    ['an empty title', { title: '' }],
    ['issue number zero', { github_issue_number: 0 }],
    ['a missing done flag', { done: undefined }],
  ])('rejects an answer with %s', async (_label, change) => {
    const client = fakeApi({ [`GET ${base}`]: [200, { data: [{ ...task, ...change }], sections: [], reports: {} }] })
    await expect(listTasks(projectId, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reads and adds the comments of a task', async () => {
    const comments = `${base}/${task.id}/comments`
    const comment = { id: '0193a1c2-7d4e-7f00-8a00-000000000030', author: null, via: 'mcp', body: 'Vraag?', created_at: '2026-12-09T09:00:00Z' }
    const client = fakeApi({
      [`GET ${comments}`]: [200, { data: [comment] }],
      [`POST ${comments}`]: [201, { data: { ...comment, via: 'dashboard', body: 'Antwoord' } }],
    })
    expect(await listTaskComments(projectId, task.id, client)).toEqual([comment])
    expect((await addTaskComment(projectId, task.id, 'Antwoord', client)).via).toBe('dashboard')
  })

  it('rejects a comment from an unknown source', async () => {
    const comments = `${base}/${task.id}/comments`
    const comment = { id: '0193a1c2-7d4e-7f00-8a00-000000000030', author: 'X', via: 'mail', body: 'Vraag?', created_at: '2026-12-09T09:00:00Z' }
    const client = fakeApi({ [`GET ${comments}`]: [200, { data: [comment] }] })
    await expect(listTaskComments(projectId, task.id, client)).rejects.toBeInstanceOf(ApiContractError)
  })
})
