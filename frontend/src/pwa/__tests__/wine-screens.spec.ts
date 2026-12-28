import { flushPromises, mount } from '@vue/test-utils'
import type { Component } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { createWine, openBottle, rateWine, saveQuiz, uploadWinePhoto, type Taste, type Wine } from '@/api/wines'

import NewWineView from '../views/NewWineView.vue'
import QuizView from '../views/QuizView.vue'
import TasteView from '../views/TasteView.vue'
import WineView from '../views/WineView.vue'
import WinesView from '../views/WinesView.vue'

const wine: Wine = {
  id: '3f1c2d4e-5a6b-4c7d-8e9f-0a1b2c3d4e5f',
  name: 'Cannubi',
  producer: 'Marchesi di Barolo',
  vintage: 2018,
  kind: 'red',
  grapes: ['Nebbiolo'],
  region: 'Piemonte',
  country: 'Italië',
  alcohol_pct: 14.5,
  bottles: 2,
  location: null,
  drink_from: 2020,
  drink_until: 2040,
  drink_status: 'now',
  serving_temp_c: 17,
  price_cents: 3500,
  body: 5,
  acidity: 4,
  tannin: 5,
  sweetness: 1,
  oak: 3,
  fruit: null,
  aromas: ['kers'],
  pairs_with: 'Gebraden vlees',
  tasting_notes: null,
  notes: null,
  sources: ['https://example.org/barolo'],
  estimated: ['drink_until'],
  verdict: null,
  would_rebuy: null,
  impressions: [],
  rated_at: null,
  image: { status: 'none', source_url: null, error: null },
  archived_at: null,
  created_at: '2026-12-19T10:00:00Z',
  updated_at: '2026-12-19T10:00:00Z',
}

const empty = { like: [], avoid: [] }
const taste: Taste = {
  based_on: 4,
  liked: 3,
  ok: 0,
  disliked: 1,
  confidence: 'preliminary',
  traits: [{ trait: 'body', liked: 2, disliked: 4.5, consistent: true }],
  kinds: { like: ['red'], avoid: [] },
  grapes: empty,
  regions: empty,
  aromas: empty,
  impressions: empty,
  price: { typical_cents: 1200, max_cents: 1800 },
  buy: [{ id: wine.id, name: 'Cannubi', producer: null, vintage: 2018 }],
  skip: [],
  quiz: null,
}

vi.mock('@/api/wines', async (original) => ({
  ...(await original<typeof import('@/api/wines')>()),
  listWines: vi.fn(() => Promise.resolve([wine, { ...wine, id: '4f1c2d4e-5a6b-4c7d-8e9f-0a1b2c3d4e5f', name: 'Chablis', kind: 'white', bottles: 0 }])),
  fetchWine: vi.fn(() => Promise.resolve(wine)),
  fetchTaste: vi.fn(() => Promise.resolve(taste)),
  fetchRecipesForWine: vi.fn(() => Promise.resolve({ wine, matches: [], skipped: 0 })),
  rateWine: vi.fn(() => Promise.resolve({ ...wine, verdict: 'liked', updated_at: '2026-12-20T10:00:00Z' })),
  fetchQuiz: vi.fn(() => Promise.resolve({
    questions: [
      { id: 'coffee', text: 'Hoe drink je je koffie?', multiple: false, options: [{ id: 'black', label: 'Zwart' }, { id: 'milk', label: 'Met melk' }] },
      { id: 'kinds', text: 'Welke soorten?', multiple: true, options: [{ id: 'red', label: 'Rood' }, { id: 'white', label: 'Wit' }] },
    ],
    answers: null,
    result: null,
    taken_at: null,
  })),
  saveQuiz: vi.fn(() => Promise.resolve({ questions: [], answers: {}, result: null, taken_at: null })),
  createWine: vi.fn(() => Promise.resolve(wine)),
  uploadWinePhoto: vi.fn(() => Promise.resolve({ ...wine, image: { status: 'ready', source_url: 'upload:1', error: null }, updated_at: '2026-12-20T12:00:00Z' })),
  openBottle: vi.fn(() => Promise.resolve({ ...wine, bottles: 1, updated_at: '2026-12-20T10:00:00Z' })),
}))

vi.mock('../recipes/photo', () => ({ shrinkPhoto: vi.fn(() => Promise.resolve('QUJD')) }))

async function mountAt(component: Component, path: string, props: Record<string, unknown> = {}) {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/wijn', name: 'wines', component: page },
      { path: '/wijn/smaak', name: 'taste', component: page },
      { path: '/wijn/quiz', name: 'quiz', component: page },
      { path: '/wijn/nieuw', name: 'wine-new', component: page },
      { path: '/wijn/:id', name: 'wine', component: page },
      { path: '/recepten/:id', name: 'recipe', component: page },
    ],
  })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { props, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('wine screens', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('lists the cellar with bottle counts and filters by kind', async () => {
    const wrapper = await mountAt(WinesView, '/wijn')
    expect(wrapper.text()).toContain('1 wijnen in de kelder, 2 flessen')
    expect(wrapper.text()).toContain('geschatte waarde € 70')
    expect(wrapper.text()).toContain('Cannubi 2018')
    expect(wrapper.text()).not.toContain('Chablis')

    const history = wrapper.findAll('button').find((button) => button.text().startsWith('Gedronken en gescand'))
    await history?.trigger('click')
    expect(wrapper.text()).toContain('Chablis')
    expect(wrapper.text()).not.toContain('Cannubi')
  })

  it('shows the profile in plain words and saves a verdict with one tap', async () => {
    const wrapper = await mountAt(WineView, `/wijn/${wine.id}`, { id: wine.id })
    expect(wrapper.text()).toContain('Volheid')
    expect(wrapper.text()).toContain('geschat')
    expect(wrapper.text()).toContain('Nu te drinken, tot 2040')
    expect(wrapper.text()).not.toContain('Fruit')

    await wrapper.findAll('button').find((button) => button.text() === 'Lekker')?.trigger('click')
    await flushPromises()
    expect(rateWine).toHaveBeenCalledWith(wine.id, { verdict: 'liked', would_rebuy: null, impressions: [] }, expect.anything())
    expect(wrapper.text()).toContain('Zou ik weer kopen')
  })

  it('offers a web search for the wine', async () => {
    const wrapper = await mountAt(WineView, `/wijn/${wine.id}`, { id: wine.id })
    const link = wrapper.findAll('a').find((candidate) => candidate.text() === 'Zoek online')
    expect(link?.attributes('href')).toBe('https://www.google.com/search?q=Cannubi%202018%20Marchesi%20di%20Barolo%20wijn')
    expect(link?.attributes('target')).toBe('_blank')
  })

  it('saves the quiz answers, single and multiple', async () => {
    const wrapper = await mountAt(QuizView, '/wijn/quiz')
    const save = wrapper.findAll('button').find((button) => button.text().startsWith('Opslaan'))
    expect(save?.attributes('disabled')).toBeDefined()

    await wrapper.findAll('button').find((button) => button.text() === 'Zwart')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Met melk')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Rood')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Wit')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Rood')?.trigger('click')
    expect(save?.text()).toContain('2 van 2 beantwoord')

    await save?.trigger('click')
    await flushPromises()
    expect(saveQuiz).toHaveBeenCalledWith({ coffee: 'milk', kinds: ['white'] }, expect.anything())
  })

  it('adds a wine by hand with a photo and only the filled fields', async () => {
    const wrapper = await mountAt(NewWineView, '/wijn/nieuw')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Wijn opslaan')
    await save?.trigger('click')
    expect(wrapper.text()).toContain('Geef de wijn een naam.')
    expect(createWine).not.toHaveBeenCalled()

    await wrapper.find('#w-name').setValue('  Rioja Reserva ')
    await save?.trigger('click')
    expect(wrapper.text()).toContain('Kies wat voor wijn het is.')

    await wrapper.findAll('button').find((button) => button.text() === 'Rood')?.trigger('click')
    // A price that cannot be read is said at the field, not left out (B-180).
    await wrapper.find('#w-price').setValue('twaalf')
    await save?.trigger('click')
    expect(wrapper.get('#w-price-error').text()).toContain('Vul een bedrag in')
    expect(createWine).not.toHaveBeenCalled()
    await wrapper.find('#w-price').setValue('€ 12,50')
    expect(wrapper.find('#w-price-error').exists()).toBe(false)
    await wrapper.find('#w-bottles').setValue('3')
    const file = new File(['x'], 'fles.jpg', { type: 'image/jpeg' })
    const input = wrapper.find('#w-photo')
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.find('img.hero').exists()).toBe(true)

    await save?.trigger('click')
    await flushPromises()
    expect(createWine).toHaveBeenCalledWith({ name: 'Rioja Reserva', kind: 'red', bottles: 3, price_cents: 1250, image: 'QUJD' }, expect.anything())
  })

  it('adds a photo to an existing wine and shows it', async () => {
    const wrapper = await mountAt(WineView, `/wijn/${wine.id}`, { id: wine.id })
    expect(wrapper.find('img.bottle').exists()).toBe(false)
    expect(wrapper.text()).toContain('Foto toevoegen')

    const input = wrapper.find('#wine-photo')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'fles.jpg', { type: 'image/jpeg' })], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(uploadWinePhoto).toHaveBeenCalledWith(wine.id, 'QUJD', expect.anything())
    expect(wrapper.find('img.bottle').exists()).toBe(true)
    expect(wrapper.text()).toContain('Andere foto')
  })

  it('asks twice before opening a bottle', async () => {
    const wrapper = await mountAt(WineView, `/wijn/${wine.id}`, { id: wine.id })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Fles openen')
    await button?.trigger('click')
    expect(openBottle).not.toHaveBeenCalled()
    await button?.trigger('click')
    await flushPromises()
    expect(openBottle).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('1 fles')
  })

  it('writes the taste profile as sentences, marked preliminary', async () => {
    const wrapper = await mountAt(TasteView, '/wijn/smaak')
    expect(wrapper.text()).toContain('Je houdt van lichte wijnen.')
    expect(wrapper.text()).toContain('Minder voor jou: volle wijnen.')
    expect(wrapper.text()).toContain('Voorlopig')
    expect(wrapper.text()).toContain('Rood')
    expect(wrapper.text()).toContain('€ 12')
  })
})
