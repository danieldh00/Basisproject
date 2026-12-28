import { flushPromises, mount } from '@vue/test-utils'
import type { Component } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fetchRecipe, startCookTimer, stopCookTimer, type Recipe, type RecipeSummary } from '@/api/recipes'

import CookBanner from '../components/CookBanner.vue'
import { activeCookSession, beginCook, endCook, mayBeginCook } from '../recipes/cookSession'
import { clearCachedData } from '../updates'
import CookView from '../views/CookView.vue'
import RecipeListView from '../views/RecipeListView.vue'
import RecipeView from '../views/RecipeView.vue'
import RecipesView from '../views/RecipesView.vue'

const summary: RecipeSummary = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  appliance: 'kamado',
  title: 'Pulled pork',
  summary: null,
  heat_source: 'ceramic',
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

const recipe: Recipe = {
  ...summary,
  notes: null,
  ingredients: [
    { name: 'Varkensschouder', quantity: 1800, unit: 'g', scales: true, note: null, step: 2 },
    { name: 'Houtskool', quantity: 150, unit: 'g', scales: false, note: null, step: 1 },
    { name: 'Zout', quantity: null, unit: null, scales: true, note: null, step: 3 },
  ],
  steps: [
    { position: 1, body: 'Kamado aansteken.', timer_seconds: null, timer_scales: false, heat_level: null, temperature_c: 110, done_when: null, illustration_svg: null },
    { position: 2, body: 'Schouder roken.', timer_seconds: 3600, timer_scales: true, heat_level: 4, temperature_c: null, done_when: 'Korst is donker.', illustration_svg: '<svg viewBox="0 0 1 1"><circle r="1"/></svg>' },
    { position: 3, body: 'Laten rusten.', timer_seconds: null, timer_scales: false, heat_level: null, temperature_c: null, done_when: null, illustration_svg: null },
  ],
}

vi.mock('@/api/recipes', async (original) => ({
  ...(await original<typeof import('@/api/recipes')>()),
  listRecipes: vi.fn(() => Promise.resolve([summary])),
  fetchRecipe: vi.fn(() => Promise.resolve(recipe)),
  archiveRecipe: vi.fn(() => Promise.resolve()),
  startCookTimer: vi.fn(() => Promise.resolve()),
  stopCookTimer: vi.fn(() => Promise.resolve()),
}))

vi.mock('@/api/wines', async (original) => ({
  ...(await original<typeof import('@/api/wines')>()),
  fetchWinesForRecipe: vi.fn(() => Promise.resolve({ recipe: summary, matches: [], skipped: 0 })),
}))

function makeRouter() {
  const page = { template: '<div />' }
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'start', component: page },
      { path: '/recepten', name: 'recipes', component: page },
      { path: '/recepten/nieuw', name: 'recipe-new', component: page },
      { path: '/wijn', name: 'wines', component: page },
      { path: '/recepten/:appliance', name: 'recipe-list', component: page },
      { path: '/recepten/:id', name: 'recipe', component: page },
      { path: '/recepten/:id/koken', name: 'cook', component: page },
    ],
  })
}

async function mountAt(component: Component, path: string, props: Record<string, unknown>) {
  const router = makeRouter()
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { props, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, router }
}

describe('recipe screens', () => {
  beforeEach(() => {
    endCook()
    vi.clearAllMocks()
  })

  it('shows a tile per device with its number of recipes', async () => {
    const { wrapper } = await mountAt(RecipesView, '/recepten', {})
    expect(wrapper.findAll('li')).toHaveLength(5)
    expect(wrapper.text()).toContain('Kamado')
    expect(wrapper.text()).toMatch(/\b1 recept\b/)
    expect(wrapper.text()).toContain('Sauzen')
  })

  it('lists the recipes of one device', async () => {
    const { wrapper } = await mountAt(RecipeListView, '/recepten/kamado', { appliance: 'kamado' })
    expect(wrapper.text()).toContain('Pulled pork')
    expect(wrapper.text()).toContain('12 uur')
  })

  it('shows the photo only when the recipe has one', async () => {
    const { wrapper } = await mountAt(RecipeView, `/recepten/${recipe.id}`, { id: recipe.id })
    expect(wrapper.get('img.hero').attributes('src')).toContain(`/api/recipes/${recipe.id}/image?v=`)
  })

  it('scales the ingredients with the amount stepper, and only the lines that scale', async () => {
    const { wrapper, router } = await mountAt(RecipeView, `/recepten/${recipe.id}`, { id: recipe.id })
    expect(wrapper.text()).toContain('1,8 kg')

    await wrapper.get('[aria-label="Meer"]').trigger('click')
    await wrapper.get('[aria-label="Meer"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('.amount').text()).toBe('2 kg')
    const lines = wrapper.findAll('.ingredients li').map((line) => line.text())
    expect(lines[0]).toContain('2 kg')
    expect(lines[1]).toContain('150 g')
    expect(lines[2]).toContain('naar smaak')
    expect(router.currentRoute.value.query.n).toBe('2000')

    await wrapper.get('button.link').trigger('click')
    expect(wrapper.get('.amount').text()).toBe('1,8 kg')
  })

  it('asks twice before archiving', async () => {
    const { archiveRecipe } = await import('@/api/recipes')
    const { wrapper } = await mountAt(RecipeView, `/recepten/${recipe.id}`, { id: recipe.id })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Archiveren')
    expect(button).toBeDefined()
    await button?.trigger('click')
    expect(archiveRecipe).not.toHaveBeenCalled()
    await button?.trigger('click')
    await flushPromises()
    expect(archiveRecipe).toHaveBeenCalledTimes(1)
  })

  it('cooks one step at a time with the next step as a preview and a scaled timer', async () => {
    const { wrapper, router } = await mountAt(CookView, `/recepten/${recipe.id}/koken?n=3600&s=1`, { id: recipe.id })

    expect(wrapper.text()).toContain('Schouder roken.')
    expect(wrapper.text()).toContain('Stand 4 van 9')
    expect(wrapper.text()).toContain('Korst is donker.')
    expect(wrapper.text()).toContain('Straks · stap 3')
    expect(wrapper.text()).toContain('Laten rusten.')
    // 1 hour at twice the weight grows with the square root of 2: 85 minutes.
    expect(wrapper.get('output').text()).toBe('1:25:00')
    // Ingredients of this step with the scaled amount (1800 g at twice the weight = 3,6 kg), and of the next step as a hint.
    expect(wrapper.get('.needed').text()).toContain('Varkensschouder')
    expect(wrapper.get('.needed').text()).toContain('3,6 kg')
    expect(wrapper.get('.soon').text()).toContain('Nodig: Zout naar smaak')
    // The words of the step choose a picture of the app, also when the recipe came with a drawing.
    expect(wrapper.get('img.picture').attributes('src')).toContain('step-grill-roast')

    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Volgende')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.s).toBe('2')
  })

  it('shows the drawing of the recipe when no picture fits the step, and nothing without one', async () => {
    const steps = recipe.steps.map((step, index) => ({ ...step, body: 'Bel een vriend.', illustration_svg: index === 0 ? '<svg viewBox="0 0 1 1"/>' : null }))
    vi.mocked(fetchRecipe).mockResolvedValue({ ...recipe, steps })
    const first = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=0`, { id: recipe.id })
    expect(first.wrapper.get('img.picture').attributes('src')).toMatch(/^data:image\/svg\+xml/)
    const second = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1`, { id: recipe.id })
    expect(second.wrapper.find('img.picture').exists()).toBe(false)
    vi.mocked(fetchRecipe).mockResolvedValue(recipe)
  })

  it('starts a timer and keeps it visible on the next step', async () => {
    const { wrapper, router } = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1`, { id: recipe.id })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Start')?.trigger('click')
    await router.replace({ query: { s: '0' } })
    await router.replace({ query: { s: '2' } })
    await flushPromises()
    expect(wrapper.text()).toContain('Timer stap 2')
    expect(wrapper.text()).toContain('Klaar')
  })

  it('asks the server for a push when a timer starts and cancels it on pause and reset', async () => {
    const { wrapper } = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1&n=3600`, { id: recipe.id })
    const press = async (label: string): Promise<void> => {
      await wrapper.findAll('button').find((candidate) => candidate.text() === label)?.trigger('click')
      await flushPromises()
    }

    await press('Start')
    expect(startCookTimer).toHaveBeenCalledWith({ recipeId: recipe.id, position: 2, seconds: 5100, amount: 3600 }, expect.anything())
    await press('Pauze')
    expect(stopCookTimer).toHaveBeenCalledWith({ recipeId: recipe.id, position: 2 }, expect.anything())
    await press('Reset')
    expect(stopCookTimer).toHaveBeenCalledTimes(2)
  })

  it('plans the push without an amount when the recipe is cooked as written', async () => {
    const { wrapper } = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1`, { id: recipe.id })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Start')?.trigger('click')
    await flushPromises()
    expect(startCookTimer).toHaveBeenCalledWith({ recipeId: recipe.id, position: 2, seconds: 3600, amount: null }, expect.anything())
  })

  it('keeps the cooking session when you leave: step, amount and timers come back, and a banner leads back', async () => {
    const first = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1&n=3600`, { id: recipe.id })
    await first.wrapper.findAll('button').find((candidate) => candidate.text() === 'Start')?.trigger('click')
    await first.wrapper.findAll('button').find((candidate) => candidate.text() === 'Volgende')?.trigger('click')
    await flushPromises()
    first.wrapper.unmount()
    expect(activeCookSession()).toMatchObject({ recipeId: recipe.id, step: 2, amount: 3600, title: 'Pulled pork' })

    // Back on the cook view without a step in the address: the saved step and amount return, the timer still runs.
    const second = await mountAt(CookView, `/recepten/${recipe.id}/koken`, { id: recipe.id })
    await flushPromises()
    expect(second.router.currentRoute.value.query).toMatchObject({ s: '2', n: '3600' })
    expect(second.wrapper.text()).toContain('Timer stap 2')
    second.wrapper.unmount()

    const banner = await mountAt(CookBanner, '/recepten', {})
    expect(banner.wrapper.text()).toContain('Pulled pork · stap 3')
    expect(banner.wrapper.get('a').attributes('href')).toContain('s=2')
    await banner.wrapper.get('button.stop').trigger('click')
    expect(activeCookSession()).toBeNull()
    expect(stopCookTimer).toHaveBeenCalledWith({ recipeId: recipe.id, position: 2 }, expect.anything())
  })

  it('restores the chosen amount at the first step too (B-040)', async () => {
    const first = await mountAt(CookView, `/recepten/${recipe.id}/koken?n=3600`, { id: recipe.id })
    first.wrapper.unmount()
    const second = await mountAt(CookView, `/recepten/${recipe.id}/koken`, { id: recipe.id })
    await flushPromises()
    expect(second.router.currentRoute.value.query).toMatchObject({ s: '0', n: '3600' })
    second.wrapper.unmount()
  })

  it('signals the end of a timer once, also after coming back', async () => {
    const vibrate = vi.fn()
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator) as Navigator, { vibrate }))
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] })
    try {
      beginCook(recipe.id, null).timers[2] = { endsAt: Date.now() + 1000, left: null }
      for (let visit = 0; visit < 2; visit++) {
        const { wrapper } = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1`, { id: recipe.id })
        vi.advanceTimersByTime(3000)
        await flushPromises()
        wrapper.unmount()
      }
      expect(vibrate).toHaveBeenCalledTimes(1)
    } finally {
      vi.useRealTimers()
      vi.unstubAllGlobals()
    }
  })

  it('asks before another recipe ends the one on the stove', () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
    expect(mayBeginCook(recipe.id)).toBe(true)
    beginCook(recipe.id, null)
    expect(mayBeginCook(recipe.id)).toBe(true)
    expect(confirm).not.toHaveBeenCalled()
    expect(mayBeginCook('55555555-5555-4555-8555-555555555555')).toBe(false)
    expect(confirm).toHaveBeenCalledTimes(1)
    confirm.mockRestore()
  })

  it('does not keep the screen on when the view closed before the browser answered', async () => {
    const release = vi.fn(() => Promise.resolve())
    let answer: (lock: { release: typeof release }) => void = () => undefined
    const request = vi.fn(() => new Promise((resolve) => { answer = resolve }))
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator) as Navigator, { wakeLock: { request } }))
    const { wrapper } = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1`, { id: recipe.id })
    expect(request).toHaveBeenCalledTimes(1)
    wrapper.unmount()
    answer({ release })
    await flushPromises()
    expect(release).toHaveBeenCalledTimes(1)
    vi.unstubAllGlobals()
  })

  it('forgets the cooking session at sign-out', async () => {
    beginCook(recipe.id, null)
    await clearCachedData()
    expect(activeCookSession()).toBeNull()
  })

  it('shows the ingredients that a step names when the recipe has no step links', async () => {
    const plain: Recipe = {
      ...recipe,
      ingredients: recipe.ingredients.map((line) => ({ ...line, step: null })),
      steps: recipe.steps.map((candidate) => (candidate.position === 2 ? { ...candidate, body: 'Roken en met zout bestrooien.' } : candidate)),
    }
    vi.mocked(fetchRecipe).mockResolvedValue(plain)
    const { wrapper } = await mountAt(CookView, `/recepten/${recipe.id}/koken?s=1`, { id: recipe.id })
    await flushPromises()
    expect(wrapper.get('.needed').text()).toContain('Zout')
    expect(wrapper.get('.needed').text()).not.toContain('Houtskool')
    vi.mocked(fetchRecipe).mockResolvedValue(recipe)
  })
})
