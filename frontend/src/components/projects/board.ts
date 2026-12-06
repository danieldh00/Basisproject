import { projectStatuses, type Project, type ProjectStatus } from '@/api/projects'

export interface BoardColumn {
  status: ProjectStatus
  projects: Project[]
}

/** One column per status, in workflow order, keeping the API's order (priority, then last changed) inside a column. */
export function groupByStatus(projects: readonly Project[]): BoardColumn[] {
  return projectStatuses.map((status) => ({
    status,
    projects: projects.filter((project) => project.status === status),
  }))
}

/**
 * Puts a created or changed project in the list. A changed project moves to the top: the API sorts on
 * priority first, but jumping to the top of its column is what the owner expects right after saving;
 * the next load restores the API order.
 */
export function upsertProject(projects: readonly Project[], project: Project): Project[] {
  return [project, ...projects.filter((p) => p.id !== project.id)]
}

export function removeProject(projects: readonly Project[], id: string): Project[] {
  return projects.filter((p) => p.id !== id)
}
