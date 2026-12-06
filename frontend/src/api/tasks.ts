import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the tasks of a project (P1b, ADR 0016). Every answer is validated against the backend contract.
 */
const utcTimestamp = z.iso.datetime()

export const taskSchema = z.object({
  id: z.uuid(),
  title: z.string().min(1).max(500),
  done: z.boolean(),
  done_at: utcTimestamp.nullable(),
  position: z.number().int().min(0),
  github_issue_number: z.number().int().positive().nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})

export type Task = z.infer<typeof taskSchema>

export interface TaskUpdate {
  title?: string
  done?: boolean
  position?: number
}

const oneSchema = z.object({ data: taskSchema }).transform((answer) => answer.data)
const listSchema = z.object({ data: z.array(taskSchema) }).transform((answer) => answer.data)

function base(projectId: string): string {
  return `/api/projects/${encodeURIComponent(projectId)}/tasks`
}

export function listTasks(projectId: string, client: ApiClient = api): Promise<Task[]> {
  return client.request(base(projectId), { schema: listSchema })
}

export function createTask(projectId: string, title: string, client: ApiClient = api): Promise<Task> {
  return client.request(base(projectId), { method: 'POST', body: { title }, schema: oneSchema })
}

export function updateTask(projectId: string, taskId: string, input: TaskUpdate, client: ApiClient = api): Promise<Task> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}`, { method: 'PATCH', body: input, schema: oneSchema })
}

export function deleteTask(projectId: string, taskId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}`, { method: 'DELETE' })
}
