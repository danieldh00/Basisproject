import { reactive, watch } from 'vue'

import { stopCookTimer } from '@/api/recipes'

import { clientFor } from '../client'

/**
 * The cooking session that stays open when you leave the cook view (ADR 0060): which recipe, the amount, the step you
 * were on and the step timers. It lives in the browser (localStorage), so it survives leaving the view, closing the
 * app and a reload. Starting another recipe or stopping ends it. A session older than a day is dropped.
 */
export interface TimerState {
  endsAt: number | null
  left: number | null
  /** The end of this timer was signalled already; coming back must not do it again. */
  alarmed?: boolean
}

export interface CookSession {
  recipeId: string
  title: string
  /** The chosen amount (`n` in the address), null = as written. */
  amount: number | null
  step: number
  timers: Record<number, TimerState>
  updatedAt: number
}

const KEY = 'cook-session'
const MAX_AGE_MS = 24 * 60 * 60 * 1000

function load(): CookSession | null {
  try {
    const raw: unknown = JSON.parse(localStorage.getItem(KEY) ?? 'null')
    if (typeof raw !== 'object' || raw === null) return null
    const value = raw as Record<string, unknown>
    if (typeof value.recipeId !== 'string' || typeof value.step !== 'number' || typeof value.updatedAt !== 'number') return null
    if (Date.now() - value.updatedAt > MAX_AGE_MS) return null
    return {
      recipeId: value.recipeId,
      title: typeof value.title === 'string' ? value.title : '',
      amount: typeof value.amount === 'number' ? value.amount : null,
      step: value.step,
      timers: typeof value.timers === 'object' && value.timers !== null ? (value.timers as Record<number, TimerState>) : {},
      updatedAt: value.updatedAt,
    }
  } catch {
    return null
  }
}

const state = reactive<{ session: CookSession | null }>({ session: load() })

watch(
  () => state.session,
  (session) => {
    try {
      if (session === null) localStorage.removeItem(KEY)
      else localStorage.setItem(KEY, JSON.stringify({ ...session, updatedAt: Date.now() }))
    } catch {
      // Storage is full or blocked: the session then only lasts while the app stays open.
    }
  },
  { deep: true },
)

export function activeCookSession(): CookSession | null {
  return state.session
}

/** Opens the session of this recipe, or keeps the one that is already open for it. Another recipe replaces it. */
export function beginCook(recipeId: string, amount: number | null): CookSession {
  const current = state.session
  if (current !== null && current.recipeId === recipeId) {
    if (amount !== null) current.amount = amount
    return current
  }
  void cancelPushes(current)
  state.session = { recipeId, title: '', amount, step: 0, timers: {}, updatedAt: Date.now() }
  return state.session
}

/** Ends the session and cancels the pushes of its running timers. */
export function endCook(): void {
  void cancelPushes(state.session)
  state.session = null
}

/** Signed out, or someone else signed in: the recipe on the stove is not for the next person. */
export function forgetCook(): void {
  state.session = null
}

/** Whether this recipe may start now: another one that is still open ends only after a yes. */
export function mayBeginCook(recipeId: string): boolean {
  const current = state.session
  if (current === null || current.recipeId === recipeId) return true
  return window.confirm(`Je kookt nog "${current.title || 'een ander recept'}". Daarmee stoppen en dit recept starten? De timers stoppen ook.`)
}

async function cancelPushes(session: CookSession | null): Promise<void> {
  if (session === null) return
  const client = clientFor('recipes')
  for (const [position, timer] of Object.entries(session.timers)) {
    if (timer.endsAt !== null) await stopCookTimer({ recipeId: session.recipeId, position: Number(position) }, client).catch(() => undefined)
  }
}
