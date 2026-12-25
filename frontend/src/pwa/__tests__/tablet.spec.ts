import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, nextTick } from 'vue'

import { isIos, SPLIT, useMedia } from '../tablet'

const IPAD = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15'

describe('tablet', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('recognises an iPad, which says it is a Mac, by its touch screen', () => {
    vi.stubGlobal('navigator', { userAgent: IPAD, maxTouchPoints: 5 })
    expect(isIos()).toBe(true)
    vi.stubGlobal('navigator', { userAgent: IPAD, maxTouchPoints: 0 })
    expect(isIos()).toBe(false)
    vi.stubGlobal('navigator', { userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)', maxTouchPoints: 5 })
    expect(isIos()).toBe(true)
  })

  it('follows the window when the iPad turns, and stops listening afterwards', async () => {
    const listeners = new Set<() => void>()
    const media = { matches: false, addEventListener: (_: string, run: () => void) => listeners.add(run), removeEventListener: (_: string, run: () => void) => listeners.delete(run) }
    vi.stubGlobal('matchMedia', () => media)
    const wrapper = mount(defineComponent({ setup: () => ({ split: useMedia(SPLIT) }), template: '<p>{{ split }}</p>' }))
    expect(wrapper.text()).toBe('false')
    media.matches = true
    listeners.forEach((run) => { run() })
    await nextTick()
    expect(wrapper.text()).toBe('true')
    wrapper.unmount()
    expect(listeners.size).toBe(0)
  })
})
