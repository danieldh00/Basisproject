import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import HomeView from '../HomeView.vue'

const figures = { lists: { lists: 1, open_items: 3 }, tasks: { open: 6, waiting: 0 }, recipes: 1, bottles: 31, active_projects: 5, open_ideas: 0, sources: 1 }
const monitor = {
  kind: 'http',
  project: null,
  state_since: null,
  last_checked_at: '2026-12-21T05:15:00Z',
  last_ok_at: null,
  last_error: null,
  last_latency_ms: 80,
  app_version: null,
  uptime_24h: 100,
  uptime_7d: 100,
  muted_until: null,
  ssl_expires_at: null,
}
const webshop = { ...monitor, id: '11111111-1111-4111-8111-111111111111', name: 'Webshop', state: 'up' }
const working: Routes = {
  'GET /api/dashboard': [200, { data: figures }],
  'GET /api/monitors': [200, { data: [webshop] }],
  'GET /api/pwa/config': [200, { data: { enabled: true, parts: ['recipes', 'lists'] } }],
}

async function mountHome(routes: Routes) {
  stubFetch(routes)
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: HomeView },
      ...['lists', 'reports', 'projects', 'ideas', 'monitors', 'external-sources', 'settings'].map((name) => ({ path: `/${name}`, name, component: stub })),
    ],
  })
  await router.push('/')
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] } })
  await flushPromises()
  const line = (label: string) => wrapper.findAll('.tile').find((tile) => tile.get('.name').text() === label)?.get('.line')
  return { wrapper, line, labels: () => wrapper.findAll('.tile .name').map((name) => name.text()) }
}

describe('HomeView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('has a button per part with its figures', async () => {
    const { line, labels } = await mountHome(working)
    expect(labels()).toEqual(['Takenbord', 'Lijstjes', 'Recepten', 'Wijnkelder', 'Projecten', 'Ideeën', 'Status', 'Bronnen', 'Instellingen'])
    expect(line('Lijstjes')?.text()).toBe('3 open items op 1 lijstje')
    expect(line('Takenbord')?.text()).toBe('6 open taken')
    expect(line('Takenbord')?.classes()).not.toContain('hot')
    expect(line('Recepten')?.text()).toBe('1 recept')
    expect(line('Wijnkelder')?.text()).toBe('31 flessen')
    expect(line('Status')?.text()).toBe('1 applicatie, geen aandachtspunten')
  })

  it('marks what waits for the owner', async () => {
    const soon = new Date(Date.now() + 5 * 86_400_000).toISOString().replace(/\.\d{3}Z$/, 'Z')
    const blog = { ...monitor, id: '33333333-3333-4333-8333-333333333333', name: 'Blog', state: 'up', ssl_expires_at: soon }
    const one = await mountHome({ ...working, 'GET /api/dashboard': [200, { data: { ...figures, tasks: { open: 6, waiting: 2 } } }], 'GET /api/monitors': [200, { data: [webshop, blog] }] })
    expect(one.line('Takenbord')?.text()).toBe('6 open taken, 2 wachten op jou')
    expect(one.line('Takenbord')?.classes()).toContain('hot')
    expect(one.line('Status')?.text()).toBe('Blog vraagt aandacht')

    const two = await mountHome({ ...working, 'GET /api/monitors': [200, { data: [{ ...webshop, state: 'down' }, blog] }] })
    expect(two.line('Status')?.text()).toBe('2 applicaties vragen aandacht')
    expect(two.line('Status')?.classes()).toContain('hot')
  })

  it('leaves out recipes and wine when that part of the phone app is off', async () => {
    const { labels } = await mountHome({ ...working, 'GET /api/pwa/config': [200, { data: { enabled: true, parts: ['lists'] } }] })
    expect(labels()).not.toContain('Recepten')
    expect(labels()).not.toContain('Wijnkelder')
  })

  it('keeps every button working when the figures fail', async () => {
    const down: [number, unknown] = [500, { message: 'Server Error' }]
    const { wrapper, line, labels } = await mountHome({ 'GET /api/dashboard': down, 'GET /api/monitors': down, 'GET /api/pwa/config': down })
    expect(wrapper.get('[role="alert"]').text()).toContain('Cijfers laden mislukt')
    expect(labels()).toHaveLength(9)
    expect(line('Projecten')?.text()).toBe('…')
  })
})
