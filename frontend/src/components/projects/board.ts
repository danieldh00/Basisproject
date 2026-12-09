import type { Project } from '@/api/projects'

/**
 * Puts a created or changed project in the list. A changed project moves to the top: the API sorts on
 * priority first, but seeing it first right after saving is what the owner expects; the next load restores the API order.
 */
export function upsertProject(projects: readonly Project[], project: Project): Project[] {
  return [project, ...projects.filter((p) => p.id !== project.id)]
}
