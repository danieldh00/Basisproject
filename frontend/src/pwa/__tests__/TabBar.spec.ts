import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const current = vi.hoisted(() => ({ role: 'owner' }))

vi.mock('@/session', () => ({ session: { get user() { return { role: current.role } } } }))
vi.mock('../state', () => ({ hasPart: () => true }))

import TabBar from '../components/TabBar.vue'

const Stub = { template: '<div />' }

async function mountBar(role: string) {
  current.role = role
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['start', 'projects', 'reports', 'recipes', 'lists', 'capture', 'more', 'wines', 'status'].map((name) => ({ path: `/${name}`, name, component: Stub })),
  })
  await router.push('/start')
  await router.isReady()
  return { wrapper: mount(TabBar, { global: { plugins: [router] } }), router }
}

describe('TabBar quick menu', () => {
  beforeEach(() => {
    current.role = 'owner'
  })

  it('opens a menu with the wine cellar for the owner and closes it on navigation', async () => {
    const { wrapper, router } = await mountBar('owner')
    expect(wrapper.find('[role="menu"]').exists()).toBe(false)
    const more = wrapper.get('button.tab')
    await more.trigger('click')
    expect(more.attributes('aria-expanded')).toBe('true')
    expect(wrapper.findAll('[role="menuitem"]').map((i) => i.text())).toEqual(['Wijnkelder', 'Status', 'Account en meldingen'])
    await router.push('/more')
    await wrapper.vm.$nextTick()
    expect(wrapper.find('[role="menu"]').exists()).toBe(false)
  })

  it('closes the menu on a tap outside the bar', async () => {
    const { wrapper } = await mountBar('owner')
    await wrapper.get('button.tab').trigger('click')
    expect(wrapper.find('[role="menu"]').exists()).toBe(true)
    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    await wrapper.vm.$nextTick()
    expect(wrapper.find('[role="menu"]').exists()).toBe(false)
  })

  it('offers the own wine cellar to a recipes account', async () => {
    const { wrapper } = await mountBar('recipes')
    await wrapper.get('button.tab').trigger('click')
    expect(wrapper.text()).toContain('Wijnkelder')
  })

  it('does not offer the wine cellar to a member', async () => {
    const { wrapper } = await mountBar('member')
    await wrapper.get('button.tab').trigger('click')
    expect(wrapper.text()).not.toContain('Wijnkelder')
  })
})
