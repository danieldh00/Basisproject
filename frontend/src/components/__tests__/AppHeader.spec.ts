import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import AppHeader from '../AppHeader.vue'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/', name: 'home', component: { template: '<div />' } }],
  })
}

describe('AppHeader', () => {
  it('renders a labelled main navigation with the active page marked', async () => {
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Hoofdmenu')
    const active = wrapper.get('.nav-link')
    expect(active.text()).toBe('Overzicht')
    expect(active.attributes('aria-current')).toBe('page')
  })
})
