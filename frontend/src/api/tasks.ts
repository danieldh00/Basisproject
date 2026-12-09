import { z } from 'zod'

import { api, type ApiClient } from './http'
import { reportStatusSchema, waitingOnSchema } from './reports'

/**
 * Client for the tasks of a project (P1b, ADR 0016). Every answer is validated against the backend contract.
 */
const utcTimestamp = z.iso.datetime()

/** Status on the task board (ADR 0031), independent of the project status. */
export const taskStatuses = ['todo', 'doing', 'waiting', 'done'] as const
export type TaskStatus = (typeof taskStatuses)[number]

export const taskStatusLabels: Record<TaskStatus, string> = {
  todo: 'Te doen',
  doing: 'Bezig',
  waiting: 'Wacht',
  done: 'Klaar',
}

export const taskSchema = z.object({
  id: z.uuid(),
  section_id: z.uuid().nullable(),
  title: z.string().min(1).max(500),
  description: z.string().max(5000).nullable(),
  status: z.enum(taskStatuses),
  done: z.boolean(),
  done_at: utcTimestamp.nullable(),
  position: z.number().int().min(0),
  github_issue_number: z.number().int().positive().nullable(),
  /** The report this card shows (ADR 0033); its status follows the report. */
  report_id: z.uuid().nullable(),
  /** The pull request that builds this task (ADR 0037). */
  pr_number: z.number().int().positive().nullable(),
  pr_url: z.url().nullable(),
  comment_count: z.number().int().min(0),
  /** Off the board (ADR 0039): archived by hand or a day after it was done. */
  archived_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})

export type Task = z.infer<typeof taskSchema>

/** One line in the conversation of a task (ADR 0037): a builder's question or progress, the owner's answer. */
export const taskCommentSchema = z.object({
  id: z.uuid(),
  author: z.string().nullable(),
  via: z.enum(['mcp', 'dashboard']),
  body: z.string().min(1).max(5000),
  created_at: utcTimestamp,
})

export type TaskComment = z.infer<typeof taskCommentSchema>

/** A named group in the task list (ADR 0031), such as "Woning". */
export const taskSectionSchema = z.object({
  id: z.uuid(),
  name: z.string().min(1).max(100),
  position: z.number().int().min(0),
})

export type TaskSection = z.infer<typeof taskSectionSchema>

/** What the card of a report shows (ADR 0033): code, report status and who has to act on an open question. */
export const reportCardSchema = z.object({
  id: z.uuid(),
  code: z.string().regex(/^TAK-\d{4,}$/),
  status: reportStatusSchema,
  waiting_on: waitingOnSchema,
  reporter: z.string().nullable(),
  mine: z.boolean(),
})

export type ReportCard = z.infer<typeof reportCardSchema>

export interface TaskList {
  tasks: Task[]
  sections: TaskSection[]
  /** Card details per report id. */
  reports: Record<string, ReportCard>
}

export interface TaskUpdate {
  title?: string
  description?: string | null
  done?: boolean
  status?: TaskStatus
  position?: number
}

export interface NewTask {
  title: string
  sectionId?: string | null
  description?: string | null
  status?: TaskStatus
}

const oneSchema = z.object({ data: taskSchema }).transform((answer) => answer.data)
const listSchema = z
  .object({ data: z.array(taskSchema), sections: z.array(taskSectionSchema), reports: z.record(z.uuid(), reportCardSchema) })
  .transform((answer): TaskList => ({ tasks: answer.data, sections: answer.sections, reports: answer.reports }))
const archiveListSchema = z.object({ data: z.array(taskSchema) }).transform((answer) => answer.data)
const archivedCountSchema = z.object({ data: z.object({ archived: z.number().int().min(0) }) }).transform((answer) => answer.data.archived)
const commentListSchema = z.object({ data: z.array(taskCommentSchema) }).transform((answer) => answer.data)
const commentSchema = z.object({ data: taskCommentSchema }).transform((answer) => answer.data)
const sectionSchema = z.object({ data: taskSectionSchema }).transform((answer) => answer.data)
const conversionSchema = z
  .object({ data: z.object({ tasks: z.number().int().min(0), sections: z.number().int().min(0) }) })
  .transform((answer) => answer.data)

function base(projectId: string): string {
  return `/api/projects/${encodeURIComponent(projectId)}/tasks`
}

function sectionBase(projectId: string): string {
  return `/api/projects/${encodeURIComponent(projectId)}/task-sections`
}

export function listTasks(projectId: string, client: ApiClient = api): Promise<TaskList> {
  return client.request(base(projectId), { schema: listSchema })
}

/** The conversation of a task, oldest first (the newest 100). */
export function listTaskComments(projectId: string, taskId: string, client: ApiClient = api): Promise<TaskComment[]> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}/comments`, { schema: commentListSchema })
}

/** Adds the owner's reply to the conversation of a task. */
export function addTaskComment(projectId: string, taskId: string, body: string, client: ApiClient = api): Promise<TaskComment> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}/comments`, {
    method: 'POST',
    body: { body },
    schema: commentSchema,
  })
}

/** Adds a task at the end of the list, or at the end of a section, optionally with a status and a body. */
export function createTask(projectId: string, task: NewTask, client: ApiClient = api): Promise<Task> {
  const body: Record<string, unknown> = { title: task.title, section_id: task.sectionId ?? null }
  if (task.description) body.description = task.description
  if (task.status) body.status = task.status
  return client.request(base(projectId), { method: 'POST', body, schema: oneSchema })
}

/** Puts a task in a section (null = without section), before another task or at the end of that section. */
export function moveTask(
  projectId: string,
  taskId: string,
  sectionId: string | null,
  beforeId: string | null = null,
  client: ApiClient = api,
): Promise<Task> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}/move`, {
    method: 'POST',
    body: { section_id: sectionId, before_id: beforeId },
    schema: oneSchema,
  })
}

/** One-off: "woning: switch plaatsen" becomes task "switch plaatsen" in section "Woning". */
export function sectionsFromPrefixes(projectId: string, client: ApiClient = api): Promise<{ tasks: number; sections: number }> {
  return client.request(`${base(projectId)}/sections-from-prefixes`, { method: 'POST', schema: conversionSchema })
}

export function createSection(projectId: string, name: string, client: ApiClient = api): Promise<TaskSection> {
  return client.request(sectionBase(projectId), { method: 'POST', body: { name }, schema: sectionSchema })
}

export function updateSection(
  projectId: string,
  sectionId: string,
  input: { name?: string; position?: number },
  client: ApiClient = api,
): Promise<TaskSection> {
  return client.request(`${sectionBase(projectId)}/${encodeURIComponent(sectionId)}`, { method: 'PATCH', body: input, schema: sectionSchema })
}

/** Removes a section; its tasks stay, without a section. */
export function deleteSection(projectId: string, sectionId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${sectionBase(projectId)}/${encodeURIComponent(sectionId)}`, { method: 'DELETE' })
}

export function updateTask(projectId: string, taskId: string, input: TaskUpdate, client: ApiClient = api): Promise<Task> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}`, { method: 'PATCH', body: input, schema: oneSchema })
}

export function deleteTask(projectId: string, taskId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}`, { method: 'DELETE' })
}

/** Archived tasks of a project (ADR 0039), most recently done first (the newest 200). */
export function listArchivedTasks(projectId: string, client: ApiClient = api): Promise<Task[]> {
  return client.request(`${base(projectId)}/archive`, { schema: archiveListSchema })
}

/** Takes one done task off the board. */
export function archiveTask(projectId: string, taskId: string, client: ApiClient = api): Promise<Task> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}/archive`, { method: 'POST', schema: oneSchema })
}

/** Puts an archived task back on the board; it stays done. */
export function restoreTask(projectId: string, taskId: string, client: ApiClient = api): Promise<Task> {
  return client.request(`${base(projectId)}/${encodeURIComponent(taskId)}/archive`, { method: 'DELETE', schema: oneSchema })
}

/** Takes every done task of the project off the board; returns how many. */
export function archiveDoneTasks(projectId: string, client: ApiClient = api): Promise<number> {
  return client.request(`${base(projectId)}/archive-done`, { method: 'POST', schema: archivedCountSchema })
}
