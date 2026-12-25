import { describe, expect, it } from 'vitest'

import type { Dashboard } from '@/api/dashboard'

import { startTiles, type StartData } from '../start-tiles'

const figures: Dashboard = { lists: { lists: 2, open_items: 4 }, tasks: { open: 6, waiting: 1 }, recipes: 23, bottles: 31, active_projects: 5, open_ideas: 3, sources: 1 }
const everything: StartData = {
  dashboard: figures,
  monitors: null,
  parts: ['start', 'projects', 'reports', 'capture', 'recipes', 'lists', 'push'],
  wineCellar: true,
  tasks: null,
  activeProjects: null,
}

describe('startTiles', () => {
  it('gives the owner every part of the app, all inside the app', () => {
    const tiles = startTiles(everything)
    expect(tiles.map((tile) => tile.label)).toEqual(['Takenbord', 'Lijstjes', 'Recepten', 'Wijnkelder', 'Projecten', 'Vastleggen', 'Status'])
    expect(tiles.every((tile) => 'to' in tile.target)).toBe(true)
    expect(tiles[0]).toMatchObject({ line: '6 open taken, 1 wacht op jou', hot: true })
  })

  it('counts from the lists for someone without the figures, and leaves out what they may not open', () => {
    const member: StartData = { ...everything, dashboard: null, parts: ['start', 'projects', 'reports', 'lists'], wineCellar: false, monitors: [], tasks: { open: 2, waiting: 0 }, activeProjects: 1 }
    expect(startTiles(member).map((tile) => [tile.label, tile.line, tile.hot])).toEqual([
      ['Takenbord', '2 open taken', false],
      ['Lijstjes', '', false],
      ['Projecten', '1 actief', false],
    ])
  })
})
