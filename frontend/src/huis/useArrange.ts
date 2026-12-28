import { computed, onScopeDispose, ref, shallowRef, type ComputedRef, type Ref, type ShallowRef } from 'vue'

import { ApiError } from '@/api/errors'

import { sameLayout, type Layout, type Placing } from './model/layout'
import type { HouseSource } from './source'

export interface Arrange {
  layout: ShallowRef<Layout>
  /** Shows the new place at once and saves it for every screen; goes back when saving fails. */
  save: (item: string, placing: Placing) => void
  /** The same for several items, undone as one step. */
  saveAll: (list: [item: string, placing: Placing][]) => void
  undo: () => void
  canUndo: ComputedRef<boolean>
  saving: ComputedRef<boolean>
  problem: Ref<string | null>
  /** A layout from the server; ignored while something of this screen is still on its way there. */
  receive: (layout: Layout) => void
}

/** Several small steps shortly after each other are saved, and undone, as one. */
const WAIT_MS = 400
const MAX_STEPS = 50

const isEmpty = (p: Placing): boolean => p.spot === undefined && p.route === undefined && p.hidden !== true && p.shown !== true

/** Where everything stands, changed in the edit mode (ADR 0081) and kept by the dashboard, not by this browser. */
export function useArrange(deliver: () => HouseSource['place'] | null): Arrange {
  const layout = shallowRef<Layout>({})
  const steps = ref<{ item: string; before: Placing }[][]>([])
  const problem = ref<string | null>(null)
  const running = ref(0)
  const timers = new Map<string, ReturnType<typeof setTimeout>>()
  /** What an item was before the steps that are not saved yet. */
  const before = new Map<string, Placing>()

  function put(item: string, placing: Placing): void {
    const rest = Object.fromEntries(Object.entries(layout.value).filter(([id]) => id !== item))
    layout.value = isEmpty(placing) ? rest : { ...rest, [item]: placing }
  }
  /** Another layout builds every device again and ends what a finger is dragging, so the same one changes nothing. */
  function take(next: Layout): void {
    if (!sameLayout(layout.value, next)) layout.value = next
  }
  async function deliverNow(item: string): Promise<void> {
    timers.delete(item)
    const old = before.get(item) ?? {}
    before.delete(item)
    try {
      const answer = await deliver()?.(item, layout.value[item] ?? {})
      problem.value = null
      if (running.value === 1 && answer !== undefined) take(answer)
    } catch (e) {
      problem.value = `Opslaan mislukt. ${e instanceof ApiError ? e.userMessage : 'Probeer het opnieuw.'}`
      if (!timers.has(item)) put(item, old)
    } finally {
      running.value--
    }
  }
  function change(item: string, placing: Placing): void {
    const timer = timers.get(item)
    if (timer === undefined) {
      running.value++
      before.set(item, layout.value[item] ?? {})
    } else {
      clearTimeout(timer)
    }
    put(item, placing)
    timers.set(item, setTimeout(() => void deliverNow(item), WAIT_MS))
  }

  onScopeDispose(() => {
    // Leaving right after a step must not lose it.
    for (const [item, timer] of [...timers]) {
      clearTimeout(timer)
      void deliverNow(item)
    }
  })

  return {
    layout,
    save: (item, placing) => {
      if (!timers.has(item)) steps.value = [...steps.value, [{ item, before: layout.value[item] ?? {} }]].slice(-MAX_STEPS)
      change(item, placing)
    },
    saveAll: (list) => {
      if (list.length === 0) return
      // A repeated small step of the same things is still that one step.
      if (!list.every(([item]) => timers.has(item))) steps.value = [...steps.value, list.map(([item]) => ({ item, before: layout.value[item] ?? {} }))].slice(-MAX_STEPS)
      for (const [item, placing] of list) change(item, placing)
    },
    undo: () => {
      const step = steps.value[steps.value.length - 1]
      if (step === undefined) return
      steps.value = steps.value.slice(0, -1)
      for (const { item, before: old } of step) change(item, old)
    },
    canUndo: computed(() => steps.value.length > 0),
    saving: computed(() => running.value > 0),
    problem,
    receive: (next) => {
      if (running.value === 0) take(next)
    },
  }
}
