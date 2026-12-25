import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import { exampleDevices, exampleHouse, exampleList, exampleSource } from '../demo/example'
import HouseView from '../HouseView.vue'
import type { HouseDevices } from '../model/devices'
import type { HouseSceneEvents } from '../scene/view'

/** jsdom has no WebGL: the scene is replaced by a record of what the page asks of it. */
const fake = vi.hoisted(() => ({ show: vi.fn(), update: vi.fn(), resize: vi.fn(), nudge: vi.fn(), stay: vi.fn(), furnish: vi.fn(), edit: vi.fn(), arrange: vi.fn(), toward: vi.fn((x: number, y: number) => [x, y]), dispose: vi.fn(), events: null as HouseSceneEvents | null, broken: false }))
vi.mock('../scene/HouseScene', () => ({
  HouseScene: class {
    show = fake.show
    update = fake.update
    resize = fake.resize
    nudge = fake.nudge
    stay = fake.stay
    furnish = fake.furnish
    edit = fake.edit
    arrange = fake.arrange
    toward = fake.toward
    dispose = fake.dispose
    constructor(_canvas: unknown, _names: unknown, _model: unknown, events: HouseSceneEvents) {
      if (fake.broken) throw new Error('no WebGL')
      fake.events = events
    }
  },
}))

const stored = { uploaded_at: '2026-12-22T10:00:00Z', model: exampleHouse() }
const quiet: Routes = {
  'GET /api/house/devices': [200, { data: null }],
  'GET /api/house/live': [200, { data: { connected: false, live: false, error: null, value: null } }] }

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
    localStorage.clear()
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
    expect(fake.show).toHaveBeenLastCalledWith({ level: 0, room: null, cut: null, device: null }, undefined)
    expect(wrapper.get('h1').text()).toBe('Begane grond')

    fake.events?.tap('room:werkkamer')
    await flushPromises()
    expect(fake.show).toHaveBeenLastCalledWith({ level: 0, room: 'werkkamer', cut: null, device: null }, undefined)

    // Escape closes the panel first, then the room, then the level.
    await wrapper.get('.stage').trigger('keydown', { key: 'Escape' })
    await wrapper.get('.stage').trigger('keydown', { key: 'Escape' })
    expect(fake.show).toHaveBeenLastCalledWith({ level: 0, room: null, cut: null, device: null }, undefined)
    await wrapper.get('.stage').trigger('keydown', { key: 'Escape' })
    expect(fake.show).toHaveBeenLastCalledWith({ level: null, room: null, cut: null, device: null }, undefined)

    wrapper.unmount()
    expect(fake.dispose).toHaveBeenCalledOnce()
  })

  it('says what is estimated', async () => {
    const { wrapper } = await open({ 'GET /api/house/model': [200, { data: stored }] })
    await wrapper.findAll('button').find((b) => b.text() === 'Uitleg')?.trigger('click')
    expect(wrapper.get('[data-panel=info]').text()).toContain('Maten van de werkkamer.')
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

  describe('with the devices of Home Assistant', () => {
    const routes = async (change: (states: Awaited<ReturnType<ReturnType<typeof exampleSource>['states']>>) => void = () => undefined): Promise<Routes> => {
      const states = await exampleSource().states()
      change(states)
      return {
        'GET /api/house/model': [200, { data: stored }],
        'GET /api/house/devices': [200, { data: { status: 'ready', error: null, devices: exampleList() } }],
        'GET /api/house/states': [200, { data: states }],
        'GET /api/house/history': [200, { data: { status: 'pending', fetched_at: null, start: '2026-12-21T23:00:00Z', end: '2026-12-22T23:00:00Z', series: {} } }],
      }
    }

    it('shows a tapped device next to its object and hands live values to the scene', async () => {
      const { wrapper } = await open(await routes())
      await vi.waitFor(() => {
        expect(fake.update).toHaveBeenCalled()
      })
      expect(wrapper.get('.state').text()).toContain('Live · Sam thuis, Robin weg')
      await wrapper.get('nav button[aria-label="Begane grond"]').trigger('click')
      fake.show.mockClear()
      fake.events?.tap('device:koelkast')
      await flushPromises()
      // What is tapped is in the picture already, so the camera stays where it is.
      expect(fake.show).not.toHaveBeenCalled()
      expect(fake.stay).toHaveBeenLastCalledWith('koelkast')
      expect(wrapper.get('[data-panel="device:koelkast"]').text()).toMatch(/Koelkast.*W/)
      expect(wrapper.find('[data-line="device:koelkast"]').exists()).toBe(true)
      wrapper.unmount()
    })

    it('takes a new house file by itself, but not while someone uses the page', async () => {
      vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] })
      const all = await routes()
      const { wrapper } = await open(all)
      const later = { uploaded_at: '2026-12-22T11:00:00Z', model: { ...exampleHouse(), name: 'Nieuw huis' } }
      stubFetch({ ...quiet, ...all, 'GET /api/house/model': [200, { data: later }], 'GET /api/house/devices': [200, { data: { status: 'ready', error: null, devices: exampleList(), house_at: later.uploaded_at } }] })
      await vi.advanceTimersByTimeAsync(50_000)
      window.dispatchEvent(new Event('pointerdown'))
      await vi.advanceTimersByTimeAsync(12_000)
      expect(wrapper.get('h1').text()).toBe('Voorbeeldhuis')
      await vi.advanceTimersByTimeAsync(61_000)
      expect(wrapper.get('h1').text()).toBe('Nieuw huis')
      wrapper.unmount()
      vi.useRealTimers()
    })

    it('never shows an old value as live', async () => {
      const { wrapper } = await open(await routes((s) => {
        s.live = false
        s.error = 'unreachable'
      }))
      await vi.waitFor(() => {
        expect(wrapper.get('.state').text()).toMatch(/Home Assistant is niet bereikbaar.*Laatste stand van/)
      })
      expect(wrapper.find('.overview').exists()).toBe(false)
      for (const name of [/^Weer openen/, /^Energie openen/]) await wrapper.findAll('button').find((b) => name.test(b.attributes('aria-label') ?? ''))?.trigger('click')
      expect(wrapper.get('[data-panel=energy]').text()).toContain('Het verbruik is nu niet te berekenen')
      expect(wrapper.get('[data-panel=energy]').text()).toContain('Niet live')
      expect(wrapper.get('[data-panel=weather]').text()).toContain('niet beschikbaar')
      wrapper.unmount()
    })

    it('lists the devices with their state when 3D does not work', async () => {
      fake.broken = true
      const { wrapper } = await open(await routes())
      await vi.waitFor(() => {
        expect(wrapper.text()).toContain('Rookmelder keuken')
      })
      await wrapper.findAll('.row').find((r) => r.text().includes('Leeslamp'))?.trigger('click')
      expect(wrapper.text()).toContain('Helderheid')
      wrapper.unmount()
    })
  })

  describe('in the example', () => {
    const start = async () => {
      const { wrapper } = await open({}, { example: true })
      await vi.waitFor(() => {
        expect(fake.update).toHaveBeenCalled()
      })
      const click = async (text: string) => {
        await wrapper.findAll('button').find((b) => b.text().includes(text))?.trigger('click')
        await flushPromises()
      }
      return { wrapper, click }
    }

    it('opens calm: no panels, and one line that opens the overview', async () => {
      const { wrapper } = await start()
      expect(wrapper.findAll('[data-panel]')).toHaveLength(0)
      const line = wrapper.get('.overview')
      expect(line.text()).toMatch(/^1 aandachtspunt · \d+ dingen aan$/)
      await line.trigger('click')
      expect(line.attributes('aria-expanded')).toBe('true')
      const panel = wrapper.get('[data-panel=overview]')
      expect(panel.text()).toMatch(/Let op.*Afstandsbediening.*Batterij bijna leeg.*Staat aan.*Lampen.*Leeslamp.*Wasmachine.*Klaar om.*Overig verbruik.*Geen contact.*Logeerlamp/s)
      await panel.findAll('.row').find((r) => r.text().includes('Wasmachine'))?.trigger('click')
      expect(wrapper.find('[data-panel="device:wasmachine"]').exists()).toBe(true)
      // The line belongs to the outside, not to a floor.
      expect(wrapper.find('.overview').exists()).toBe(false)
      wrapper.unmount()
    })

    it('keeps a lamp in the overview after it was switched off there', async () => {
      const { wrapper } = await start()
      await wrapper.get('.overview').trigger('click')
      const lamp = () => wrapper.get('[data-panel=overview] [role=switch][aria-label^="Leeslamp"]')
      const count = () => wrapper.get('[data-panel=overview] summary .count').text()
      const before = Number.parseInt(count())
      expect(lamp().attributes('aria-checked')).toBe('true')
      await lamp().trigger('click')
      await vi.waitFor(() => {
        expect(lamp().attributes('aria-checked')).toBe('false')
      }, 8000)
      expect(count()).toBe(`${String(before - 1)} aan`)
      wrapper.unmount()
    }, 10_000)

    it('has Indelen on a phone on a level and under Uitleg outside, and keeps the panel open when a tablet is turned', async () => {
      const size = (width: number, height: number) => {
        vi.stubGlobal('innerWidth', width)
        vi.stubGlobal('innerHeight', height)
      }
      size(430, 800)
      const { wrapper, click } = await start()
      const names = () => wrapper.findAll('.extra button').map((b) => b.text())
      expect(names()).not.toContain('Indelen')
      await click('Uitleg')
      await wrapper.get('[data-panel=info] .arrange').trigger('click')
      expect(wrapper.find('[data-panel=place]').exists()).toBe(true)
      wrapper.unmount()

      const inside = await start()
      await inside.click('Begane grond')
      await inside.click('Indelen')
      expect(inside.wrapper.find('[data-panel=place]').exists()).toBe(true)
      inside.wrapper.unmount()

      size(1024, 1366)
      const tablet = await start()
      expect(tablet.wrapper.get('.stage').classes()).toContain('tall')
      await tablet.click('Uitleg')
      expect(tablet.wrapper.find('[data-panel=info]').exists()).toBe(true)
      tablet.wrapper.unmount()
    })

    it('goes to a device that is chosen in the list', async () => {
      const { wrapper } = await start()
      await wrapper.get('button[aria-label="Apparaten"]').trigger('click')
      const row = wrapper.findAll('[data-panel="list"] button').find((b) => b.text().includes('Koelkast'))
      await row?.trigger('click')
      expect(fake.show).toHaveBeenLastCalledWith({ level: 0, room: 'keuken', cut: null, device: 'koelkast' }, undefined)
      expect(fake.stay).not.toHaveBeenCalled()
      wrapper.unmount()
    })

    it('switches a lamp with the second tap, and shows the old state until it is confirmed', async () => {
      const { wrapper } = await start()
      fake.events?.tap('device:leeslamp')
      await flushPromises()
      const power = () => wrapper.get('[data-panel="device:leeslamp"] [role=switch]')
      expect(power().attributes('aria-checked')).toBe('true')
      fake.events?.tap('device:leeslamp')
      await flushPromises()
      expect(wrapper.get('[data-panel="device:leeslamp"]').text()).toContain('Bezig')
      expect(power().attributes('aria-checked')).toBe('true')
      await vi.waitFor(() => {
        expect(power().attributes('aria-checked')).toBe('false')
      }, 8000)
      wrapper.unmount()
    }, 10_000)

    it('asks first before a deep fryer goes on', async () => {
      const { wrapper, click } = await start()
      fake.events?.tap('device:frituurpan')
      await flushPromises()
      const panel = () => wrapper.get('[data-panel="device:frituurpan"]')
      await panel().get('[role=switch]').trigger('click')
      expect(panel().text()).toContain('Frituurpan aanzetten?')
      expect(panel().text()).not.toContain('Bezig')
      await click('Nee')
      expect(panel().text()).not.toContain('aanzetten?')
      expect(panel().get('[role=switch]').attributes('aria-checked')).toBe('false')
      // Neither does a second tap in the picture switch it.
      fake.events?.tap('device:frituurpan')
      await flushPromises()
      expect(wrapper.text()).not.toContain('Bezig')
      wrapper.unmount()
    })

    it('moves a chosen device in the edit mode, and undoes it', async () => {
      const { wrapper, click } = await start()
      await wrapper.get('nav button[aria-label="Begane grond"]').trigger('click')
      await click('Indelen')
      fake.events?.tap('device:leeslamp')
      await flushPromises()
      const place = () => (fake.furnish.mock.lastCall?.[0] as HouseDevices | undefined)?.devices.find((d) => d.id === 'leeslamp')
      const [x = 0, y = 0] = exampleDevices().devices.find((d) => d.id === 'leeslamp')?.at ?? []
      await wrapper.get('canvas').trigger('keydown', { key: 'ArrowRight' })
      expect(place()?.at[0]).toBeCloseTo(x + 0.05, 2)
      expect(place()?.at[1]).toBeCloseTo(y, 2)
      await click('Ongedaan maken')
      expect(place()?.at[0]).toBeCloseTo(x, 2)
      wrapper.unmount()
    })
  })

  describe('with furniture that can be moved', () => {
    const piece = { id: 'bank', name: 'Bank', kind: 'sofa' as const, groups: ['bank'], at: [1, 1] as [number, number], turn: 0, size: [2, 0.9, 0.8] as [number, number, number], spare: false }
    const [level] = exampleHouse().levels

    it('moves a piece in the edit mode, compares with the real room, and undoes it', async () => {
      const { wrapper } = await open({}, { example: true })
      const click = async (text: string): Promise<void> => {
        await wrapper.findAll('button').find((b) => b.text() === text)?.trigger('click')
        await flushPromises()
      }
      await vi.waitFor(() => { expect(fake.events).not.toBeNull() })
      fake.events?.furnished([{ name: 'Woonkamer', level: level?.id ?? '', pieces: [piece], plan: undefined }])
      await click('Indelen')
      // From outside there is no room yet: the devices come first, and the furniture says where it is.
      await click('Meubels')
      await click('Woonkamer')
      expect(fake.show.mock.lastCall?.[0]).toMatchObject({ level: 0 })
      fake.events?.tap('piece:bank')
      await flushPromises()
      expect(fake.edit.mock.lastCall?.[0]).toMatchObject({ on: true, furniture: true, piece: 'bank' })
      await wrapper.get('canvas').trigger('keydown', { key: 'ArrowRight' })
      expect(fake.arrange.mock.lastCall?.[0]).toMatchObject({ 'piece-bank': { spot: { at: [1.05, 1, 0] } } })
      fake.events?.moved({ kind: 'piece', id: 'bank', pose: { at: [2, 1.5], turn: 0 } })
      await flushPromises()
      expect(fake.arrange.mock.lastCall?.[0]).toMatchObject({ 'piece-bank': { spot: { at: [2, 1.5, 0] } } })
      await click('Zoals nu')
      expect(fake.arrange.mock.lastCall?.[0]).toEqual({})
      await click('Proef')
      expect(fake.arrange.mock.lastCall?.[0]).toMatchObject({ 'piece-bank': { spot: { at: [2, 1.5, 0] } } })
      await click('Ongedaan maken')
      expect(fake.arrange.mock.lastCall?.[0]).toEqual({})
      wrapper.unmount()
    })

    it('has no furniture tab without lifelike rooms', async () => {
      const { wrapper } = await open({}, { example: true })
      await vi.waitFor(() => { expect(fake.events).not.toBeNull() })
      await wrapper.findAll('button').find((b) => b.text() === 'Indelen')?.trigger('click')
      await flushPromises()
      expect(wrapper.text()).not.toContain('Meubels')
      wrapper.unmount()
    })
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
