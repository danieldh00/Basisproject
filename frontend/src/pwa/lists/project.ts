import { toRaw } from 'vue'

import type { ListInfo, ListItem, ListSnapshot, Mutation } from '@/api/lists'

/**
 * What the phone shows: the last snapshot from the server with every mutation that still waits in the queue applied on
 * top (ADR 0073). Because the view is always "server copy + queue", a slow answer can never put a change back
 * ("springs back after saving" in the add-on) and an item that was never sent yet is simply part of the view. The rules
 * mirror ListWriter on the server, so the screen and the answer agree.
 */
export function project(base: ListSnapshot, queue: readonly Mutation[]): ListSnapshot {
  const state = structuredClone(toRaw(base))
  // A copy saved by an older version has no row for an empty list; without one an added item would not show.
  for (const list of state.lists) state.items[list.id] ??= []
  for (const mutation of queue) apply(state, mutation)
  for (const list of state.lists) {
    const items = state.items[list.id] ?? []
    list.done_count = items.filter((item) => item.status === 'done').length
    list.open_count = items.length - list.done_count
  }
  state.lists.sort((a, b) => a.position - b.position)
  return state
}

function findItem(state: ListSnapshot, id: string): { list: string; items: ListItem[]; item: ListItem } | null {
  for (const [list, items] of Object.entries(state.items)) {
    const item = items.find((candidate) => candidate.id === id)
    if (item !== undefined) return { list, items, item }
  }
  return null
}

/** The spelling of the list's own shop when the typed name is one of them ("slager" becomes "Slager"). */
function shopName(state: ListSnapshot, list: string, raw: string | null | undefined): string | null {
  const name = (raw ?? '').trim()
  if (name === '') return null
  const known = (state.stores[list] ?? []).find((store) => store.name.toLowerCase() === name.toLowerCase())
  return known?.name ?? name
}

function apply(state: ListSnapshot, m: Mutation): void {
  switch (m.type) {
    case 'create_list': {
      if (state.lists.some((list) => list.id === m.list_id)) return
      const info: ListInfo = {
        id: m.list_id,
        name: m.name.trim(),
        position: Math.max(0, ...state.lists.map((list) => list.position)) + 1,
        templates_enabled: false,
        stores_enabled: false,
        owner_id: m.list_id,
        can_manage: true,
        shared_with: [],
        open_count: 0,
        done_count: 0,
      }
      state.lists.push(info)
      state.items[m.list_id] = []
      return
    }
    case 'rename_list': {
      const list = state.lists.find((candidate) => candidate.id === m.list_id)
      if (list !== undefined) list.name = m.name.trim()
      return
    }
    case 'delete_list':
      state.lists = state.lists.filter((list) => list.id !== m.list_id)
      return
    case 'clear_completed':
      if (state.items[m.list_id] !== undefined) state.items[m.list_id] = (state.items[m.list_id] ?? []).filter((item) => item.status !== 'done')
      return
    case 'add_item': {
      const items = state.items[m.list_id]
      if (items === undefined || findItem(state, m.item_id) !== null) return
      const name = m.name.trim()
      items.push({
        id: m.item_id,
        name,
        note: (m.note ?? '').trim(),
        store: shopName(state, m.list_id, m.store),
        status: 'open',
        position: Math.max(0, ...items.map((item) => item.position)) + 1000,
        due_date: m.due_date ?? null,
        completed_at: null,
        version: 1,
      })
      bumpHistory(state, m.list_id, name)
      return
    }
    case 'update_item': {
      const found = findItem(state, m.item_id)
      if (found === null) return
      const { item, list } = found
      if (m.name !== undefined) item.name = m.name.trim()
      if (m.note !== undefined) item.note = m.note.trim()
      if ('store' in m) item.store = shopName(state, list, m.store)
      if ('due_date' in m) item.due_date = m.due_date ?? null
      if (m.status !== undefined && m.status !== item.status) {
        item.status = m.status
        item.completed_at = m.status === 'done' ? new Date().toISOString() : null
      }
      return
    }
    case 'remove_item': {
      const found = findItem(state, m.item_id)
      if (found !== null) state.items[found.list] = found.items.filter((item) => item.id !== m.item_id)
      return
    }
    case 'move_item': {
      const found = findItem(state, m.item_id)
      if (found === null) return
      const others = found.items.filter((item) => item.id !== m.item_id)
      const after = m.after_id === null ? undefined : others.find((item) => item.id === m.after_id)
      if (after !== undefined) {
        const next = others.filter((item) => item.position > after.position).map((item) => item.position)
        found.item.position = next.length === 0 ? after.position + 1000 : (after.position + Math.min(...next)) / 2
      } else {
        found.item.position = others.length === 0 ? 1000 : Math.min(...others.map((item) => item.position)) - 1000
      }
      found.items.sort((a, b) => a.position - b.position)
    }
  }
}

function bumpHistory(state: ListSnapshot, list: string, name: string): void {
  const history = (state.history[list] ??= [])
  const key = name.toLowerCase()
  const entry = history.find((candidate) => candidate.name.toLowerCase() === key)
  if (entry === undefined) history.push({ name, count: 1, last_used: new Date().toISOString() })
  else {
    entry.count += 1
    entry.last_used = new Date().toISOString()
  }
}

/** Up to five earlier names that start with what is typed, then those that contain it; most used first, then most recent. */
export function suggestNames(state: ListSnapshot, list: string, typed: string): string[] {
  const needle = typed.trim().toLowerCase()
  if (needle === '') return []
  const rank = (a: { count: number; last_used: string }, b: { count: number; last_used: string }): number => b.count - a.count || b.last_used.localeCompare(a.last_used)
  const pool = (state.history[list] ?? []).filter((entry) => entry.name.toLowerCase() !== needle)
  const starts = pool.filter((entry) => entry.name.toLowerCase().startsWith(needle)).sort(rank)
  const contains = pool.filter((entry) => !entry.name.toLowerCase().startsWith(needle) && entry.name.toLowerCase().includes(needle)).sort(rank)
  return [...starts, ...contains].slice(0, 5).map((entry) => entry.name)
}

/** The shop that goes with a typed name: exact on the trimmed lowercase name, the product's aliases included. Never fuzzy. */
export function suggestShop(state: ListSnapshot, list: string, typed: string): string | null {
  const key = typed.trim().toLowerCase()
  if (key === '') return null
  const product = (state.products[list] ?? []).find((candidate) => candidate.store !== null && (candidate.name.toLowerCase() === key || candidate.aliases.some((alias) => alias.toLowerCase() === key)))
  if (product !== undefined) return product.store
  const same = (state.items[list] ?? []).filter((item) => item.store !== null && item.name.trim().toLowerCase() === key)
  return same[same.length - 1]?.store ?? null
}

export interface ShopGroup {
  store: string | null
  items: ListItem[]
}

/**
 * Open items per shop: the shops of the list in their order, then shops that are gone but still on items, then "no shop"
 * last. Without any shop on the open items it is one plain group. Names compare case-sensitively on purpose: the server
 * already folds the spelling to the list's shop.
 */
export function groupByShop(state: ListSnapshot, list: string, items: ListItem[]): ShopGroup[] {
  if (items.every((item) => item.store === null)) return items.length === 0 ? [] : [{ store: null, items }]
  const order = (state.stores[list] ?? []).map((store) => store.name)
  const groups: ShopGroup[] = []
  const seen = new Set<string>()
  const add = (store: string | null): void => {
    const members = items.filter((item) => item.store === store)
    if (members.length > 0) groups.push({ store, items: members })
  }
  for (const name of order) {
    seen.add(name)
    add(name)
  }
  for (const item of items) {
    if (item.store !== null && !seen.has(item.store)) {
      seen.add(item.store)
      add(item.store)
    }
  }
  add(null)
  return groups
}

/** "Wordt aangemaakt…" never shows now (ids are chosen on the phone); the subtitle of a list on the overview. */
export function subtitle(list: Pick<ListInfo, 'open_count' | 'done_count'>): string {
  if (list.open_count === 0 && list.done_count === 0) return 'Leeg'
  if (list.open_count === 0) return 'Alles afgevinkt'
  return list.done_count > 0 ? `${String(list.open_count)} open · ${String(list.done_count)} afgevinkt` : `${String(list.open_count)} open`
}
