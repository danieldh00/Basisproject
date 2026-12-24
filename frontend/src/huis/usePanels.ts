import { computed, ref, watch, type ComputedRef, type Ref } from 'vue'

/** `overview`, `weather`, `energy`, `list`, `info` and `place` have one place; `device:x`, `room:x` and `stream:x` stand next to their object. */
export type PanelId = string
export interface Spot { x: number; y: number }
interface Saved {
  /** Oldest first. */
  open: PanelId[]
  pinned: PanelId[]
  /** Where the user dragged a panel, as a part of the free width and height. */
  moved: Record<PanelId, Spot>
}
/** `tall` is an upright tablet or window: it has the sheet of a phone, below the house. */
export type Screen = 'laptop' | 'tablet' | 'tall' | 'phone'
export const hasSheet = (screen: Screen): boolean => screen === 'phone' || screen === 'tall'

/** Renamed when the page began to open with closed panels: what was open before was mostly the old start. */
const KEY = 'huis:panelen-2'
const fixed = ['overview', 'weather', 'energy', 'list', 'info']
/** The edit mode is never open by itself after loading, so `place` is not in the list above. */
const stands = (id: PanelId): boolean => fixed.includes(id) || id === 'place'
const limits: Record<Screen, number> = { laptop: 3, tablet: 3, tall: 1, phone: 1 }

export interface Panels {
  open: ComputedRef<PanelId[]>
  pinned: (id: PanelId) => boolean
  spot: (id: PanelId) => Spot | null
  show: (id: PanelId) => void
  hide: (id: PanelId) => void
  toggle: (id: PanelId) => void
  pin: (id: PanelId) => void
  move: (id: PanelId, spot: Spot | null) => void
  /** Closes the panel that was opened last, unless it is pinned; false when there is none. */
  back: () => boolean
}

/** Which panels are open, remembered per kind of screen. A panel too many closes the oldest that is not pinned. */
export function usePanels(screen: Ref<Screen>, known: (id: PanelId) => boolean): Panels {
  const state = ref<Saved>(load(screen.value))
  watch(screen, (next) => {
    // Turning the tablet keeps what is being looked at.
    const now = state.value.open.filter((id) => !fixed.includes(id)).pop()
    state.value = load(next)
    if (now !== undefined) show(now)
  })

  function load(kind: Screen): Saved {
    const fresh: Saved = { open: [], pinned: [], moved: {} }
    try {
      const saved = JSON.parse(localStorage.getItem(`${KEY}:${kind}`) ?? 'null') as Partial<Saved> | null
      if (saved === null || !Array.isArray(saved.open) || !Array.isArray(saved.pinned)) return fresh
      // A panel next to an object only comes back when it was pinned there.
      const keep = (id: unknown): id is PanelId => typeof id === 'string' && (fixed.includes(id) || known(id))
      const pinned = saved.pinned.filter(keep)
      return { open: saved.open.filter(keep).filter((id) => fixed.includes(id) || pinned.includes(id)).slice(-limits[kind]), pinned, moved: spots(saved.moved) }
    } catch {
      return fresh
    }
  }
  function save(): void {
    try {
      localStorage.setItem(`${KEY}:${screen.value}`, JSON.stringify(state.value))
    } catch {
      // Private browsing: the panels just start fresh next time.
    }
  }

  function hide(id: PanelId): void {
    state.value = { ...state.value, open: state.value.open.filter((q) => q !== id), pinned: state.value.pinned.filter((q) => q !== id) }
    save()
  }
  function show(id: PanelId): void {
    let open = [...state.value.open.filter((q) => q !== id)]
    let { pinned } = state.value
    // One loose panel next to an object at a time; pinned ones stay.
    if (!stands(id)) open = open.filter((q) => stands(q) || pinned.includes(q))
    open.push(id)
    while (open.length > limits[screen.value]) {
      const oldest = open.find((q) => q !== id && !pinned.includes(q)) ?? open[0]
      open = open.filter((q) => q !== oldest)
      pinned = pinned.filter((q) => q !== oldest)
    }
    state.value = { ...state.value, open, pinned }
    save()
  }

  return {
    open: computed(() => state.value.open),
    pinned: (id) => state.value.pinned.includes(id),
    spot: (id) => state.value.moved[id] ?? null,
    show,
    hide,
    toggle: (id) => {
      if (state.value.open.includes(id)) hide(id)
      else show(id)
    },
    pin: (id) => {
      const { pinned } = state.value
      state.value = { ...state.value, pinned: pinned.includes(id) ? pinned.filter((q) => q !== id) : [...pinned, id] }
      save()
    },
    move: (id, spot) => {
      const moved = Object.fromEntries(Object.entries(state.value.moved).filter(([q]) => q !== id))
      state.value = { ...state.value, moved: spot === null ? moved : { ...moved, [id]: spot } }
      save()
    },
    back: () => {
      const last = state.value.open.filter((id) => !['weather', 'energy'].includes(id) && !state.value.pinned.includes(id)).pop()
      if (last === undefined) return false
      hide(last)
      return true
    },
  }
}

function spots(value: unknown): Record<PanelId, Spot> {
  if (typeof value !== 'object' || value === null) return {}
  const good = (s: unknown): s is Spot => typeof s === 'object' && s !== null && 'x' in s && 'y' in s && typeof s.x === 'number' && typeof s.y === 'number'
  return Object.fromEntries(Object.entries(value).filter((entry): entry is [string, Spot] => good(entry[1])).slice(-40))
}
