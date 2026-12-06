import { describe, expect, it } from 'vitest'

import { fetchStatus } from '../status'

function fakeFetch(status: number, body: unknown): typeof fetch {
  return () => Promise.resolve(new Response(JSON.stringify(body), { status }))
}

describe('fetchStatus', () => {
  it('returns the parsed status when the API answers ok', async () => {
    await expect(fetchStatus(fakeFetch(200, { status: 'ok', version: '0.0.0' }))).resolves.toEqual({
      status: 'ok',
      version: '0.0.0',
    })
  })

  it('rejects on a non-2xx response', async () => {
    await expect(fetchStatus(fakeFetch(500, {}))).rejects.toThrow('HTTP 500')
  })

  it('rejects when the body has an unexpected shape', async () => {
    await expect(fetchStatus(fakeFetch(200, { status: 'down' }))).rejects.toThrow('unexpected shape')
  })
})
