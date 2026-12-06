import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { createTask, deleteTask, listTasks, updateTask, type Task } from '../tasks'

const projectId = '0193a1c2-7d4e-7f00-8a00-000000000010'
const task: Task = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000020',
  title: 'Back-up testen',
  done: false,
  done_at: null,
  position: 0,
  github_issue_number: 12,
  created_at: '2026-12-06T10:00:00Z',
  updated_at: '2026-12-06T10:00:00Z',
}
const base = `/api/projects/${projectId}/tasks`

describe('tasks api', () => {
  it('lists, creates, updates and deletes tasks of a project', async () => {
    const done = { ...task, done: true, done_at: '2026-12-06T11:00:00Z' }
    const client = fakeApi({
      [`GET ${base}`]: [200, { data: [task] }],
      [`POST ${base}`]: [201, { data: task }],
      [`PATCH ${base}/${task.id}`]: [200, { data: done }],
      [`DELETE ${base}/${task.id}`]: [204],
    })
    await expect(listTasks(projectId, client)).resolves.toEqual([task])
    await expect(createTask(projectId, 'Back-up testen', client)).resolves.toEqual(task)
    await expect(updateTask(projectId, task.id, { done: true }, client)).resolves.toEqual(done)
    await expect(deleteTask(projectId, task.id, client)).resolves.toBeUndefined()
  })

  it.each([
    ['an empty title', { title: '' }],
    ['issue number zero', { github_issue_number: 0 }],
    ['a missing done flag', { done: undefined }],
  ])('rejects an answer with %s', async (_label, change) => {
    const client = fakeApi({ [`GET ${base}`]: [200, { data: [{ ...task, ...change }] }] })
    await expect(listTasks(projectId, client)).rejects.toBeInstanceOf(ApiContractError)
  })
})
