import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { archiveRecipe, fetchRecipe, listRecipes, startCookTimer, stopCookTimer } from '../recipes'

const summary = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  appliance: 'kamado',
  title: 'Pulled pork',
  summary: null,
  heat_source: null,
  scale_by: 'weight',
  scale_amount: 1800,
  scale_label: 'Varkensschouder',
  total_minutes: 720,
  temperature_c: 110,
  has_image: true,
  pairing: null,
  archived_at: null,
  created_at: '2026-12-19T08:00:00Z',
  updated_at: '2026-12-19T08:00:00Z',
}

const detail = {
  ...summary,
  notes: null,
  ingredients: [{ name: 'Varkensschouder', quantity: 1800, unit: 'g', scales: true, note: null, step: 1 }],
  steps: [{ position: 1, body: 'Kamado aansteken.', timer_seconds: null, timer_scales: false, heat_level: null, temperature_c: 110, done_when: null, illustration_svg: null }],
}

describe('recipes api', () => {
  it('lists recipes, optionally for one device', async () => {
    const client = fakeApi({
      'GET /api/recipes': [200, { data: [summary] }],
      'GET /api/recipes?appliance=sauce': [200, { data: [] }],
    })
    await expect(listRecipes(null, client)).resolves.toEqual([summary])
    await expect(listRecipes('sauce', client)).resolves.toEqual([])
  })

  it('reads one recipe with ingredients and steps and archives it', async () => {
    const client = fakeApi({
      [`GET /api/recipes/${summary.id}`]: [200, { data: detail }],
      [`POST /api/recipes/${summary.id}/archive`]: [200, { data: { ...summary, archived_at: '2026-12-19T09:00:00Z' } }],
    })
    await expect(fetchRecipe(summary.id, client)).resolves.toEqual(detail)
    await expect(archiveRecipe(summary.id, client)).resolves.toBeUndefined()
  })

  it('rejects an answer that breaks the contract', async () => {
    const client = fakeApi({ [`GET /api/recipes/${summary.id}`]: [200, { data: { ...detail, steps: [{ position: 1, body: 'x', heat_level: 12 }] } }] })
    await expect(fetchRecipe(summary.id, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('plans and cancels the push for a step timer', async () => {
    const client = fakeApi({
      'POST /api/recipes/timers': [200, { data: { scheduled: true } }],
      'DELETE /api/recipes/timers': [200, { data: { scheduled: false } }],
    })
    await expect(startCookTimer({ recipeId: summary.id, position: 2, seconds: 600.4, amount: 1500 }, client)).resolves.toBeUndefined()
    await expect(startCookTimer({ recipeId: summary.id, position: 2, seconds: 0, amount: null }, client)).resolves.toBeUndefined()
    await expect(startCookTimer({ recipeId: summary.id, position: 2, seconds: 60, amount: Number.NaN }, client)).resolves.toBeUndefined()
    await expect(stopCookTimer({ recipeId: summary.id, position: 2 }, client)).resolves.toBeUndefined()
  })
})
