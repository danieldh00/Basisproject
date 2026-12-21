import { afterEach, beforeEach, describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiError } from '../errors'
import { fetchShoppingListStatus, fetchShoppingLists, pollSettings, removeShoppingList, saveShoppingList, sendToShoppingList } from '../shoppingList'

const token = '0193a1c2-7d4e-7f00-8a00-0000000000aa'
const configured = { data: { configured: true, url: 'http://192.168.1.10:3100', token_hint: '6789' } }
const lists = [{ entity_id: 'todo.boodschappen', name: 'Boodschappen', open_count: 3 }]

describe('shoppingList api', () => {
  const original = { ...pollSettings }

  beforeEach(() => {
    pollSettings.everyMs = 0
    pollSettings.maxTries = 3
  })
  afterEach(() => {
    Object.assign(pollSettings, original)
  })

  it('reads, saves and removes the connection; a missing token is not sent', async () => {
    const api = fakeApi({
      'GET /api/shopping-list': [200, configured],
      'PUT /api/shopping-list': [200, configured],
      'DELETE /api/shopping-list': [200, { data: { configured: false, url: null, token_hint: null } }],
    })
    expect((await fetchShoppingListStatus(api)).token_hint).toBe('6789')
    expect((await saveShoppingList({ url: 'http://192.168.1.10:3100', token: null }, api)).configured).toBe(true)
    expect((await saveShoppingList({ url: 'http://192.168.1.10:3100', token: 'abcdefghijklmnop' }, api)).configured).toBe(true)
    expect((await removeShoppingList(api)).configured).toBe(false)
  })

  it('queues the lists call and polls until the worker has an answer', async () => {
    const api = fakeApi({
      'POST /api/shopping-list/lists': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'done', data: lists } }],
    })
    expect(await fetchShoppingLists(api)).toEqual(lists)
  })

  it('keeps polling while pending and gives up after the maximum number of tries', async () => {
    const api = fakeApi({
      'POST /api/shopping-list/lists': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'pending' } }],
    })
    const failure = await fetchShoppingLists(api).catch((e: unknown) => e)
    expect(failure).toBeInstanceOf(ApiError)
    expect((failure as ApiError).status).toBe(504)
  })

  it('sends items and returns what the list app did with them', async () => {
    const api = fakeApi({
      'POST /api/shopping-list/items': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'done', data: { added: 1, reopened: 0, skipped: ['Ui'] } } }],
    })
    const result = await sendToShoppingList({ list: 'todo.boodschappen', source: 'Pulled pork', items: [{ name: 'Ui', quantity: 2, unit: null }] }, api)
    expect(result).toEqual({ added: 1, reopened: 0, skipped: ['Ui'], stores: {} })
  })

  it('reads a PHP empty map (`[]`) and a filled map of shops', async () => {
    for (const [stores, expected] of [[[], {}], [{ Slager: 2 }, { Slager: 2 }]] as const) {
      const api = fakeApi({
        'POST /api/shopping-list/items': [202, { data: { token } }],
        [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'done', data: { added: 1, reopened: 0, skipped: [], stores } } }],
      })
      const result = await sendToShoppingList({ list: 'todo.boodschappen', source: 'x', items: [{ name: 'Ui', quantity: 2, unit: null }] }, api)
      expect(result.stores).toEqual(expected)
    }
  })

  it('passes on the 502 message of the server and refuses an answer in the wrong shape', async () => {
    const refused = fakeApi({
      'POST /api/shopping-list/lists': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [502, { message: 'De boodschappenlijst weigert het token.', code: 'shopping_list_unavailable' }],
    })
    const failure = await fetchShoppingLists(refused).catch((e: unknown) => e)
    expect(failure).toBeInstanceOf(ApiError)
    expect((failure as ApiError).status).toBe(502)

    const odd = fakeApi({
      'POST /api/shopping-list/lists': [202, { data: { token } }],
      [`GET /api/shopping-list/results/${token}`]: [200, { data: { status: 'done', data: [{ nope: true }] } }],
    })
    await expect(fetchShoppingLists(odd)).rejects.toThrow('Unexpected shopping list answer')
  })
})
