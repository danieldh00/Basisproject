import { projectPriorityLabels, projectStatusLabels, type Project } from '@/api/projects'
import type { Task } from '@/api/tasks'

/**
 * Markdown prompt with a project's context and task list, to paste into a Claude project (P1c).
 * One way only: the answer comes back by hand for now; a write path follows with the MCP link (P5).
 * Task lines use Markdown checkboxes so the answer can be read back in the same shape; `#n` marks a GitHub issue.
 */
export function buildProjectPrompt(project: Project, tasks: readonly Task[] | null): string {
  const line = (task: Task): string => {
    const issue = task.github_issue_number === null ? '' : ` (#${String(task.github_issue_number)})`
    return `- [${task.done ? 'x' : ' '}] ${task.title.replace(/\s+/g, ' ')}${issue}`
  }
  const open = (tasks ?? []).filter((t) => !t.done)
  const done = (tasks ?? []).filter((t) => t.done)
  const progress = project.progress_from_tasks
    ? `${String(project.progress)}% (${String(project.tasks_done)} van ${String(project.tasks_total)} taken afgerond)`
    : `${String(project.progress)}%`

  const parts = [
    `# ${project.code}: ${project.name}`,
    '',
    `- Status: ${projectStatusLabels[project.status]}`,
    `- Prioriteit: ${projectPriorityLabels[project.priority]}`,
    `- Voortgang: ${progress}`,
    '',
    '## Omschrijving',
    '',
    project.description?.trim() || '(geen omschrijving)',
    '',
    ...(tasks === null
      ? ['## Taken', '', '_De takenlijst kon niet geladen worden; vraag de actuele taken op via get-project._', '']
      : [
          `## Open taken (${String(open.length)})`,
          '',
          ...(open.length > 0 ? open.map(line) : ['(geen)']),
          '',
          `## Afgeronde taken (${String(done.length)})`,
          '',
          ...(done.length > 0 ? done.map(line) : ['(geen)']),
          '',
        ]),
    '## Opdracht',
    '',
    'Help me dit project verder te brengen. Bekijk de omschrijving en de taken hierboven en:',
    '',
    '1. Stel vragen als iets onduidelijk is.',
    '2. Stel ontbrekende taken voor en splits te grote taken op.',
    '3. Geef daarna de volledige bijgewerkte takenlijst terug in hetzelfde formaat: `- [ ]` voor open, `- [x]` voor afgerond.',
    '   Laat issuenummers zoals `(#12)` staan; die taken komen uit GitHub en worden daar bijgewerkt.',
    '',
  ]
  return parts.join('\n')
}
