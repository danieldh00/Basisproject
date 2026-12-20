import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the recipe tracker (ADR 0054). Recipes are written over MCP or by hand in the app (`createRecipe`); the app
 * also reads and archives them.
 * Every answer is validated against the backend contract.
 */
export const appliances = ['kamado', 'instant_pot_pro', 'le_creuset', 'stainless_pan', 'sauce'] as const
export type Appliance = (typeof appliances)[number]

export const applianceLabels: Record<Appliance, string> = {
  kamado: 'Kamado',
  instant_pot_pro: 'Instant Pot Pro',
  le_creuset: 'Le Creuset',
  stainless_pan: 'RVS pan',
  sauce: 'Sauzen',
}

export const heatSources = ['ceramic', 'induction', 'gas', 'electric', 'oven'] as const
export type HeatSource = (typeof heatSources)[number]

export const heatSourceLabels: Record<HeatSource, string> = {
  ceramic: 'Keramische kookplaat',
  induction: 'Inductie',
  gas: 'Gas',
  electric: 'Elektrisch',
  oven: 'Oven',
}

const utcTimestamp = z.iso.datetime()

/** What a dish asks of a wine (ADR 0066); null until Claude has described it. */
export const proteins = ['red_meat', 'white_meat', 'fish', 'shellfish', 'vegetarian', 'cheese', 'dessert', 'other'] as const
export const pairingSchema = z.object({
  richness: z.number().int(),
  acidity: z.number().int(),
  spice: z.number().int(),
  sweetness: z.number().int(),
  protein: z.enum(proteins),
  hint: z.string().nullable(),
})
export type Pairing = z.infer<typeof pairingSchema>

export const recipeSummarySchema = z.object({
  id: z.uuid(),
  appliance: z.enum(appliances),
  title: z.string().min(1).max(200),
  summary: z.string().nullable(),
  heat_source: z.enum(heatSources).nullable(),
  scale_by: z.enum(['servings', 'weight']),
  scale_amount: z.number().int().min(1),
  scale_label: z.string().nullable(),
  total_minutes: z.number().int().nullable(),
  temperature_c: z.number().int().nullable(),
  has_image: z.boolean(),
  pairing: pairingSchema.nullable().default(null),
  archived_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})

export const recipeSchema = recipeSummarySchema.extend({
  notes: z.string().nullable(),
  ingredients: z.array(
    z.object({
      name: z.string(),
      quantity: z.number().nullable(),
      unit: z.string().nullable(),
      scales: z.boolean(),
      step: z.number().int().nullable(),
      note: z.string().nullable(),
    }),
  ),
  steps: z.array(
    z.object({
      position: z.number().int(),
      body: z.string(),
      timer_seconds: z.number().int().nullable(),
      timer_scales: z.boolean(),
      heat_level: z.number().int().min(1).max(9).nullable(),
      temperature_c: z.number().int().nullable(),
      done_when: z.string().nullable(),
      illustration_svg: z.string().nullable(),
    }),
  ),
})

export type RecipeSummary = z.infer<typeof recipeSummarySchema>
export type Recipe = z.infer<typeof recipeSchema>

const listSchema = z.object({ data: z.array(recipeSummarySchema) }).transform((answer) => answer.data)
const oneSchema = z.object({ data: recipeSchema }).transform((answer) => answer.data)

export function listRecipes(appliance: Appliance | null = null, client: ApiClient = api): Promise<RecipeSummary[]> {
  const suffix = appliance === null ? '' : `?appliance=${appliance}`
  return client.request(`/api/recipes${suffix}`, { schema: listSchema })
}

export function fetchRecipe(id: string, client: ApiClient = api): Promise<Recipe> {
  return client.request(`/api/recipes/${encodeURIComponent(id)}`, { schema: oneSchema })
}

/** Writes a recipe by hand (owner only); `body` is built by `toPayload` (pwa/recipes/draft.ts). */
export function createRecipe(body: Record<string, unknown>, client: ApiClient = api): Promise<Recipe> {
  return client.request('/api/recipes', { method: 'POST', body, schema: oneSchema })
}

export function archiveRecipe(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/recipes/${encodeURIComponent(id)}/archive`, { method: 'POST', schema: z.object({ data: recipeSummarySchema }) }).then(() => undefined)
}

/** Asks the server to push when this step timer ends (ADR 0055). `seconds` is what is left, the server sets the end time. */
export function startCookTimer(timer: { recipeId: string; position: number; seconds: number; amount: number | null }, client: ApiClient = api): Promise<void> {
  const body: Record<string, unknown> = { recipe_id: timer.recipeId, position: timer.position, seconds: Math.max(1, Math.round(timer.seconds)) }
  if (timer.amount !== null && Number.isFinite(timer.amount) && timer.amount > 0) body.amount = timer.amount
  return client.request('/api/recipes/timers', { method: 'POST', body, schema: z.object({ data: z.object({ scheduled: z.literal(true) }) }) }).then(() => undefined)
}

/** Pause or reset: the push for this step timer is cancelled. */
export function stopCookTimer(timer: { recipeId: string; position: number }, client: ApiClient = api): Promise<void> {
  return client.request('/api/recipes/timers', { method: 'DELETE', body: { recipe_id: timer.recipeId, position: timer.position } })
}
