import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { reloadOnStaleBuild } from '../staleBuild'

/** A tab from before an update of the server asks for a file that no longer exists. */
beforeEach(() => {
  sessionStorage.clear()
})
afterEach(() => {
  vi.restoreAllMocks()
})

const gone = 'Failed to fetch dynamically imported module: https://example.com/assets/TasksView-old.js'

async function start(message: string) {
  const load = vi.fn()
  const router = createRouter({
    history: createMemoryHistory('/app/'),
    routes: [
      { path: '/', component: { template: '<p />' } },
      { path: '/taken', component: () => Promise.reject(new TypeError(message)) },
      { path: '/ideeen', component: { template: '<p />' } },
    ],
  })
  reloadOnStaleBuild(router, load)
  await router.push('/')
  const open = (path: string): Promise<unknown> => router.push(path).catch(() => undefined)
  return { load, open }
}

it('loads the address that was asked for as a whole page, once', async () => {
  const { load, open } = await start(gone)
  await open('/taken?status=open')
  expect(load).toHaveBeenCalledExactlyOnceWith('/app/taken?status=open')
  // Still not there after loading again: something else is wrong.
  await open('/taken?status=open')
  expect(load).toHaveBeenCalledTimes(1)

  // Another screen that opens fine makes it ready for a next update.
  await open('/ideeen')
  await open('/taken?status=open')
  expect(load).toHaveBeenCalledTimes(2)
})

it('leaves every other error, and a browser without a connection, alone', async () => {
  const other = await start('x is not a function')
  await other.open('/taken')
  expect(other.load).not.toHaveBeenCalled()

  vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false)
  const offline = await start(gone)
  await offline.open('/taken')
  expect(offline.load).not.toHaveBeenCalled()
})
