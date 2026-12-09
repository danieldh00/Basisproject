import { projectPriorityLabels, projectStatusLabels, type Project } from '@/api/projects'
import type { Task, TaskSection } from '@/api/tasks'

/**
 * Markdown prompt with a project's context and task list, to paste into a Claude project (P1c).
 * One way only: the answer comes back by hand for now; a write path follows with the MCP link (P5).
 * Task lines use Markdown checkboxes so the answer can be read back in the same shape; `#n` marks a GitHub issue.
 * With sections (ADR 0031) the open tasks are grouped under a `###` heading per section; "bezig" and "wacht"
 * follow the title, the description is an indented line under it.
 */
export function buildProjectPrompt(project: Project, tasks: readonly Task[] | null, sections: readonly TaskSection[] = []): string {
  const line = (task: Task): string => {
    const issue = task.github_issue_number === null ? '' : ` (#${String(task.github_issue_number)})`
    const state = task.status === 'doing' ? ' (bezig)' : task.status === 'waiting' ? ' (wacht)' : ''
    const body = !task.done && task.description ? `\n  ${task.description.replace(/\s+/g, ' ')}` : ''
    return `- [${task.done ? 'x' : ' '}] ${task.title.replace(/\s+/g, ' ')}${issue}${state}${body}`
  }
  const open = (tasks ?? []).filter((t) => !t.done)
  const openLines = (): string[] => {
    if (open.length === 0) return ['(geen)']
    if (sections.length === 0) return open.map(line)
    const known = new Set(sections.map((s) => s.id))
    const groups = [
      ...sections.map((section) => ({ name: section.name, list: open.filter((t) => t.section_id === section.id) })),
      { name: 'Zonder sectie', list: open.filter((t) => t.section_id === null || !known.has(t.section_id)) },
    ].filter((group) => group.list.length > 0)
    return groups.flatMap((group, index) => [...(index > 0 ? [''] : []), `### ${group.name}`, '', ...group.list.map(line)])
  }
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
          ...openLines(),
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
    '3. Geef daarna de volledige bijgewerkte takenlijst terug in hetzelfde formaat: `- [ ]` voor open, `- [x]` voor afgerond,',
    '   gegroepeerd onder dezelfde `###`-kopjes per sectie.',
    '   Laat issuenummers zoals `(#12)` staan; die taken komen uit GitHub en worden daar bijgewerkt.',
    '',
  ]
  return parts.join('\n')
}
