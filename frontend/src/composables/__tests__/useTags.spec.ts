import { afterEach, describe, expect, it, vi } from 'vitest'

import { resetTagsForTest, useTags } from '../useTags'

function respond(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

describe('useTags', () => {
  afterEach(() => {
    resetTagsForTest()
    vi.unstubAllGlobals()
  })

  it('tries again on the next use after a failed load', async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValueOnce(respond(500, { message: 'Serverfout' }))
      .mockResolvedValueOnce(respond(200, { data: [] }))
    vi.stubGlobal('fetch', fetchMock)

    const first = useTags()
    await vi.waitFor(() => { expect(first.error.value).not.toBeNull(); })
    const second = useTags()
    await vi.waitFor(() => { expect(second.loaded.value).toBe(true); })
    expect(fetchMock).toHaveBeenCalledTimes(2)
    expect(second.error.value).toBeNull()
  })
})
