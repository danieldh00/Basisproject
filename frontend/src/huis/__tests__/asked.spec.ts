import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope, ref, type EffectScope } from 'vue'

import type { HistoryQuestion, HouseHistory } from '@/api/house'

import { exampleDevices, exampleSource } from '../demo/example'
import EnergyPanel from '../panels/EnergyPanel.vue'
import { useAsked } from '../useAsked'
import { useMoment } from '../useMoment'

/** Asking for history until it is complete, and what the energy panel shows meanwhile. */
interface Answer { status: 'pending' | 'ready' | 'failed'; newer: 'none' | 'coming' | 'failed'; name: string }
const ready = (name: string, newer: Answer['newer'] = 'none'): Answer => ({ status: 'ready', newer, name })
const pending: Answer = { status: 'pending', newer: 'coming', name: '' }

let scope: EffectScope
beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime('2026-12-22T12:00:00Z')
  scope = effectScope()
})
afterEach(() => {
  scope.stop()
  vi.useRealTimers()
})

describe('asking until it is there', () => {
  function start(...answers: (Answer | Error)[]) {
    const question = ref('one')
    const load = vi.fn(() => {
      const next = answers.length > 1 ? answers.shift() : answers[0]
      return next instanceof Error ? Promise.reject(next) : Promise.resolve(next ?? pending)
    })
    const asked = scope.run(() => useAsked(() => question.value, load))
    if (asked === undefined) throw new Error('scope')
    return { asked, load, question }
  }

  it('asks again shortly when newer figures are on their way, and calls them loading until then', async () => {
    const { asked, load } = start(ready('old', 'coming'), ready('new'))
    await vi.advanceTimersByTimeAsync(0)
    expect(asked.data.value?.name).toBe('old')
    expect(asked.status.value).toBe('loading')
    await vi.advanceTimersByTimeAsync(1300)
    expect(asked.data.value?.name).toBe('new')
    expect(asked.status.value).toBe('ready')
    await vi.advanceTimersByTimeAsync(60_000)
    expect(load).toHaveBeenCalledTimes(2)
  })

  it('does not flicker when the figures of a moment ago are refreshed', async () => {
    const { asked } = start(ready('first'), ready('first', 'coming'), ready('second'))
    await vi.advanceTimersByTimeAsync(5 * 60_000 + 100)
    expect(asked.status.value).toBe('ready')
    await vi.advanceTimersByTimeAsync(1300)
    expect(asked.data.value?.name).toBe('second')
  })

  it('tries again half a minute after a failure', async () => {
    const { asked, load } = start(new Error('net'), ready('back'))
    await vi.advanceTimersByTimeAsync(0)
    expect(asked.status.value).toBe('failed')
    await vi.advanceTimersByTimeAsync(29_000)
    expect(load).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(1100)
    expect(asked.status.value).toBe('ready')
  })

  it('says so when the newer figures cannot be had, and keeps the older ones', async () => {
    const { asked } = start(ready('old', 'failed'))
    await vi.advanceTimersByTimeAsync(0)
    expect(asked.status.value).toBe('failed')
    expect(asked.data.value?.name).toBe('old')
  })

  it('gives up asking every second when nothing comes', async () => {
    const { asked, load } = start(pending)
    await vi.advanceTimersByTimeAsync(30_000)
    expect(asked.status.value).toBe('failed')
    const before = load.mock.calls.length
    await vi.advanceTimersByTimeAsync(60_000)
    expect(load.mock.calls.length - before).toBeLessThanOrEqual(2)
  })
})

describe('the energy panel', () => {
  const file = exampleDevices()
  const history = async (question: HistoryQuestion, more: Partial<HouseHistory> = {}): Promise<HouseHistory> => ({ ...await exampleSource().history(question), ...more })
  async function open(load: (question: HistoryQuestion) => Promise<HouseHistory>) {
    const moment = scope.run(() => useMoment(() => Date.now(), () => null))
    if (moment === undefined) throw new Error('scope')
    const energy = { use: null, solar: null, solarToHouse: null, fromGrid: null, toGrid: null, unmeasured: null, solarAt: null }
    const wrapper = mount(EnergyPanel, { props: { file, energy: energy as never, value: () => null, load, at: Date.now(), moment, weather: null } })
    await vi.advanceTimersByTimeAsync(50)
    await flushPromises()
    return wrapper
  }

  it('never shows the figures of another period when fetching fails', async () => {
    const wrapper = await open((question) => ('period' in question && question.period === 'day' ? history(question) : Promise.reject(new Error('net'))))
    expect(wrapper.text()).toContain('Buiten')
    await wrapper.findAll('.tabs button')[2]?.trigger('click')
    await vi.advanceTimersByTimeAsync(50)
    expect(wrapper.get('[role=alert]').text()).toContain('niet op te halen')
    expect(wrapper.text()).not.toContain('Buiten')
    wrapper.unmount()
  })

  it('says until when the figures are when newer ones cannot be had', async () => {
    const wrapper = await open((question) => history(question, { newer: 'failed' }))
    expect(wrapper.get('[role=alert]').text()).toMatch(/Bijwerken lukt nu niet\.\s*Dit zijn de cijfers tot 22 dec 2026/)
    expect(wrapper.text()).toContain('Buiten')
    wrapper.unmount()
  })
})
