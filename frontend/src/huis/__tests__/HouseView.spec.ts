import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import { exampleHouse } from '../demo/example'
import HouseView from '../HouseView.vue'
import type { HouseSceneEvents } from '../scene/HouseScene'

/** jsdom has no WebGL: the scene is replaced by a record of what the page asks of it. */
const fake = vi.hoisted(() => ({ show: vi.fn(), resize: vi.fn(), nudge: vi.fn(), dispose: vi.fn(), events: null as HouseSceneEvents | null, broken: false }))
vi.mock('../scene/HouseScene', () => ({
  HouseScene: class {
    show = fake.show
    resize = fake.resize
    nudge = fake.nudge
    dispose = fake.dispose
    constructor(_canvas: unknown, _model: unknown, events: HouseSceneEvents) {
      if (fake.broken) throw new Error('no WebGL')
      fake.events = events
    }
  },
}))

const stored = { uploaded_at: '2026-12-22T10:00:00Z', model: exampleHouse() }
const quiet: Routes = { 'GET /api/house/live': [200, { data: { connected: false, live: false, error: null, value: null } }] }

async function open(routes: Routes, props = {}) {
  const calls = stubFetch({ ...quiet, ...routes })
  const wrapper = mount(HouseView, { props, global: { stubs: { RouterLink: true } } })
  await vi.waitFor(async () => {
    await flushPromises()
    expect(wrapper.text()).not.toContain('Laden…')
  })
  await flushPromises()
  return { calls, wrapper }
}

describe('HouseView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    fake.broken = false
    vi.stubGlobal('ResizeObserver', class { observe = vi.fn(); disconnect = vi.fn() })
    vi.stubGlobal('matchMedia', () => ({ matches: false }))
  })
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('opens a level, then a room with its size, and goes back step by step', async () => {
    const { wrapper } = await open({ 'GET /api/house/model': [200, { data: stored }] })
    await vi.waitFor(() => {
      expect(fake.events).not.toBeNull()
    })
    expect(wrapper.get('h1').text()).toBe('Voorbeeldhuis')

    await wrapper.get('nav button[aria-label="Begane grond"]').trigger('click')
    expect(fake.show).toHaveBeenLastCalledWith({ level: 0, room: null }, undefined)
    expect(wrapper.get('h1').text()).toBe('Begane grond')

    fake.events?.room('werkkamer')
    await flushPromises()
    expect(wrapper.get('.info').text()).toMatch(/Werkkamer.*3,6 × 3,7 m.*Maten geschat/)

    await wrapper.get('.stage').trigger('keydown', { key: 'Escape' })
    expect(fake.show).toHaveBeenLastCalledWith({ level: 0, room: null }, undefined)
    await wrapper.get('.stage').trigger('keydown', { key: 'Escape' })
    expect(fake.show).toHaveBeenLastCalledWith({ level: null, room: null }, undefined)

    wrapper.unmount()
    expect(fake.dispose).toHaveBeenCalledOnce()
  })

  it('says what is estimated', async () => {
    const { wrapper } = await open({ 'GET /api/house/model': [200, { data: stored }] })
    await wrapper.get('button[aria-controls="huis-schattingen"]').trigger('click')
    expect(wrapper.get('#huis-schattingen').text()).toContain('Maten van de werkkamer.')
    wrapper.unmount()
  })

  it('shows the rooms as a list when 3D does not work', async () => {
    fake.broken = true
    const { wrapper } = await open({ 'GET /api/house/model': [200, { data: stored }] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('kan het 3D-huis niet tonen')
    })
    expect(wrapper.text()).toContain('Woonkamer')
    wrapper.unmount()
  })

  it('points to the settings without a house file, and refuses a broken one', async () => {
    const none = await open({ 'GET /api/house/model': [200, { data: null }] })
    expect(none.wrapper.get('a').attributes('href')).toBe('/instellingen/koppelingen/home-assistant')
    none.wrapper.unmount()
    const broken = await open({ 'GET /api/house/model': [200, { data: { ...stored, model: { version: 1 } } }] })
    expect(broken.wrapper.find('[role=alert]').exists()).toBe(true)
    broken.wrapper.unmount()
  })

  it('shows the example without asking the server for the house', async () => {
    const { calls, wrapper } = await open({}, { example: true })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Verzonnen voorbeeldhuis')
    })
    expect(calls).toHaveLength(0)
    wrapper.unmount()
  })
})
