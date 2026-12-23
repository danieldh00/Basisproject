import { computed, reactive } from 'vue'

import { fetchLists, syncLists, type ListSnapshot, type Mutation, type MutationBody } from '@/api/lists'

import { session } from '@/session'

import { clientFor } from '../client'
import { offline } from '../state'
import { project, suggestNames, suggestShop } from './project'

/**
 * The local copy of the lists and the offline write queue (ADR 0073).
 *
 * - `base` is the last snapshot from the server, `queue` the changes that were made on this phone and not confirmed yet.
 *   Both live in localStorage, so a restart without bereik keeps everything. The screen shows `project(base, queue)`.
 * - Every change gets a uuid and goes into the queue first; a flush sends the queue in order and the server answers once
 *   per mutation id, so a repeat never does anything twice. A mutation on something that is gone is `dropped` and leaves
 *   the queue; only a failed request keeps the queue as it is.
 * - The copy belongs to one person (`KEY_USER`). The same person keeps their waiting changes when they sign in again;
 *   for someone else everything goes first, so changes are never sent under another name.
 * - Sync is invisible: no spinner. The status line only shows when the phone is offline or a sync failed with changes waiting.
 */
const KEY_BASE = 'lijstjes:base'
const KEY_QUEUE = 'lijstjes:queue'
const KEY_USER = 'lijstjes:user'
const FLUSH_DELAY_MS = 400
const POLL_MS = 15_000

function read<T>(key: string, fallback: T): T {
  try {
    const raw = localStorage.getItem(key)
    return raw === null ? fallback : (JSON.parse(raw) as T)
  } catch {
    return fallback
  }
}

function write(key: string, value: unknown): void {
  try {
    localStorage.setItem(key, JSON.stringify(value))
  } catch {
    // Storage full or private window: the app keeps working for this session.
  }
}

const state = reactive<{ base: ListSnapshot | null; queue: Mutation[]; failed: boolean; loaded: boolean }>({
  base: read<ListSnapshot | null>(KEY_BASE, null),
  queue: read<Mutation[]>(KEY_QUEUE, []),
  failed: false,
  loaded: false,
})

const client = clientFor('lists')

/** The snapshot the screens show; null until the first load ever. */
export const view = computed<ListSnapshot | null>(() => (state.base === null ? null : project(state.base, state.queue)))
export const pending = computed(() => state.queue.length)
/** The one line for the status bar, or null when there is nothing to say (never "Synchroniseren…"). */
export const statusLine = computed<string | null>(() => {
  const waiting = state.queue.length === 0 ? '' : state.queue.length === 1 ? ' — 1 wijziging wacht' : ` — ${String(state.queue.length)} wijzigingen wachten`
  if (offline.value) return `Offline — lokaal werken${waiting}`
  return state.failed && state.queue.length > 0 ? `Synchroniseren mislukt${waiting}` : null
})
export const loaded = computed(() => state.loaded || state.base !== null)

function persist(): void {
  write(KEY_BASE, state.base)
  write(KEY_QUEUE, state.queue)
  if (session.user !== null) write(KEY_USER, session.user.id)
}

/** Signed in: lists that are not surely this person's own are removed. Returns whether they were. */
export function claimLists(userId: string): boolean {
  if (read<string | null>(KEY_USER, null) === userId) return false
  clearLists()
  write(KEY_USER, userId)
  return true
}

/**
 * Whether the waiting changes may go out now: never while nobody is signed in, and never under another person's name.
 * A copy without a name comes from before the name was kept; it belongs to whoever is signed in.
 */
function maySync(): boolean {
  if (session.user === null) return !session.loaded
  if (read<string | null>(KEY_USER, null) !== null) claimLists(session.user.id)
  return true
}

let flushing = false
/** Bumped at sign-out: an answer that was still on its way must not bring the lists back. */
let generation = 0
let timer: ReturnType<typeof setTimeout> | null = null

/** Sends the queue, or fetches the snapshot when the queue is empty. Safe to call at any time; one runs at once. */
export async function flush(): Promise<void> {
  // Offline only the copy the service worker kept (it is refreshed by every push) can be read, and only with an empty queue.
  if (flushing || (offline.value && state.queue.length > 0) || !maySync()) return
  flushing = true
  const started = generation
  try {
    const sent = state.queue.slice(0, 200)
    if (sent.length > 0) {
      const answer = await syncLists(sent, client)
      if (generation !== started) return
      const done = new Set(answer.results.map((result) => result.id))
      state.queue = state.queue.filter((mutation) => !done.has(mutation.id))
      state.base = answer.data
    } else {
      const fresh = await fetchLists(client)
      if (generation !== started) return
      // A change made while the answer was on its way is in the queue now: the view re-applies it, nothing springs back.
      // An older answer (the cached copy while offline) never replaces a newer base.
      if (state.base === null || fresh.synced_at >= state.base.synced_at) state.base = fresh
    }
    state.failed = false
    state.loaded = true
  } catch {
    if (generation === started) state.failed = true
  } finally {
    flushing = false
    if (generation === started) persist()
    if (state.queue.length > 0 && !state.failed) schedule()
  }
}

function schedule(): void {
  if (timer !== null) clearTimeout(timer)
  timer = setTimeout(() => {
    timer = null
    void flush()
  }, FLUSH_DELAY_MS)
}

/** Puts a change in the queue and starts the (invisible) sync. */
export function enqueue(mutation: MutationBody): void {
  state.queue.push({ id: crypto.randomUUID(), ...mutation })
  persist()
  schedule()
}

/** After a write that needs a connection (shops, templates, settings, sharing): the server's snapshot is the new base. */
export function adopt(snapshot: ListSnapshot): void {
  state.base = snapshot
  state.failed = false
  persist()
}

let stop: (() => void) | null = null

/** Starts the background sync once: now, every 15 seconds, and whenever the app comes back or the connection returns. */
export function startSync(): void {
  if (stop !== null) return
  void flush()
  const kick = (): void => {
    if (document.visibilityState === 'visible') void flush()
  }
  const poll = setInterval(kick, POLL_MS)
  document.addEventListener('visibilitychange', kick)
  window.addEventListener('online', kick)
  window.addEventListener('focus', kick)
  window.addEventListener('pageshow', kick)
  stop = () => {
    clearInterval(poll)
    document.removeEventListener('visibilitychange', kick)
    window.removeEventListener('online', kick)
    window.removeEventListener('focus', kick)
    window.removeEventListener('pageshow', kick)
  }
}

/** Stops the background sync (the desktop leaves the Lijstjes screen); a flush that is already planned still goes out. */
export function stopSync(): void {
  stop?.()
  stop = null
}

/** Sign-out: nothing of this person stays on the phone. */
export function clearLists(): void {
  generation += 1
  state.base = null
  state.queue = []
  state.failed = false
  state.loaded = false
  try {
    localStorage.removeItem(KEY_BASE)
    localStorage.removeItem(KEY_QUEUE)
    localStorage.removeItem(KEY_USER)
  } catch {
    // Nothing to remove.
  }
}

const uuid = (): string => crypto.randomUUID()

export function createList(name: string): string {
  const id = uuid()
  enqueue({ type: 'create_list', list_id: id, name })
  return id
}
export function renameList(list: string, name: string): void {
  enqueue({ type: 'rename_list', list_id: list, name })
}
export function deleteList(list: string): void {
  enqueue({ type: 'delete_list', list_id: list })
}
export function clearCompleted(list: string): void {
  enqueue({ type: 'clear_completed', list_id: list })
}
export function addItem(list: string, name: string, extra: { store?: string | null; note?: string; due_date?: string | null } = {}): string {
  const id = uuid()
  enqueue({ type: 'add_item', item_id: id, list_id: list, name, ...extra })
  return id
}
export function setDone(item: string, done: boolean): void {
  enqueue({ type: 'update_item', item_id: item, status: done ? 'done' : 'open' })
}
/** Only the fields that changed travel, so two phones editing different fields never overwrite each other. */
export function editItem(item: string, fields: { name?: string; note?: string; store?: string | null; due_date?: string | null }): void {
  if (Object.keys(fields).length > 0) enqueue({ type: 'update_item', item_id: item, ...fields })
}
export function removeItem(item: string): void {
  enqueue({ type: 'remove_item', item_id: item })
}
export function moveItem(item: string, afterId: string | null): void {
  enqueue({ type: 'move_item', item_id: item, after_id: afterId })
}

export function namesFor(list: string, typed: string): string[] {
  return view.value === null ? [] : suggestNames(view.value, list, typed)
}
export function shopFor(list: string, typed: string): string | null {
  return view.value === null ? null : suggestShop(view.value, list, typed)
}
