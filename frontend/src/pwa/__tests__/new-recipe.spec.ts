import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { createRecipe, type Recipe } from '@/api/recipes'

import NewRecipeView from '../views/NewRecipeView.vue'

vi.mock('@/api/recipes', async (original) => ({
  ...(await original<typeof import('@/api/recipes')>()),
  createRecipe: vi.fn(() => Promise.resolve({ id: '0193a1c2-7d4e-7f00-8a00-000000000009' } as Recipe)),
}))

async function mountWizard() {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/recepten/nieuw', name: 'recipe-new', component: page },
      { path: '/recepten/:id', name: 'recipe', component: page },
    ],
  })
  await router.push('/recepten/nieuw')
  await router.isReady()
  const wrapper = mount(NewRecipeView, { global: { plugins: [router] } })
  return { wrapper, router }
}

describe('new recipe wizard', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('does not go on while a step is incomplete, and says why', async () => {
    const { wrapper } = await mountWizard()
    await wrapper.get('button.primary').trigger('click')
    expect(wrapper.get('.problems').text()).toContain('Geef het recept een titel.')
    expect(wrapper.get('h1').text()).toBe('Basis')
  })

  it('walks through the four steps and saves with a photo link', async () => {
    const { wrapper, router } = await mountWizard()
    await wrapper.get('#r-title').setValue('Pulled pork')
    await wrapper.get('button.primary').trigger('click')
    expect(wrapper.get('h1').text()).toBe('Ingrediënten')
    await wrapper.get('[aria-label="Naam ingrediënt 1"]').setValue('Varkensschouder')
    await wrapper.get('button.primary').trigger('click')
    expect(wrapper.get('h1').text()).toBe('Stappen')
    await wrapper.get('[aria-label="Tekst stap 1"]').setValue('Roken.')
    await wrapper.get('button.primary').trigger('click')
    expect(wrapper.get('h1').text()).toBe('Foto')

    await wrapper.findAll('.segmented button')[1]?.trigger('click')
    await wrapper.get('#r-url').setValue('https://example.com/pork.jpg')
    await wrapper.get('button.primary').trigger('click')
    await flushPromises()

    expect(createRecipe).toHaveBeenCalledOnce()
    expect(vi.mocked(createRecipe).mock.calls[0]?.[0]).toMatchObject({ title: 'Pulled pork', image_url: 'https://example.com/pork.jpg', ingredients: [{ name: 'Varkensschouder' }], steps: [{ body: 'Roken.' }] })
    expect(router.currentRoute.value.name).toBe('recipe')
  })
})
