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
