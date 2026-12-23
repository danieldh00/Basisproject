/** Tagging with @name in a comment (ADR 0088). The server decides what is a tag; this is only for typing and showing. */

/** The unfinished tag right before the cursor: where its @ is and what is typed after it. Null when there is none. */
export function openTag(text: string, cursor: number): { start: number; query: string } | null {
  // A name may hold spaces ("@Anna de V"), so read back to the last @ on this line.
  const match = /(?:^|[^\p{L}\p{N}_.@])@([^@\n]{0,60})$/u.exec(text.slice(0, cursor))
  if (match?.[1] === undefined) return null
  return { start: cursor - match[1].length - 1, query: match[1] }
}

/** The names that still fit what is typed: the start of the name or of one of its words. */
export function matchingNames(names: readonly string[], query: string): string[] {
  const wanted = query.toLowerCase()
  return names.filter((name) => {
    const lower = name.toLowerCase()
    return lower.startsWith(wanted) || lower.includes(` ${wanted}`)
  })
}

/** Cuts a text at its tags, longest tag first, so "@Anna de Vries" is not cut at "@Anna". */
export function splitTags(text: string, tags: readonly string[]): { text: string; tag: boolean }[] {
  if (tags.length === 0) return [{ text, tag: false }]
  const pattern = [...tags].sort((a, b) => b.length - a.length).map((tag) => tag.replace(/[.*+?^${}()|[\]\\/-]/g, '\\$&')).join('|')
  return text
    .split(new RegExp(`(?<![\\p{L}\\p{N}_.@])(${pattern})(?![\\p{L}\\p{N}_])`, 'u'))
    .map((part, index) => ({ text: part, tag: index % 2 === 1 }))
    .filter((part) => part.text !== '')
}
