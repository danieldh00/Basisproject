import type { Page } from '@playwright/test'

/**
 * Mocked lists API (ADR 0073): two lists, one with shops, a template and a checked item. The sync applies the few
 * mutations the flows use; everything else answers with the same snapshot.
 */
const GROCERIES = '0193a1c2-7d4e-7f00-9000-000000000001'
const CHORES = '0193a1c2-7d4e-7f00-9000-000000000002'
const OWNER = '0193a1c2-7d4e-7f00-8a00-000000000001'

interface Item {
  id: string
  name: string
  note: string
  store: string | null
  status: 'open' | 'done'
  position: number
  due_date: string | null
  completed_at: string | null
  version: number
}
interface Mutation {
  id: string
  type: string
  item_id?: string
  list_id?: string
  name?: string
  store?: string | null
  status?: 'open' | 'done'
}

const itemId = (n: number): string => `0193a1c2-7d4e-7f00-9100-${String(n).padStart(12, '0')}`

export async function mockLists(page: Page): Promise<void> {
  const item = (n: number, name: string, extra: Partial<Item> = {}): Item => ({ id: itemId(n), name, note: '', store: null, status: 'open', position: n * 1000, due_date: null, completed_at: null, version: 1, ...extra })
  const items: Record<string, Item[]> = {
    [GROCERIES]: [
      item(1, 'Melk', { store: 'Supermarkt', note: '2 pakken' }),
      item(2, 'Kipfilet (600 g)', { store: 'Slager' }),
      item(3, 'Lampen'),
      item(4, 'Brood', { store: 'Supermarkt', status: 'done', completed_at: '2026-12-21T09:00:00Z' }),
    ],
    [CHORES]: [item(5, 'Dakgoot schoonmaken', { due_date: '2026-12-31' })],
  }
  const list = (id: string, name: string, position: number, extras: boolean) => ({
    id,
    name,
    position,
    templates_enabled: extras,
    stores_enabled: extras,
    owner_id: OWNER,
    can_manage: true,
    shared_with: [],
    open_count: (items[id] ?? []).filter((i) => i.status === 'open').length,
    done_count: (items[id] ?? []).filter((i) => i.status === 'done').length,
  })
  const snapshot = () => ({
    lists: [list(GROCERIES, 'Boodschappen', 1, true), list(CHORES, 'Klussen', 2, false)],
    items,
    stores: { [GROCERIES]: [{ id: itemId(11), name: 'Supermarkt' }, { id: itemId(12), name: 'Slager' }] },
    templates: { [GROCERIES]: [{ id: itemId(21), name: 'Pasta-avond', items: ['Spaghetti', 'Gehakt'] }] },
    history: {},
    products: {},
    synced_at: new Date().toISOString(),
  })

  await page.route('**/api/lists/**', (route) => route.fulfill({ json: { data: snapshot() } }))
  await page.route('**/api/lists/people', (route) => route.fulfill({ json: { data: [{ id: '0193a1c2-7d4e-7f00-8a00-000000000002', name: 'Lid', all_lists: false }] } }))
  await page.route('**/api/lists/sync', (route) => {
    const { mutations } = route.request().postDataJSON() as { mutations: Mutation[] }
    for (const m of mutations) {
      if (m.type === 'add_item' && m.list_id !== undefined && m.item_id !== undefined) {
        const target = (items[m.list_id] ??= [])
        target.push({ ...item(100 + target.length, m.name ?? ''), id: m.item_id, store: m.store ?? null })
      }
      const found = Object.values(items).flat().find((candidate) => candidate.id === m.item_id)
      if (m.type === 'update_item' && found !== undefined) Object.assign(found, { name: m.name ?? found.name, status: m.status ?? found.status })
    }
    return route.fulfill({ json: { results: mutations.map((m) => ({ id: m.id, status: 'ok' })), data: snapshot() } })
  })
}
