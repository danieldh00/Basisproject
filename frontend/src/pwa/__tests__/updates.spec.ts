import { afterEach, beforeEach, expect, it, vi } from 'vitest'

import { claimCachedData } from '../updates'

/** A shared device: what somebody else left on it goes when another person signs in. */
beforeEach(() => {
  localStorage.clear()
})
afterEach(() => {
  vi.unstubAllGlobals()
})

it('removes the kept house of somebody else, and keeps your own', async () => {
  const deleteDatabase = vi.fn()
  vi.stubGlobal('indexedDB', { deleteDatabase })
  await claimCachedData('one')
  deleteDatabase.mockClear()

  await claimCachedData('one')
  expect(deleteDatabase).not.toHaveBeenCalled()
  await claimCachedData('two')
  expect(deleteDatabase).toHaveBeenCalledExactlyOnceWith('house')
})
