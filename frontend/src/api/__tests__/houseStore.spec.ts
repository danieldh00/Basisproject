import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { logout } from '../auth'
import { fingerprint, forgetHouse, keep, readKept } from '../houseStore'

const signedIn = vi.hoisted(() => ({ user: null as { id: string } | null }))
vi.mock('@/session', () => ({ session: signedIn }))

/** jsdom has no IndexedDB: just enough of it to keep one table per database. */
function fakeIndexedDB(bases: Map<string, Map<string, unknown>>) {
  const answer = (result: unknown) => {
    const request = { result, onsuccess: null as (() => void) | null, onupgradeneeded: null as (() => void) | null }
    queueMicrotask(() => {
      request.onupgradeneeded?.()
      request.onsuccess?.()
    })
    return request
  }
  return {
    open(name: string) {
      const table = bases.get(name) ?? new Map<string, unknown>()
      bases.set(name, table)
      return answer({
        objectStoreNames: { contains: () => false },
        createObjectStore: vi.fn(),
        close: vi.fn(),
        transaction: () => ({ objectStore: () => ({ get: (key: string) => answer(table.get(key)), put: (value: unknown, key: string) => answer(table.set(key, value)) }) }),
      })
    },
    deleteDatabase: (name: string) => answer(bases.delete(name)),
  }
}

describe('what the house keeps on this device', () => {
  const bases = new Map<string, Map<string, unknown>>()
  const bytes = (...values: number[]): ArrayBuffer => new Uint8Array(values).buffer

  beforeEach(() => {
    bases.clear()
    signedIn.user = null
    vi.resetModules()
    vi.stubGlobal('indexedDB', fakeIndexedDB(bases))
    URL.createObjectURL = vi.fn(() => 'blob:picture')
  })
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('gives back only what belongs to the same key', async () => {
    const [one, other] = await Promise.all([fingerprint('house one'), fingerprint('house two')])
    expect(one).not.toBe(other)
    await keep('light', one ?? '', bytes(1, 2, 3))
    expect(await readKept('light', one ?? '')).toEqual(new Uint8Array([1, 2, 3]))
    expect(await readKept('light', other ?? '')).toBeNull()
    expect(await readKept('picture', one ?? '')).toBeNull()
  })

  it('goes on without storage', async () => {
    vi.stubGlobal('indexedDB', undefined)
    await keep('light', 'a', bytes(1))
    expect(await readKept('light', 'a')).toBeNull()
    expect(() => { forgetHouse() }).not.toThrow()
  })

  it('is gone after signing out', async () => {
    await keep('picture', 'user-a', bytes(1))
    await logout({ request: vi.fn().mockResolvedValue(undefined), bytes: vi.fn(), setAuthFailureHandler: vi.fn() })
    expect(bases.has('house')).toBe(false)
    expect(await readKept('picture', 'user-a')).toBeNull()
  })

  it('shows the picture to the person it was made for and to nobody else', async () => {
    const { keepPicture, lastPicture, loadPicture } = await import('@/huis/picture')
    const picture = { arrayBuffer: () => Promise.resolve(bytes(1)) } as Blob
    await keepPicture(picture)
    expect(bases.size).toBe(0)

    signedIn.user = { id: 'user-a' }
    await keepPicture(picture)
    await loadPicture()
    expect(lastPicture.value).toMatch(/^data:image\/jpeg;base64,/)

    signedIn.user = { id: 'user-b' }
    await loadPicture()
    expect(lastPicture.value).toBeNull()

    signedIn.user = null
    await loadPicture()
    expect(lastPicture.value).toBeNull()
  })
})
