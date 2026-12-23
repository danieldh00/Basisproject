import type { TaskStatus } from '@/api/tasks'

/** Where someone was on a project's board when they opened a task: the way back shows the same column and place. */
interface BoardPlace {
  projectId: string
  status: TaskStatus
  top: number
}

let place: BoardPlace | null = null

export function rememberBoard(next: BoardPlace): void {
  place = next
}

/** The remembered place of this project, once: a later visit starts at the first column again. */
export function lastBoard(projectId: string): BoardPlace | null {
  const last = place?.projectId === projectId ? place : null
  place = null
  return last
}
