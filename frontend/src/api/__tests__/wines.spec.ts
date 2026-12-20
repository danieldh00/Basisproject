import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { uploadWinePhoto, createWine, fetchQuiz, fetchRecipesForWine, fetchTaste, fetchWine, fetchWinesForRecipe, listWines, openBottle, rateWine, saveQuiz } from '../wines'

const wine = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000010',
  name: 'Cannubi',
  producer: null,
  vintage: 2018,
  kind: 'red',
  grapes: ['Nebbiolo'],
  region: null,
  country: null,
  alcohol_pct: 14.5,
  bottles: 2,
  location: null,
  drink_from: null,
  drink_until: null,
  drink_status: null,
  serving_temp_c: null,
  price_cents: null,
  body: 5,
  acidity: null,
  tannin: 4,
  sweetness: null,
  oak: null,
  fruit: null,
  aromas: [],
  pairs_with: null,
  tasting_notes: null,
  notes: null,
  sources: [],
  estimated: [],
  verdict: null,
  would_rebuy: null,
  impressions: [],
  rated_at: null,
  image: { status: 'none', source_url: null, error: null },
  archived_at: null,
  created_at: '2026-12-19T10:00:00Z',
  updated_at: '2026-12-19T10:00:00Z',
}
const recipe = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  appliance: 'le_creuset',
  title: 'Ossobuco',
  summary: null,
  heat_source: null,
  scale_by: 'servings',
  scale_amount: 4,
  scale_label: null,
  total_minutes: null,
  temperature_c: null,
  has_image: false,
  archived_at: null,
  created_at: '2026-12-19T10:00:00Z',
  updated_at: '2026-12-19T10:00:00Z',
}
const match = { score: 90, good: ['body'], bad: [] }
const empty = { like: [], avoid: [] }

describe('wines api', () => {
  it('lists and reads wines', async () => {
    const client = fakeApi({ 'GET /api/wines': [200, { data: [wine] }], [`GET /api/wines/${wine.id}`]: [200, { data: wine }] })
    await expect(listWines(client)).resolves.toEqual([wine])
    await expect(fetchWine(wine.id, client)).resolves.toEqual(wine)
  })

  it('saves a verdict and opens a bottle', async () => {
    const client = fakeApi({
      [`POST /api/wines/${wine.id}/verdict`]: [200, { data: { ...wine, verdict: 'liked' } }],
      [`POST /api/wines/${wine.id}/open`]: [200, { data: { ...wine, bottles: 1 } }],
    })
    await expect(rateWine(wine.id, { verdict: 'liked' }, client)).resolves.toMatchObject({ verdict: 'liked' })
    await expect(openBottle(wine.id, client)).resolves.toMatchObject({ bottles: 1 })
  })

  it('reads the matches in both directions and the taste profile', async () => {
    const taste = {
      based_on: 0,
      liked: 0,
      ok: 0,
      disliked: 0,
      confidence: 'none',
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
    }
    const client = fakeApi({
      [`GET /api/recipes/${recipe.id}/wines`]: [200, { data: { recipe, matches: [{ wine, match }], skipped: 1 } }],
      [`GET /api/wines/${wine.id}/recipes`]: [200, { data: { wine, matches: [{ recipe, match }], skipped: 0 } }],
      'GET /api/wines/taste': [200, { data: taste }],
    })
    await expect(fetchWinesForRecipe(recipe.id, client)).resolves.toMatchObject({ skipped: 1 })
    await expect(fetchRecipesForWine(wine.id, client)).resolves.toMatchObject({ matches: [{ match }] })
    await expect(fetchTaste(client)).resolves.toMatchObject({ confidence: 'none' })
  })

  it('uploads a photo for a wine', async () => {
    const client = fakeApi({ [`POST /api/wines/${wine.id}/photo`]: [200, { data: wine }] })
    await expect(uploadWinePhoto(wine.id, 'QUJD', client)).resolves.toMatchObject({ id: wine.id })
  })

  it('adds a wine by hand', async () => {
    const client = fakeApi({ 'POST /api/wines': [201, { data: wine }] })
    await expect(createWine({ name: 'Cannubi', kind: 'red' }, client)).resolves.toMatchObject({ id: wine.id })
  })

  it('reads and saves the taste quiz', async () => {
    const quiz = { questions: [{ id: 'coffee', text: 'Koffie?', multiple: false, options: [{ id: 'black', label: 'Zwart' }] }], answers: null, result: null, taken_at: null }
    const saved = { ...quiz, answers: { coffee: 'black' }, result: { traits: [{ trait: 'tannin', value: 4 }], kinds: [] }, taken_at: '2026-12-20T09:00:00Z' }
    const client = fakeApi({ 'GET /api/wines/quiz': [200, { data: quiz }], 'PUT /api/wines/quiz': [200, { data: saved }] })
    await expect(fetchQuiz(client)).resolves.toMatchObject({ answers: null })
    await expect(saveQuiz({ coffee: 'black' }, client)).resolves.toMatchObject({ result: { traits: [{ trait: 'tannin', value: 4 }] } })
  })

  it('rejects an answer that breaks the contract', async () => {
    const client = fakeApi({ [`GET /api/wines/${wine.id}`]: [200, { data: { ...wine, body: 9 } }] })
    await expect(fetchWine(wine.id, client)).rejects.toBeInstanceOf(ApiContractError)
  })
})
