import { taskStatuses, type Task, type TaskSection, type TaskStatus } from '@/api/tasks'

/**
 * Pure helpers for the task board (ADR 0031): columns per section and the prefix check that mirrors the
 * backend's TaskOrganizer::splitPrefix, so the board only offers the conversion when it would do something.
 */
export interface TaskColumnData {
  /** null = the column for tasks without a section. */
  section: TaskSection | null
  open: Task[]
  done: Task[]
}

/**
 * One column per section in section order, plus "Zonder sectie" first when tasks have no section (or when there
 * are no sections at all, so a new task has somewhere to go). Tasks keep their list order within a column.
 */
export function columnsOf(tasks: readonly Task[], sections: readonly TaskSection[]): TaskColumnData[] {
  const ordered = [...tasks].sort((left, right) => left.position - right.position)
  const known = new Set(sections.map((s) => s.id))
  const pick = (sectionId: string | null): Task[] =>
    ordered.filter((t) => (sectionId === null ? t.section_id === null || !known.has(t.section_id) : t.section_id === sectionId))
  const column = (section: TaskSection | null): TaskColumnData => {
    const list = pick(section?.id ?? null)
    return { section, open: list.filter((t) => !t.done), done: list.filter((t) => t.done) }
  }

  const loose = column(null)
  const columns = [...sections].sort((left, right) => left.position - right.position).map(column)
  return loose.open.length + loose.done.length > 0 || columns.length === 0 ? [loose, ...columns] : columns
}

/**
 * How the board answers a form in a card or column: null once it is saved, otherwise the message to show there. The form
 * closes only after null, so typed text survives a failed save.
 */
export type Settle = (error: string | null) => void

/** What the edit form of a card changed; null (or undefined for the description) = unchanged. */
export interface TaskChange {
  title: string | null
  description: string | null | undefined
  status: TaskStatus | null
  sectionId: string | null
}

export interface StatusColumnData {
  status: TaskStatus
  tasks: Task[]
}

/**
 * One column per status (Te doen, Bezig, Wacht, Klaar). Open tasks keep their list order; "Klaar" shows the most
 * recently finished first, so the work of today is on top.
 */
export function statusColumnsOf(tasks: readonly Task[]): StatusColumnData[] {
  const ordered = [...tasks].sort((left, right) => left.position - right.position)
  return taskStatuses.map((status) => {
    const list = ordered.filter((t) => t.status === status)
    if (status === 'done') list.sort((left, right) => (right.done_at ?? '').localeCompare(left.done_at ?? ''))
    return { status, tasks: list }
  })
}

/** Section name per id, for the heading on a card in the status view. */
export function sectionNames(sections: readonly TaskSection[]): Map<string, string> {
  return new Map(sections.map((s) => [s.id, s.name]))
}

const PREFIX = /^\s*([^:\n]{1,40}?)\s*:\s*(\S.*)$/su

/** "woning: switch plaatsen" → "woning"; null for titles without a prefix (also "10:30 overleg" and links). */
export function prefixOf(title: string): string | null {
  const match = PREFIX.exec(title)
  if (match === null) return null
  const [, prefix = '', rest = ''] = match
  const name = prefix.trim()
  // A clock time ("overleg om 14:30") is not a prefix.
  const clockTime = /\d$/.test(name) && /^\d/.test(rest)
  if (name === '' || clockTime || /^\d+$/.test(name) || rest.startsWith('//')) return null
  return name
}

/** How many tasks the prefix conversion would move: own tasks without a section whose title has a prefix. */
export function prefixedCount(tasks: readonly Task[]): number {
  return tasks.filter((t) => t.section_id === null && t.github_issue_number === null && prefixOf(t.title) !== null).length
}

/** The filter chips of every task list (ADR 0057): the same on the Taken screen and on a project's board. */
export const taskChips = ['all', 'waiting', 'reported', 'done'] as const
export type TaskChip = (typeof taskChips)[number]

export const taskChipLabels: Record<TaskChip, string> = {
  all: 'Alles',
  waiting: 'Wacht op jou',
  reported: 'Van melders',
  done: 'Klaar',
}

/** What a chip looks at. */
export interface ChipFacts {
  done: boolean
  /** An open question waits for the viewer. */
  waitingOnYou: boolean
  /** A reporter filed it. */
  reported: boolean
}

/** Whether a task belongs under a chip: "Wacht op jou" and "Van melders" show open tasks only, "Klaar" the done ones. */
export function fitsChip(chip: TaskChip, facts: ChipFacts): boolean {
  switch (chip) {
    case 'all':
      return true
    case 'waiting':
      return !facts.done && facts.waitingOnYou
    case 'reported':
      return !facts.done && facts.reported
    case 'done':
      return facts.done
  }
}
