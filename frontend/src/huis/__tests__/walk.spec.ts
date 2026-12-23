import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import { ceilingOf, wellEdges } from '../model/ceiling'
import { WalkMap, type Feet } from '../model/walk'
import { eyeAngle } from '../scene/walker'

const house = exampleHouse()
const map = new WalkMap(house)
/** Walks on in small steps, as the page does. */
function go(from: Feet, dx: number, dy: number): Feet {
  let feet = from
  const steps = Math.ceil(Math.hypot(dx, dy) / 0.03)
  for (let i = 0; i < steps; i++) feet = map.move(feet, dx / steps, dy / steps)
  return feet
}
/** Everywhere someone can come from here. */
function reached(start: Feet): Set<string> {
  const grid = 0.1
  const seen = new Set<string>()
  const rooms = new Set<string>()
  const todo = [start]
  for (let p = todo.pop(); p !== undefined; p = todo.pop()) {
    const key = [p.x / grid, p.y / grid, p.z / 0.5].map(Math.round).join()
    if (seen.has(key)) continue
    seen.add(key)
    const { room } = map.where(p)
    if (room !== null) rooms.add(room)
    for (const [dx, dy] of [[grid, 0], [-grid, 0], [0, grid], [0, -grid]] as const) todo.push(map.move(p, dx, dy))
  }
  return rooms
}

describe('walking', () => {
  it('starts outside in front of the front door, facing it', () => {
    const start = map.start(null, null)
    expect(map.where(start).inside).toBe(false)
    const ahead = go(start, Math.cos(start.yaw) * 3, Math.sin(start.yaw) * 3)
    expect(map.where(ahead)).toEqual({ level: 0, room: 'hal', inside: true })
  })

  it('reaches every room on foot from the front door, over the stairs too', () => {
    const rooms = reached(map.start(null, null))
    expect([...rooms].sort()).toEqual(house.levels.flatMap((l) => l.rooms.map((r) => r.id)).sort())
  })

  it('starts in the chosen room', () => {
    for (const [level, l] of house.levels.entries()) for (const r of l.rooms) expect(map.where(map.start(level, r.id))).toEqual({ level, room: r.id, inside: true })
  })

  it('stops at a wall and slides along it', () => {
    const feet = go({ x: 2.6, y: 1.2, z: 0.05 }, 5, 0.6)
    expect(feet.x).toBeLessThan(4.45)
    expect(feet.x).toBeGreaterThan(4)
    expect(feet.y).toBeGreaterThan(1.6)
  })

  it('looks through an open door, not through a shut one or a wall', () => {
    const door = map.doors.find((d) => d.level === 0 && Math.abs(d.middle[0] - 0.9) < 0.1)
    if (door === undefined) throw new Error('no door to the study')
    const [x, y] = door.middle
    const [a, b] = [[x - 0.6, y, 1.6], [x + 0.6, y, 1.6]] as const
    expect(map.sees([...a], [...b], new Set())).toBe(false)
    expect(map.sees([...a], [...b], new Set([door.id]))).toBe(true)
    expect(map.sees([x - 0.6, y + 1.3, 1.6], [x + 0.6, y + 1.3, 1.6], new Set([door.id]))).toBe(false)
  })

  it('gives every level a ceiling above the head', () => {
    for (const level of house.levels) expect(ceilingOf(level)).toBeGreaterThan(2)
  })

  it('covers all four sides of a stairwell, also when the outline runs in to it and back', () => {
    const hole = [[0, 0], [4, 0], [4, 4], [0, 4], [0, 3], [3, 3], [3, 1], [2, 1], [2, 3], [0, 3]] as [number, number][]
    const length = (edges: ReturnType<typeof wellEdges>): number => edges.reduce((sum, [a, b]) => sum + Math.hypot(b[0] - a[0], b[1] - a[1]), 0)
    expect(length(wellEdges(hole))).toBeCloseTo(6)
    // Against the outer wall, the wall is one of the sides.
    expect(length(wellEdges([[0, 0], [4, 0], [4, 1], [3, 1], [3, 3], [4, 3], [4, 4], [0, 4]]))).toBeCloseTo(6)
    expect(wellEdges([[0, 0], [4, 0], [4, 4], [0, 4]])).toEqual([])
  })

  it('sees a room on an upright phone too', () => {
    expect(eyeAngle(16 / 9)).toBe(60)
    expect(eyeAngle(390 / 844)).toBe(80)
  })
})
