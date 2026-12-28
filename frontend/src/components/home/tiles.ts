import type { RouteLocationRaw } from 'vue-router'

import type { Dashboard } from '@/api/dashboard'
import { sslDaysLeft, SSL_WARN_DAYS, type Monitor } from '@/api/monitors'
import type { PwaPartName } from '@/api/pwa'
import { partIcons } from '@/components/icons'

/** One button on the start screen. `to` is a screen of this app, `href` one of the phone app (other bundle, so a page load). */
export interface Tile {
  key: string
  label: string
  /** Path of a 24 x 24 stroke icon. */
  icon: string
  target: { to: RouteLocationRaw } | { href: string }
  /** The figures under the name; null while they load or when loading failed, empty when there are none to show. */
  line: string | null
  /** Something waits for the owner: the tile lights up. */
  hot: boolean
  /** Shows a green dot: checked, and nothing needs attention. */
  ok?: boolean
  /** Size on a wide screen: a wide tile, or the large one in the corner. */
  size?: 'wide' | 'large'
}

export interface TileData {
  dashboard: Dashboard | null
  /** null: not loaded (yet). */
  monitors: readonly Monitor[] | null
  /** Parts of the phone app the user may open; null: unknown, then nothing is hidden. */
  parts: readonly PwaPartName[] | null
}

function count(value: number, one: string, many: string): string {
  return `${String(value)} ${value === 1 ? one : many}`
}

function listsLine({ lists, open_items: open }: Dashboard['lists']): string {
  if (lists === 0) return 'Nog geen lijstjes'
  return `${count(open, 'open item', 'open items')} op ${count(lists, 'lijstje', 'lijstjes')}`
}

export function tasksLine({ open, waiting }: Dashboard['tasks']): string {
  const tasks = count(open, 'open taak', 'open taken')
  return waiting === 0 ? tasks : `${tasks}, ${waiting === 1 ? '1 wacht' : `${String(waiting)} wachten`} op jou`
}

/** Applications that are down or limited, or whose certificate (nearly) expired. */
export function needsAttention(monitor: Monitor): boolean {
  if (monitor.state === 'down' || monitor.state === 'degraded') return true
  const days = sslDaysLeft(monitor)
  return days !== null && days <= SSL_WARN_DAYS
}

function statusLine(monitors: readonly Monitor[]): string {
  if (monitors.length === 0) return 'Nog geen applicaties'
  const attention = monitors.filter(needsAttention)
  const [first] = attention
  if (first === undefined) return `${count(monitors.length, 'applicatie', 'applicaties')}, geen aandachtspunten`
  return attention.length === 1 ? `${first.name} vraagt aandacht` : `${String(attention.length)} applicaties vragen aandacht`
}

/**
 * The buttons of the start screen, one per part of the dashboard. Add a tile here when a feature adds a part. Recipes and
 * the wine cellar only have screens in the phone app, which also works in a browser on a PC.
 */
export function tiles({ dashboard, monitors, parts }: TileData): Tile[] {
  const figure = (line: (data: Dashboard) => string): string | null => (dashboard === null ? null : line(dashboard))
  const all: Tile[] = [
    { key: 'tasks', label: 'Takenbord', icon: partIcons.tasks, target: { to: { name: 'reports' } }, line: figure((d) => tasksLine(d.tasks)), hot: (dashboard?.tasks.waiting ?? 0) > 0, size: 'large' },
    { key: 'lists', label: 'Lijstjes', icon: partIcons.lists, target: { to: { name: 'lists' } }, line: figure((d) => listsLine(d.lists)), hot: false, size: 'wide' },
    { key: 'recipes', label: 'Recepten', icon: partIcons.recipes, target: { href: '/pwa/recepten' }, line: figure((d) => count(d.recipes, 'recept', 'recepten')), hot: false },
    { key: 'wines', label: 'Wijnkelder', icon: partIcons.wines, target: { href: '/pwa/wijn' }, line: figure((d) => count(d.bottles, 'fles', 'flessen')), hot: false },
    { key: 'projects', label: 'Projecten', icon: partIcons.projects, target: { to: { name: 'projects' } }, line: figure((d) => `${String(d.active_projects)} actief`), hot: false },
    { key: 'ideas', label: 'Ideeën', icon: partIcons.ideas, target: { to: { name: 'ideas' } }, line: figure((d) => count(d.open_ideas, 'open idee', 'open ideeën')), hot: false },
    { key: 'monitors', label: 'Status', icon: partIcons.monitors, target: { to: { name: 'monitors' } }, line: monitors === null ? null : statusLine(monitors), hot: monitors?.some(needsAttention) ?? false, ok: monitors !== null && monitors.length > 0 && !monitors.some(needsAttention), size: 'wide' },
    { key: 'sources', label: 'Bronnen', icon: partIcons.sources, target: { to: { name: 'external-sources' } }, line: figure((d) => `${String(d.sources)} gekoppeld`), hot: false, size: 'wide' },
    { key: 'settings', label: 'Instellingen', icon: partIcons.settings, target: { to: { name: 'settings' } }, line: 'Koppelingen, gebruikers, versie', hot: false, size: 'wide' },
  ]
  // Both live in the phone app under the part `recipes`; with that part off their screens refuse, so no button either.
  const kitchen = parts === null || parts.includes('recipes')
  return all.filter((tile) => kitchen || (tile.key !== 'recipes' && tile.key !== 'wines'))
}

/** Columns of the grid on a wide screen (TileGrid.vue); a large tile takes two by two of them. */
const COLUMNS = 4
const CELLS = { large: 4, wide: 2, small: 1 } as const

/** Makes the last small tiles wide until the rows are full, so the grid ends without a hole. */
export function fillRows(tiles: readonly Tile[]): Tile[] {
  const cells = tiles.reduce((sum, tile) => sum + CELLS[tile.size ?? 'small'], 0)
  let missing = (COLUMNS - (cells % COLUMNS)) % COLUMNS
  return [...tiles]
    .reverse()
    .map((tile) => {
      if (missing === 0 || tile.size !== undefined) return tile
      missing -= 1
      return { ...tile, size: 'wide' as const }
    })
    .reverse()
}
