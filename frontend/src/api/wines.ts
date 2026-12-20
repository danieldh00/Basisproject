import { z } from 'zod'

import { recipeSummarySchema } from './recipes'
import { api, type ApiClient } from './http'

/**
 * Client for the wine cellar (ADR 0066). Wines are written over MCP; the app reads them, opens a bottle and saves the
 * owner's verdict. Every answer is validated against the backend contract.
 */
export const wineKinds = ['red', 'white', 'rose', 'sparkling', 'orange', 'dessert', 'fortified'] as const
export type WineKind = (typeof wineKinds)[number]

export const wineKindLabels: Record<WineKind, string> = {
  red: 'Rood',
  white: 'Wit',
  rose: 'Rosé',
  sparkling: 'Bubbels',
  orange: 'Oranje',
  dessert: 'Dessert',
  fortified: 'Versterkt',
}

export const verdicts = ['liked', 'ok', 'disliked'] as const
export type Verdict = (typeof verdicts)[number]
export const verdictLabels: Record<Verdict, string> = { liked: 'Lekker', ok: 'Gaat wel', disliked: 'Niet lekker' }

export const impressions = ['fruity', 'soft', 'light', 'full', 'sharp', 'bitter', 'sweet', 'dry', 'woody'] as const
export type Impression = (typeof impressions)[number]
export const impressionLabels: Record<Impression, string> = {
  fruity: 'Fruitig',
  soft: 'Zacht',
  light: 'Licht',
  full: 'Vol',
  sharp: 'Scherp',
  bitter: 'Bitter',
  sweet: 'Zoet',
  dry: 'Droog',
  woody: 'Houtig',
}

export const wineTraits = ['body', 'acidity', 'tannin', 'sweetness', 'oak', 'fruit'] as const
export type WineTrait = (typeof wineTraits)[number]

const utcTimestamp = z.iso.datetime()
const trait = z.number().int().min(1).max(5).nullable()

export const wineSchema = z.object({
  id: z.uuid(),
  name: z.string().min(1).max(200),
  producer: z.string().nullable(),
  vintage: z.number().int().nullable(),
  kind: z.enum(wineKinds),
  grapes: z.array(z.string()),
  region: z.string().nullable(),
  country: z.string().nullable(),
  alcohol_pct: z.number().nullable(),
  bottles: z.number().int().min(0),
  location: z.string().nullable(),
  drink_from: z.number().int().nullable(),
  drink_until: z.number().int().nullable(),
  drink_status: z.enum(['wait', 'now', 'past']).nullable(),
  serving_temp_c: z.number().int().nullable(),
  price_cents: z.number().int().nullable(),
  body: trait,
  acidity: trait,
  tannin: trait,
  sweetness: trait,
  oak: trait,
  fruit: trait,
  aromas: z.array(z.string()),
  pairs_with: z.string().nullable(),
  tasting_notes: z.string().nullable(),
  notes: z.string().nullable(),
  sources: z.array(z.string()),
  estimated: z.array(z.string()),
  verdict: z.enum(verdicts).nullable(),
  would_rebuy: z.boolean().nullable(),
  impressions: z.array(z.enum(impressions)),
  rated_at: utcTimestamp.nullable(),
  image: z.object({ status: z.enum(['none', 'pending', 'ready', 'failed']), source_url: z.string().nullable(), error: z.string().nullable() }),
  archived_at: utcTimestamp.nullable(),
  created_at: utcTimestamp,
  updated_at: utcTimestamp,
})
export type Wine = z.infer<typeof wineSchema>

const matchSchema = z.object({ score: z.number().int().min(0).max(100), good: z.array(z.string()), bad: z.array(z.string()) })
export type WineMatch = z.infer<typeof matchSchema>

const winesForRecipeSchema = z.object({
  recipe: recipeSummarySchema,
  matches: z.array(z.object({ wine: wineSchema, match: matchSchema })),
  skipped: z.number().int(),
})
const recipesForWineSchema = z.object({
  wine: wineSchema,
  matches: z.array(z.object({ recipe: recipeSummarySchema, match: matchSchema })),
  skipped: z.number().int(),
})
export type WinesForRecipe = z.infer<typeof winesForRecipeSchema>
export type RecipesForWine = z.infer<typeof recipesForWineSchema>

const likeAvoid = z.object({ like: z.array(z.string()), avoid: z.array(z.string()) })
const namedWine = z.object({ id: z.uuid(), name: z.string(), producer: z.string().nullable(), vintage: z.number().int().nullable() })

export const tasteSchema = z.object({
  based_on: z.number().int(),
  liked: z.number().int(),
  ok: z.number().int(),
  disliked: z.number().int(),
  confidence: z.enum(['none', 'preliminary', 'reliable']),
  traits: z.array(z.object({ trait: z.enum(wineTraits), liked: z.number().nullable(), disliked: z.number().nullable(), consistent: z.boolean() })),
  kinds: likeAvoid,
  grapes: likeAvoid,
  regions: likeAvoid,
  aromas: likeAvoid,
  impressions: likeAvoid,
  price: z.object({ typical_cents: z.number().int().nullable(), max_cents: z.number().int().nullable() }),
  buy: z.array(namedWine),
  skip: z.array(namedWine),
  quiz: z.object({ traits: z.array(z.object({ trait: z.enum(wineTraits), value: z.number() })), kinds: z.array(z.string()) }).nullable().default(null),
})
export type Taste = z.infer<typeof tasteSchema>

const listSchema = z.object({ data: z.array(wineSchema) }).transform((answer) => answer.data)
const oneSchema = z.object({ data: wineSchema }).transform((answer) => answer.data)

export function listWines(client: ApiClient = api): Promise<Wine[]> {
  return client.request('/api/wines', { schema: listSchema })
}

export function fetchWine(id: string, client: ApiClient = api): Promise<Wine> {
  return client.request(`/api/wines/${encodeURIComponent(id)}`, { schema: oneSchema })
}

export function fetchTaste(client: ApiClient = api): Promise<Taste> {
  return client.request('/api/wines/taste', { schema: z.object({ data: tasteSchema }).transform((answer) => answer.data) })
}

const quizSchema = z.object({
  questions: z.array(z.object({ id: z.string(), text: z.string(), multiple: z.boolean(), options: z.array(z.object({ id: z.string(), label: z.string() })) })),
  answers: z.record(z.string(), z.union([z.string(), z.array(z.string())])).nullable(),
  result: tasteSchema.shape.quiz,
  taken_at: z.string().nullable(),
})
export type Quiz = z.infer<typeof quizSchema>
export type QuizAnswers = Record<string, string | string[]>

export function fetchQuiz(client: ApiClient = api): Promise<Quiz> {
  return client.request('/api/wines/quiz', { schema: z.object({ data: quizSchema }).transform((answer) => answer.data) })
}

export function saveQuiz(answers: QuizAnswers, client: ApiClient = api): Promise<Quiz> {
  return client.request('/api/wines/quiz', { method: 'PUT', body: { answers }, schema: z.object({ data: quizSchema }).transform((answer) => answer.data) })
}

export function fetchWinesForRecipe(recipeId: string, client: ApiClient = api): Promise<WinesForRecipe> {
  return client.request(`/api/recipes/${encodeURIComponent(recipeId)}/wines`, { schema: z.object({ data: winesForRecipeSchema }).transform((answer) => answer.data) })
}

export function fetchRecipesForWine(wineId: string, client: ApiClient = api): Promise<RecipesForWine> {
  return client.request(`/api/wines/${encodeURIComponent(wineId)}/recipes`, { schema: z.object({ data: recipesForWineSchema }).transform((answer) => answer.data) })
}

export function rateWine(id: string, body: { verdict: Verdict; would_rebuy?: boolean | null; impressions?: Impression[] }, client: ApiClient = api): Promise<Wine> {
  return client.request(`/api/wines/${encodeURIComponent(id)}/verdict`, { method: 'POST', body, schema: oneSchema })
}

export function createWine(body: Record<string, unknown>, client: ApiClient = api): Promise<Wine> {
  return client.request('/api/wines', { method: 'POST', body, schema: oneSchema })
}

export function uploadWinePhoto(id: string, image: string, client: ApiClient = api): Promise<Wine> {
  return client.request(`/api/wines/${encodeURIComponent(id)}/photo`, { method: 'POST', body: { image }, schema: oneSchema })
}

export function openBottle(id: string, client: ApiClient = api): Promise<Wine> {
  return client.request(`/api/wines/${encodeURIComponent(id)}/open`, { method: 'POST', schema: oneSchema })
}
