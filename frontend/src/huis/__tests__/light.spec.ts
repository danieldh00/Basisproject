import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

import { stubFetch } from '@/__tests__/fake-api'
import { fetchHouseLight, type LightJob } from '@/api/houseLight'

import LightWork from '../LightWork.vue'
import { lightNote } from '../model/lightWork'
import { useLightWork } from '../useLightWork'

const job = (more: Partial<LightJob> = {}): LightJob => ({ room: 'eerste-verdieping', state: 'running', progress: 0.429, seconds_left: 2000, stalled: false, started_at: '2026-12-24T15:10:00Z', finished_at: null, ...more })
const none = new Set<string>()

describe('the light that the server computes', () => {
  it('says how far it is, about how long it takes and that the light is not exact yet', () => {
    const note = lightNote([job({ room: 'zolder', state: 'queued', progress: 0 }), job()], none)
    expect(note).toMatchObject({ tone: 'busy', title: 'Licht uitrekenen · 42%', percent: 42 })
    expect(note?.lines).toEqual(['Eerste verdieping', 'Nog ongeveer 35 minuten', 'Begonnen om 16:10', 'Daarna: Zolder', 'Tot die tijd is het licht in deze kamer een benadering.'])
  })

  it.each([[60, 'Nog een paar minuten'], [300, 'Nog ongeveer 5 minuten'], [3500, 'Nog ongeveer 1 uur'], [5400, 'Nog ongeveer 1,5 uur'], [7100, 'Nog ongeveer 2 uur']])('rounds %i seconds to "%s"', (seconds, text) => {
    expect(lightNote([job({ seconds_left: seconds })], none)?.lines).toContain(text)
  })

  it('tells what waits, what stands still and what failed, and is silent about what is done', () => {
    expect(lightNote([job({ state: 'queued', progress: 0 })], none)).toMatchObject({ tone: 'busy', title: 'Licht wordt zo uitgerekend', percent: null })
    expect(lightNote([job({ stalled: true })], none)).toMatchObject({ tone: 'trouble', title: 'Licht uitrekenen ligt stil' })
    expect(lightNote([job({ state: 'failed' })], none)).toMatchObject({ tone: 'trouble', title: 'Licht uitrekenen is mislukt' })
    expect(lightNote([job({ state: 'placed' }), job({ state: 'outdated' })], none)).toBeNull()
    expect(lightNote([job({ state: 'placed' })], new Set(['eerste-verdieping']))).toMatchObject({ tone: 'ready', title: 'Nieuw licht staat klaar' })
  })

  it('is folded until somebody opens it', () => {
    const note = lightNote([job()], none)
    if (note === null) throw new Error('no note')
    const wrapper = mount(LightWork, { props: { note } })
    expect(wrapper.get('details').attributes('open')).toBeUndefined()
    expect(wrapper.get('summary').text()).toBe('Licht uitrekenen · 42%')
    expect(wrapper.get('progress').attributes('value')).toBe('42')
  })

  it('reads the answer of the server', async () => {
    stubFetch({ 'GET /api/house/light': [200, { data: [job()] }] })
    expect(await fetchHouseLight()).toEqual([job()])
    vi.unstubAllGlobals()
  })

  describe('while the page is open', () => {
    let answer: LightJob[] = []
    const renew = vi.fn()
    const start = () => {
      let work: ReturnType<typeof useLightWork> | null = null
      const wrapper = mount(defineComponent({
        setup() {
          work = useLightWork(() => Promise.resolve(answer), renew)
          return () => h('p', work?.note.value?.title)
        },
      }))
      return wrapper
    }
    const later = async (ms: number) => {
      await vi.advanceTimersByTimeAsync(ms)
      await flushPromises()
    }
    beforeEach(() => {
      vi.useFakeTimers()
      renew.mockClear()
    })
    afterEach(() => {
      vi.useRealTimers()
    })

    it('takes the new light by itself, but not under the finger of somebody', async () => {
      answer = [job()]
      const wrapper = start()
      await later(3000)
      expect(wrapper.text()).toBe('Licht uitrekenen · 42%')
      window.dispatchEvent(new Event('pointermove'))
      answer = [job({ state: 'placed', progress: 1 })]
      await later(15_000)
      expect(wrapper.text()).toBe('Nieuw licht staat klaar')
      expect(renew).not.toHaveBeenCalled()
      await later(15_000)
      expect(renew).toHaveBeenCalledOnce()
      wrapper.unmount()
    })

    it('does not load the page again for light that was there already', async () => {
      answer = [job({ state: 'placed', progress: 1 })]
      const wrapper = start()
      await later(200_000)
      expect(wrapper.text()).toBe('')
      expect(renew).not.toHaveBeenCalled()
      wrapper.unmount()
    })
  })
})
