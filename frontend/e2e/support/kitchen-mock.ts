import type { Page } from '@playwright/test'

/** Mocked recipes and wines (ADR 0054, 0066): made-up data, enough to fill the screens of a tablet. */
const recipeId = (n: number): string => `0193a1c2-7d4e-7f00-a000-${String(n).padStart(12, '0')}`
const wineId = (n: number): string => `0193a1c2-7d4e-7f00-a100-${String(n).padStart(12, '0')}`
export const RECIPE = recipeId(1)
export const WINE = wineId(1)

const STAMP = '2026-12-20T10:00:00Z'
const PHOTO = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 200"><rect width="320" height="200" fill="#d6a06a"/><circle cx="160" cy="105" r="70" fill="#7c2d12"/></svg>'
const DRAWING = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 180"><rect width="320" height="180" fill="#fff7ed"/><rect x="80" y="70" width="160" height="70" rx="12" fill="#c2410c"/></svg>'

const summary = (n: number, title: string, appliance: string) => ({
  id: recipeId(n),
  appliance,
  title,
  summary: 'Zacht vlees in een donkere saus, met wortel en ui.',
  heat_source: 'ceramic',
  scale_by: 'weight',
  scale_amount: 1000,
  scale_label: 'Rundvlees',
  total_minutes: 210,
  temperature_c: null,
  has_image: true,
  pairing: { richness: 4, acidity: 2, spice: 1, sweetness: 1, protein: 'red_meat', hint: 'Een volle rode wijn past hier goed bij.' },
  archived_at: null,
  created_at: STAMP,
  updated_at: STAMP,
})
const recipes = [
  summary(1, 'Stoofvlees met wortel en laurier', 'le_creuset'),
  summary(2, 'Uiensoep', 'le_creuset'),
  summary(3, 'Coq au vin', 'le_creuset'),
  summary(4, 'Risotto met paddenstoelen', 'le_creuset'),
  summary(5, 'Pulled pork', 'kamado'),
]
const ingredient = (name: string, quantity: number | null, unit: string | null, step: number) => ({ name, quantity, unit, scales: true, step, note: null })
const step = (position: number, body: string, extra: Record<string, unknown> = {}) => ({ position, body, timer_seconds: null, timer_scales: false, heat_level: null, temperature_c: null, done_when: null, illustration_svg: DRAWING, ...extra })
const recipe = {
  ...recipes[0],
  notes: 'Een dag later is het nog lekkerder.',
  ingredients: [
    ingredient('Runderlappen', 1000, 'g', 1),
    ingredient('Roomboter', 50, 'g', 1),
    ingredient('Uien', 3, 'stuks', 2),
    ingredient('Winterwortel', 400, 'g', 2),
    ingredient('Runderbouillon', 750, 'ml', 3),
    ingredient('Laurier', 3, 'blaadjes', 3),
    ingredient('Zout', null, null, 3),
  ],
  steps: [
    step(1, 'Bak het vlees in porties rondom bruin in de boter.', { heat_level: 8, timer_seconds: 480, done_when: 'Alle kanten zijn donkerbruin.' }),
    step(2, 'Fruit de ui en de wortel in dezelfde pan.', { heat_level: 5, timer_seconds: 300 }),
    step(3, 'Schenk de bouillon erbij, voeg laurier toe en laat zachtjes stoven.', { heat_level: 2, timer_seconds: 9000, done_when: 'Het vlees valt uit elkaar.' }),
  ],
}

const wine = (n: number, name: string, kind: string, bottles: number) => ({
  id: wineId(n),
  name,
  producer: 'Domein Voorbeeld',
  vintage: 2021,
  kind,
  grapes: ['Syrah'],
  region: 'Rhône',
  country: 'Frankrijk',
  alcohol_pct: 13.5,
  bottles,
  location: 'Rek 2',
  drink_from: 2024,
  drink_until: 2029,
  drink_status: 'now',
  serving_temp_c: 17,
  price_cents: 1495,
  body: 4,
  acidity: 3,
  tannin: 3,
  sweetness: 1,
  oak: 2,
  fruit: 4,
  aromas: ['bramen', 'peper'],
  pairs_with: 'Stoofvlees en wild.',
  tasting_notes: null,
  notes: null,
  sources: ['https://example.com/wijn'],
  estimated: [],
  verdict: 'liked',
  would_rebuy: true,
  impressions: ['full'],
  rated_at: STAMP,
  image: { status: 'none', source_url: null, error: null },
  archived_at: null,
  created_at: STAMP,
  updated_at: STAMP,
})
const wines = [wine(1, 'Heuvelrood', 'red', 3), wine(2, 'Kustwit', 'white', 2), wine(3, 'Kelderrood', 'red', 1)]
const match = { score: 88, good: [], bad: [] }
const some = (like: string[]) => ({ like, avoid: [] })
const taste = {
  based_on: 9,
  liked: 6,
  ok: 2,
  disliked: 1,
  confidence: 'reliable',
  traits: [{ trait: 'body', liked: 4, disliked: 2, consistent: true }],
  kinds: some(['red']),
  grapes: some(['Syrah']),
  regions: some(['Rhône']),
  aromas: some(['bramen']),
  impressions: some(['full']),
  price: { typical_cents: 1500, max_cents: 2500 },
  buy: wines.slice(0, 2).map(({ id, name, producer, vintage }) => ({ id, name, producer, vintage })),
  skip: [],
  quiz: null,
}
const quiz = {
  questions: [{ id: 'coffee', text: 'Hoe drink je je koffie?', multiple: false, options: [{ id: 'black', label: 'Zwart' }, { id: 'milk', label: 'Met melk' }] }],
  answers: null,
  result: null,
  taken_at: null,
}

/** Call after `mockApi`: a later route wins. */
export async function mockKitchen(page: Page): Promise<void> {
  const answers: [RegExp, unknown][] = [
    [/\/api\/recipes$/, recipes],
    [/\/api\/recipes\/[0-9a-f-]{36}$/, recipe],
    [/\/api\/recipes\/[0-9a-f-]{36}\/wines$/, { recipe: recipes[0], matches: [{ wine: wines[0], match }], skipped: 0 }],
    [/\/api\/wines$/, wines],
    [/\/api\/wines\/taste$/, taste],
    [/\/api\/wines\/quiz$/, quiz],
    [/\/api\/wines\/[0-9a-f-]{36}\/recipes$/, { wine: wines[0], matches: [{ recipe: recipes[0], match }], skipped: 0 }],
  ]
  for (const [path, data] of answers) await page.route((url) => path.test(url.pathname), (route) => route.fulfill({ json: { data } }))
  await page.route((url) => url.pathname === '/api/recipes' && url.searchParams.has('appliance'), (route) => {
    const appliance = new URL(route.request().url()).searchParams.get('appliance')
    return route.fulfill({ json: { data: recipes.filter((item) => item.appliance === appliance) } })
  })
  await page.route((url) => /\/api\/wines\/[0-9a-f-]{36}$/.test(url.pathname), (route) => {
    const id = new URL(route.request().url()).pathname.split('/').at(-1)
    return route.fulfill({ json: { data: wines.find((item) => item.id === id) } })
  })
  await page.route(/\/api\/recipes\/[0-9a-f-]{36}\/image/, (route) => route.fulfill({ contentType: 'image/svg+xml', body: PHOTO }))
}
