import type { RouteLocationRaw } from 'vue-router'

import type { Dashboard } from '@/api/dashboard'
import { sslDaysLeft, SSL_WARN_DAYS, type Monitor } from '@/api/monitors'
import type { PwaPartName } from '@/api/pwa'

/** One button on the start screen. `to` is a screen of this app, `href` one of the phone app (other bundle, so a page load). */
export interface Tile {
  key: string
  label: string
  /** Path of a 24 x 24 stroke icon. */
  icon: string
  target: { to: RouteLocationRaw } | { href: string }
  /** The figures under the name; null while they load or when loading failed. */
  line: string | null
  /** Something waits for the owner. */
  hot: boolean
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

function tasksLine({ open, waiting }: Dashboard['tasks']): string {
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
    { key: 'lists', label: 'Lijstjes', icon: 'M5 6h2M5 12h2M5 18h2M10 6h9M10 12h9M10 18h9', target: { to: { name: 'lists' } }, line: figure((d) => listsLine(d.lists)), hot: false },
    { key: 'tasks', label: 'Takenbord', icon: 'M4 5h4v14H4zM10 5h4v9h-4zM16 5h4v11h-4z', target: { to: { name: 'reports' } }, line: figure((d) => tasksLine(d.tasks)), hot: (dashboard?.tasks.waiting ?? 0) > 0 },
    { key: 'recipes', label: 'Recepten', icon: 'M6 11h12v5a4 4 0 01-4 4h-4a4 4 0 01-4-4zM4 11h16M9 7V4M12 7V3M15 7V4', target: { href: '/pwa/recepten' }, line: figure((d) => count(d.recipes, 'recept', 'recepten')), hot: false },
    { key: 'wines', label: 'Wijnkelder', icon: 'M8 3h8l-.5 6a3.5 3.5 0 01-7 0zM12 12.5V20M8.5 20.5h7', target: { href: '/pwa/wijn' }, line: figure((d) => count(d.bottles, 'fles', 'flessen')), hot: false },
    { key: 'projects', label: 'Projecten', icon: 'M4 7h6l2 2h8v10H4z', target: { to: { name: 'projects' } }, line: figure((d) => `${String(d.active_projects)} actief`), hot: false },
    { key: 'ideas', label: 'Ideeën', icon: 'M9 18h6M10 21h4M8 15a6 6 0 118 0z', target: { to: { name: 'ideas' } }, line: figure((d) => count(d.open_ideas, 'open idee', 'open ideeën')), hot: false },
    { key: 'monitors', label: 'Status', icon: 'M3 12h4l3-7 4 14 3-7h4', target: { to: { name: 'monitors' } }, line: monitors === null ? null : statusLine(monitors), hot: monitors?.some(needsAttention) ?? false },
    { key: 'sources', label: 'Bronnen', icon: 'M5 6c0-3 14-3 14 0v12c0 3-14 3-14 0zM5 6c0 3 14 3 14 0M5 12c0 3 14 3 14 0', target: { to: { name: 'external-sources' } }, line: figure((d) => `${String(d.sources)} gekoppeld`), hot: false },
    { key: 'settings', label: 'Instellingen', icon: 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4', target: { to: { name: 'settings' } }, line: 'Koppelingen, gebruikers, versie', hot: false },
  ]
  // Both live in the phone app under the part `recipes`; with that part off their screens refuse, so no button either.
  const kitchen = parts === null || parts.includes('recipes')
  return all.filter((tile) => kitchen || (tile.key !== 'recipes' && tile.key !== 'wines'))
}
