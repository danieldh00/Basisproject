import type { Taste, WineMatch, WineTrait } from '@/api/wines'

/**
 * Plain Dutch for the wine screens (ADR 0066). The owner does not know wine vocabulary, so every trait is described in
 * everyday words, and the taste profile is written as sentences.
 */
export const traitLabels: Record<WineTrait, string> = {
  body: 'Volheid',
  acidity: 'Frisheid',
  tannin: 'Stroefheid',
  sweetness: 'Zoetheid',
  oak: 'Hout',
  fruit: 'Fruit',
}

/** What a low and a high value means in the mouth, for the line under a bar. */
export const traitHints: Record<WineTrait, [low: string, high: string]> = {
  body: ['licht, als water met smaak', 'vol, blijft lang hangen'],
  acidity: ['zacht en rond', 'fris, scherp, laat je mond watertanden'],
  tannin: ['glad, niets droogs', 'stroef, droog gevoel op je tong'],
  sweetness: ['droog', 'zoet'],
  oak: ['geen houtsmaak', 'houtig, vanille, rook'],
  fruit: ['ingehouden', 'veel rijp fruit'],
}

/** What the profile says in a phrase after "Je houdt van": per trait the low and the high end. */
const likes: Record<WineTrait, [low: string, high: string]> = {
  body: ['lichte wijnen', 'volle wijnen'],
  acidity: ['zachte, ronde wijnen', 'frisse wijnen met pit'],
  tannin: ['wijnen zonder stroeve afdronk', 'stevige, stroeve wijnen'],
  sweetness: ['droge wijnen', 'wijnen met wat zoetheid'],
  oak: ['wijnen zonder houtsmaak', 'wijnen met hout en vanille'],
  fruit: ['ingetogen wijnen', 'fruitige wijnen'],
}

const LOW = 2.3
const HIGH = 3.7

function end(value: number): 0 | 1 | null {
  if (value <= LOW) return 0
  if (value >= HIGH) return 1
  return null
}

/** The profile in two sentences, or null while there are too few verdicts. */
export function tasteSentences(taste: Taste): { likes: string | null; avoids: string | null } {
  if (taste.confidence === 'none') return { likes: null, avoids: null }
  const liked: string[] = []
  const avoided: string[] = []
  for (const row of taste.traits) {
    const likedEnd = row.liked === null ? null : end(row.liked)
    const dislikedEnd = row.disliked === null ? null : end(row.disliked)
    if (likedEnd !== null && row.consistent) liked.push(likes[row.trait][likedEnd])
    // Only what the disliked wines have and the liked ones do not.
    if (dislikedEnd !== null && dislikedEnd !== likedEnd && (row.liked === null || Math.abs(row.liked - (row.disliked ?? 0)) >= 1.2)) avoided.push(likes[row.trait][dislikedEnd])
  }
  const join = (items: string[]): string => (items.length <= 1 ? (items[0] ?? '') : `${items.slice(0, -1).join(', ')} en ${items[items.length - 1] ?? ''}`)
  return {
    likes: liked.length === 0 ? null : `Je houdt van ${join(liked)}.`,
    avoids: avoided.length === 0 ? null : `Minder voor jou: ${join(avoided)}.`,
  }
}

const goodWords: Record<string, string> = {
  body: 'even vol als het gerecht',
  acidity: 'genoeg frisheid voor het gerecht',
  tannin: 'de stroefheid past',
  sweetness: 'de zoetheid past',
  kind: 'het soort wijn past',
}
const badWords: Record<string, string> = {
  body: 'te licht of te vol voor het gerecht',
  acidity: 'te weinig frisheid voor het gerecht',
  tannin: 'te stroef voor dit gerecht',
  sweetness: 'te zoet of te droog hierbij',
  kind: 'ander soort wijn dan je hierbij zou kiezen',
}

/** One short line on why a wine fits a dish or not. */
export function matchReason(match: WineMatch): string {
  const good = match.good.map((code) => goodWords[code]).filter((word): word is string => word !== undefined).slice(0, 2)
  const bad = match.bad.map((code) => badWords[code]).filter((word): word is string => word !== undefined).slice(0, 1)
  const parts: string[] = []
  if (good.length > 0) parts.push(good.join(', '))
  if (bad.length > 0) parts.push(`maar ${bad.join(' ')}`)
  const text = parts.join(' ')
  return text === '' ? '' : `${text.charAt(0).toUpperCase()}${text.slice(1)}.`
}

/** A price in euros for a shop shelf: "€ 12", no decimals under a rounded euro. */
export function euros(cents: number | null): string {
  if (cents === null) return ''
  const value = cents / 100
  return `€ ${Number.isInteger(value) ? String(value) : value.toFixed(2).replace('.', ',')}`
}

export function drinkText(status: 'wait' | 'now' | 'past' | null, from: number | null, until: number | null): string {
  if (status === null) return ''
  if (status === 'wait') return from === null ? 'Nog even bewaren' : `Nog even bewaren, drinken vanaf ${String(from)}`
  if (status === 'past') return until === null ? 'Liefst snel drinken' : `Liefst snel drinken, tot ${String(until)} was beter`
  return until === null ? 'Nu te drinken' : `Nu te drinken, tot ${String(until)}`
}

/** A web search for what the owner looks at, so he can find the wine or the recipe online with one tap. */
export function searchUrl(parts: ReadonlyArray<string | number | null>): string {
  const query = parts.filter((part) => part !== null && String(part).trim() !== '').map(String).join(' ')

  return `https://www.google.com/search?q=${encodeURIComponent(query)}`
}

/** The estimated value of the wines in the cellar: price per bottle times bottles; wines without a price are counted apart. */
export function cellarValue(wines: ReadonlyArray<{ price_cents: number | null; bottles: number }>): { cents: number; unpriced: number } {
  let cents = 0
  let unpriced = 0
  for (const wine of wines) {
    if (wine.price_cents === null) unpriced += 1
    else cents += wine.price_cents * wine.bottles
  }

  return { cents, unpriced }
}

/** The starting profile of the quiz in the same plain sentences as the profile of the wines, or null without a result. */
export function quizSentences(quiz: NonNullable<Taste['quiz']>): string | null {
  const rows = quiz.traits.map((row) => ({ trait: row.trait, liked: row.value, disliked: null, consistent: true }))
  const none = { like: [], avoid: [] }
  const sentences = tasteSentences({ based_on: 0, liked: 0, ok: 0, disliked: 0, confidence: 'reliable', traits: rows, kinds: none, grapes: none, regions: none, aromas: none, impressions: none, price: { typical_cents: null, max_cents: null }, buy: [], skip: [], quiz: null })

  return sentences.likes
}
