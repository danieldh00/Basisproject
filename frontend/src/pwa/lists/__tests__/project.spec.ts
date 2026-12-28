import { describe, expect, it } from 'vitest'

import type { ListSnapshot, Mutation, MutationBody } from '@/api/lists'

import { groupByShop, project, subtitle, suggestNames, suggestShop } from '../project'

const L = '11111111-1111-4111-8111-111111111111'
const id = (n: number): string => `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`

function base(): ListSnapshot {
  return {
    lists: [{ id: L, name: 'Boodschappen', position: 1, templates_enabled: true, stores_enabled: true, owner_id: id(99), can_manage: true, shared_with: [], open_count: 0, done_count: 0 }],
    items: {
      [L]: [
        { id: id(1), name: 'Melk', note: '', store: 'Nettorama', status: 'open', position: 1000, due_date: null, completed_at: null, version: 1 },
        { id: id(2), name: 'Gehakt', note: '', store: 'Slager', status: 'open', position: 2000, due_date: null, completed_at: null, version: 1 },
        { id: id(3), name: 'Brood', note: '', store: null, status: 'open', position: 3000, due_date: null, completed_at: null, version: 1 },
      ],
    },
    stores: { [L]: [{ id: id(10), name: 'Slager' }, { id: id(11), name: 'Nettorama' }] },
    templates: {},
    history: { [L]: [{ name: 'Melk', count: 12, last_used: '2026-12-20T10:00:00Z' }, { name: 'Melkchocolade', count: 2, last_used: '2026-12-21T10:00:00Z' }, { name: 'Havermelk', count: 5, last_used: '2026-12-19T10:00:00Z' }] },
    products: { [L]: [{ id: id(20), name: 'Gehakt', aliases: ['rundergehakt'], store: 'Slager', pack: null }] },
    synced_at: '2026-12-21T10:00:00Z',
  }
}

const m = (body: MutationBody, n: number): Mutation => ({ id: id(100 + n), ...body })

describe('project: server copy plus the queue', () => {
  it('applies queued changes on top and recounts', () => {
    const view = project(base(), [
      m({ type: 'update_item', item_id: id(1), status: 'done' }, 1),
      m({ type: 'add_item', item_id: id(4), list_id: L, name: 'Eieren', store: 'slager' }, 2),
    ])
    expect(view.lists[0]).toMatchObject({ open_count: 3, done_count: 1 })
    const added = view.items[L]?.find((item) => item.id === id(4))
    expect(added).toMatchObject({ name: 'Eieren', store: 'Slager', status: 'open' })
    expect(subtitle(view.lists[0] ?? ({} as never))).toBe('3 open · 1 afgevinkt')
  })

  it('shows an item added to an empty list whose copy has no row of items (B-038)', () => {
    const empty = { ...base(), items: {} }
    const view = project(empty, [m({ type: 'add_item', item_id: id(4), list_id: L, name: 'Melk' }, 1)])
    expect(view.items[L]?.map((item) => item.name)).toEqual(['Melk'])
    expect(view.lists[0]?.open_count).toBe(1)
  })

  it('never lets a stale server copy put a queued change back', () => {
    const stale = base()
    const queued = [m({ type: 'update_item', item_id: id(2), name: 'Gehakt 500 g' }, 1)]
    expect(project(stale, queued).items[L]?.[1]?.name).toBe('Gehakt 500 g')
  })

  it('drops queued changes on something that is gone without failing', () => {
    const view = project(base(), [m({ type: 'update_item', item_id: id(77), status: 'done' }, 1), m({ type: 'add_item', item_id: id(5), list_id: id(78), name: 'x' }, 2)])
    expect(view.items[L]).toHaveLength(3)
  })

  it('moves an item between its neighbours and clears what is ticked', () => {
    let view = project(base(), [m({ type: 'move_item', item_id: id(3), after_id: id(1) }, 1)])
    expect(view.items[L]?.map((item) => item.name)).toEqual(['Melk', 'Brood', 'Gehakt'])
    view = project(base(), [m({ type: 'move_item', item_id: id(3), after_id: null }, 1)])
    expect(view.items[L]?.[0]?.name).toBe('Brood')
    view = project(base(), [m({ type: 'update_item', item_id: id(1), status: 'done' }, 1), m({ type: 'clear_completed', list_id: L }, 2)])
    expect(view.items[L]).toHaveLength(2)
  })

  it('makes a new list at once and lets it be renamed before it was ever sent', () => {
    const view = project(base(), [m({ type: 'create_list', list_id: id(50), name: 'Klussen' }, 1), m({ type: 'rename_list', list_id: id(50), name: 'Klusjes' }, 2)])
    expect(view.lists.map((list) => list.name)).toEqual(['Boodschappen', 'Klusjes'])
    expect(subtitle(view.lists[1] ?? ({} as never))).toBe('Leeg')
  })
})

describe('suggestions and shops', () => {
  it('suggests names that start with the text first, most used first, never the exact text', () => {
    expect(suggestNames(base(), L, 'mel')).toEqual(['Melk', 'Melkchocolade', 'Havermelk'])
    expect(suggestNames(base(), L, 'melk')).toEqual(['Melkchocolade', 'Havermelk'])
    expect(suggestNames(base(), L, '')).toEqual([])
  })

  it('suggests a shop only on an exact name or alias, never fuzzy', () => {
    expect(suggestShop(base(), L, ' Gehakt ')).toBe('Slager')
    expect(suggestShop(base(), L, 'rundergehakt')).toBe('Slager')
    expect(suggestShop(base(), L, 'gehakt 500 g')).toBeNull()
    expect(suggestShop(base(), L, 'Melk')).toBe('Nettorama')
  })

  it('groups open items per shop in the order of the shops, "no shop" last', () => {
    const state = base()
    const groups = groupByShop(state, L, state.items[L] ?? [])
    expect(groups.map((group) => group.store)).toEqual(['Slager', 'Nettorama', null])
    const plain = groupByShop(state, L, [{ ...(state.items[L]?.[2] ?? ({} as never)) }])
    expect(plain).toHaveLength(1)
  })
})
