import type { PwaPartName } from '@/api/pwa'
import { partIcons } from '@/components/icons'
import { tasksLine, tiles, type Tile, type TileData } from '@/components/home/tiles'

/** Where the tiles of the dashboard go in this app, and the part each belongs to. Tiles that are not here have no screen in the app. */
const screens: Partial<Record<string, { part: PwaPartName; name: string }>> = {
  tasks: { part: 'reports', name: 'reports' },
  lists: { part: 'lists', name: 'lists' },
  recipes: { part: 'recipes', name: 'recipes' },
  wines: { part: 'recipes', name: 'wines' },
  projects: { part: 'projects', name: 'projects' },
  monitors: { part: 'projects', name: 'status' },
}

export interface StartData extends TileData {
  parts: readonly PwaPartName[]
  /** The wine cellar is private per account (ADR 0066). */
  wineCellar: boolean
  /** Counted from the lists every role may read; used where the figures of the owner are missing. null: not loaded (yet). */
  tasks: { open: number; waiting: number } | null
  activeProjects: number | null
}

/** The tiles of Start in the app: the same as on the dashboard, only the parts this user may open, plus Vastleggen. */
export function startTiles(data: StartData): Tile[] {
  const own: Tile[] = tiles(data).flatMap((tile) => {
    const screen = screens[tile.key]
    if (screen === undefined || !data.parts.includes(screen.part)) return []
    if (tile.key === 'wines' && !data.wineCellar) return []
    // Without monitors the screen is empty, so no tile either.
    if (tile.key === 'monitors' && data.monitors?.length === 0) return []
    const shown: Tile = { ...tile, target: { to: { name: screen.name } } }
    if (data.dashboard !== null) return [shown]
    if (tile.key === 'tasks') return [{ ...shown, line: data.tasks === null ? null : tasksLine(data.tasks), hot: (data.tasks?.waiting ?? 0) > 0 }]
    if (tile.key === 'projects') return [{ ...shown, line: data.activeProjects === null ? null : `${String(data.activeProjects)} actief` }]
    return tile.key === 'monitors' ? [shown] : [{ ...shown, line: '' }]
  })
  if (!data.parts.includes('capture')) return own
  const capture: Tile = { key: 'capture', label: 'Vastleggen', icon: partIcons.capture, target: { to: { name: 'capture' } }, line: 'Taak of idee', hot: false }
  const status = own.findIndex((tile) => tile.key === 'monitors')
  return status === -1 ? [...own, capture] : [...own.slice(0, status), capture, ...own.slice(status)]
}
