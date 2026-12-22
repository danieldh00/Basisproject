import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { useFresh } from '../useFresh'

const page = (script: string): string => `<html><head><script type="module" src="${script}"></script></head></html>`

describe('useFresh', () => {
  afterEach(() => {
    document.head.innerHTML = ''
    vi.unstubAllGlobals()
  })

  it('sees a newer version by the name of the script, and says no when the server does not answer', async () => {
    document.head.innerHTML = '<script type="module" src="/assets/huis-a.js"></script>'
    let fresh: ReturnType<typeof useFresh> | null = null
    const wrapper = mount({ setup: () => { fresh = useFresh() }, template: '<i />' })
    const ask = async (answer: () => Promise<Response>): Promise<boolean | undefined> => {
      vi.stubGlobal('fetch', answer)
      return fresh?.outdated()
    }
    expect(await ask(() => Promise.resolve(new Response(page('/assets/huis-a.js'))))).toBe(false)
    expect(await ask(() => Promise.resolve(new Response(page('/assets/huis-b.js'))))).toBe(true)
    expect(await ask(() => Promise.resolve(new Response('', { status: 503 })))).toBe(false)
    expect(await ask(() => Promise.reject(new Error('offline')))).toBe(false)
    wrapper.unmount()
  })
})
