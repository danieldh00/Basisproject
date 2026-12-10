/**
 * Minimal, safe markdown for report and task text (ADR 0042): parsed to a typed tree and rendered by Vue as text
 * nodes, so there is no HTML path at all. Supports ## headings, bullet and numbered lists, fenced code, paragraphs,
 * **bold**, *italic*, `code` and http(s) links.
 */

export type Inline =
  | { type: 'text'; text: string }
  | { type: 'strong' | 'em'; children: Inline[] }
  | { type: 'code'; text: string }
  | { type: 'link'; href: string; children: Inline[] }

export type Block =
  | { type: 'heading'; level: 3 | 4 | 5; children: Inline[] }
  | { type: 'paragraph'; children: Inline[] }
  | { type: 'list'; ordered: boolean; items: Inline[][] }
  | { type: 'code'; text: string }

const INLINE = /\*\*(.+?)\*\*|`([^`]+)`|\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)|(?<![*\w])\*([^*\s][^*]*?)\*(?!\w)|(https?:\/\/[^\s<]+[^\s<.,;:!?)])/g

/** Parse inline markup in one line of text. */
export function parseInline(text: string): Inline[] {
  const out: Inline[] = []
  let last = 0
  for (const match of text.matchAll(INLINE)) {
    const index = match.index
    if (index > last) out.push({ type: 'text', text: text.slice(last, index) })
    if (match[1] !== undefined) out.push({ type: 'strong', children: parseInline(match[1]) })
    else if (match[2] !== undefined) out.push({ type: 'code', text: match[2] })
    else if (match[3] !== undefined && match[4] !== undefined) out.push({ type: 'link', href: match[4], children: parseInline(match[3]) })
    else if (match[5] !== undefined) out.push({ type: 'em', children: parseInline(match[5]) })
    else if (match[6] !== undefined) out.push({ type: 'link', href: match[6], children: [{ type: 'text', text: match[6] }] })
    last = index + match[0].length
  }
  if (last < text.length) out.push({ type: 'text', text: text.slice(last) })
  return out
}

/** Parse block structure; unknown syntax stays plain text. */
export function parseMarkdown(source: string): Block[] {
  const blocks: Block[] = []
  const lines = source.replace(/\r\n?/g, '\n').split('\n')
  let paragraph: string[] = []
  let list: { ordered: boolean; items: Inline[][] } | null = null

  const flush = (): void => {
    if (paragraph.length > 0) blocks.push({ type: 'paragraph', children: parseInline(paragraph.join('\n')) })
    paragraph = []
    if (list) blocks.push({ type: 'list', ...list })
    list = null
  }

  for (let i = 0; i < lines.length; i++) {
    const line = lines[i] ?? ''
    if (line.trimStart().startsWith('```')) {
      flush()
      const code: string[] = []
      i++
      while (i < lines.length && !(lines[i] ?? '').trimStart().startsWith('```')) { code.push(lines[i] ?? ''); i++ }
      blocks.push({ type: 'code', text: code.join('\n') })
      continue
    }
    const heading = /^(#{1,6})\s+(.+?)\s*#*$/.exec(line)
    const bullet = /^\s*[-*+]\s+(.+)$/.exec(line)
    const numbered = /^\s*\d+[.)]\s+(.+)$/.exec(line)
    if (heading?.[1] && heading[2]) {
      flush()
      blocks.push({ type: 'heading', level: Math.min(5, Math.max(3, heading[1].length + 2)) as 3 | 4 | 5, children: parseInline(heading[2]) })
    } else if ((bullet?.[1] ?? numbered?.[1]) !== undefined) {
      const ordered = numbered !== null
      if (paragraph.length > 0 || (list && list.ordered !== ordered)) flush()
      list ??= { ordered, items: [] }
      list.items.push(parseInline((bullet?.[1] ?? numbered?.[1]) as string))
    } else if (line.trim() === '') {
      flush()
    } else if (list && /^\s+\S/.test(line)) {
      const lastItem = list.items[list.items.length - 1]
      lastItem?.push(...parseInline(' ' + line.trim()))
    } else {
      if (list) flush()
      paragraph.push(line)
    }
  }
  flush()
  return blocks
}
