import type { ReportStatus } from '@/api/reports'
import type { Task } from '@/api/tasks'

/**
 * Task descriptions are written as markdown-ish text with "## Heading" sections (builders and reporters).
 * The app shows a plain one-line summary on the board and the sections in the detail sheet.
 */
export interface TaskSection {
  heading: string | null
  body: string
}

/** Splits a description at "## " headings. Text before the first heading has a null heading. */
export function taskSections(description: string | null): TaskSection[] {
  if (description === null) return []
  const sections: TaskSection[] = []
  let heading: string | null = null
  let lines: string[] = []
  const flush = (): void => {
    const body = lines.join('\n').trim()
    if (body !== '' || heading !== null) sections.push({ heading, body })
    lines = []
  }
  for (const line of description.split('\n')) {
    const match = /^#{1,6}\s+(.*)$/.exec(line)
    if (match !== null) {
      flush()
      heading = (match[1] ?? '').trim()
    } else {
      lines.push(line)
    }
  }
  flush()
  return sections.filter((section) => section.body !== '' || section.heading !== null)
}

/** One plain line: headings, list marks and emphasis removed, cut at a word boundary. */
export function taskSummary(description: string | null, max = 140): string {
  const bodies = taskSections(description)
    .map((section) => section.body)
    .filter((body) => body !== '')
  const plain = bodies
    .join(' ')
    .replace(/[*_`]/g, '')
    .replace(/^\s*[-*\d.]+\s+/gm, '')
    .replace(/\s+/g, ' ')
    .trim()
  if (plain.length <= max) return plain
  const cut = plain.slice(0, max)
  const space = cut.lastIndexOf(' ')
  return `${cut.slice(0, space > max / 2 ? space : max).trimEnd()}…`
}

/** The status to show on a board row: null when it only repeats the column ("Te doen", "Klaar"). */
export function taskStatusToShow(status: ReportStatus | null): ReportStatus | null {
  return status === 'akkoord' || status === 'klaar' ? null : status
}

/** The small details of a board row, the same ones the desktop card has: code, section, issue, PR and replies. */
export function taskDetails(task: Pick<Task, 'title' | 'github_issue_number' | 'pr_number' | 'comment_count'>, code: string | null, section: string | null): string[] {
  const details: string[] = []
  if (code !== null && !task.title.startsWith(code)) details.push(code)
  if (section !== null) details.push(section)
  if (task.github_issue_number !== null) details.push(`#${String(task.github_issue_number)}`)
  if (task.pr_number !== null) details.push(`PR #${String(task.pr_number)}`)
  if (task.comment_count > 0) details.push(`${String(task.comment_count)} ${task.comment_count === 1 ? 'reactie' : 'reacties'}`)
  return details
}
