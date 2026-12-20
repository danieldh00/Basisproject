import { describe, expect, it } from 'vitest'

import type { Taste } from '@/api/wines'

import { cellarValue, quizSentences, drinkText, euros, matchReason, tasteSentences } from '../wine/text'

const empty = { like: [], avoid: [] }
function taste(overrides: Partial<Taste>): Taste {
  return {
    based_on: 8,
    liked: 5,
    ok: 1,
    disliked: 2,
    confidence: 'reliable',
    traits: [],
    kinds: empty,
    grapes: empty,
    regions: empty,
    aromas: empty,
    impressions: empty,
    price: { typical_cents: null, max_cents: null },
    buy: [],
    skip: [],
    quiz: null,
    ...overrides,
  }
}

describe('tasteSentences', () => {
  it('says nothing under three rated wines', () => {
    expect(tasteSentences(taste({ confidence: 'none', traits: [{ trait: 'body', liked: 2, disliked: null, consistent: true }] }))).toEqual({ likes: null, avoids: null })
  })

  it('describes what the liked wines share and what the disliked ones have instead', () => {
    const sentences = tasteSentences(
      taste({
        traits: [
          { trait: 'body', liked: 2, disliked: 4.2, consistent: true },
          { trait: 'oak', liked: 1.2, disliked: 4.8, consistent: true },
          { trait: 'tannin', liked: 3, disliked: null, consistent: true },
        ],
      }),
    )

    expect(sentences.likes).toBe('Je houdt van lichte wijnen en wijnen zonder houtsmaak.')
    expect(sentences.avoids).toBe('Minder voor jou: volle wijnen en wijnen met hout en vanille.')
  })

  it('ignores a trait the liked wines do not agree on', () => {
    expect(tasteSentences(taste({ traits: [{ trait: 'fruit', liked: 4.5, disliked: null, consistent: false }] })).likes).toBeNull()
  })
})

describe('matchReason', () => {
  it('names what fits and what clashes in plain words', () => {
    expect(matchReason({ score: 70, good: ['body', 'kind'], bad: ['tannin'] })).toBe('Even vol als het gerecht, het soort wijn past maar te stroef voor dit gerecht.')
    expect(matchReason({ score: 50, good: [], bad: [] })).toBe('')
  })
})

describe('formatting', () => {
  it('writes prices and drink windows', () => {
    expect(euros(1200)).toBe('€ 12')
    expect(euros(1295)).toBe('€ 12,95')
    expect(euros(null)).toBe('')
    expect(drinkText('wait', 2030, 2040)).toBe('Nog even bewaren, drinken vanaf 2030')
    expect(drinkText('now', null, 2040)).toBe('Nu te drinken, tot 2040')
    expect(drinkText(null, null, null)).toBe('')
  })
})

describe('cellarValue', () => {
  it('multiplies price by bottles and counts wines without a price apart', () => {
    expect(cellarValue([{ price_cents: 1250, bottles: 2 }, { price_cents: null, bottles: 3 }, { price_cents: 800, bottles: 1 }])).toEqual({ cents: 3300, unpriced: 1 })
    expect(cellarValue([])).toEqual({ cents: 0, unpriced: 0 })
  })
})

describe('quizSentences', () => {
  it('turns the quiz traits into the same plain sentences', () => {
    expect(quizSentences({ traits: [{ trait: 'body', value: 2 }], kinds: [] })).toMatch(/^Je houdt van /)
    expect(quizSentences({ traits: [{ trait: 'body', value: 3 }], kinds: ['red'] })).toBeNull()
  })
})
