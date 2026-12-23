import { Color } from 'three'
import { describe, expect, it } from 'vitest'

import { houseModelSchema } from '../model/schema'
import { blocksOf, Daylight, daylightUniforms } from '../scene/windows'
import { exampleHouse } from '../demo/example'

/** For each window of a level: where it is, and in which part of the house its light falls (x from and to, y from and to). */
function lit(level: number | 'all' | null, raw = exampleHouse()): { at: [number, number]; x: [number, number]; y: [number, number] }[] {
  const uniforms = daylightUniforms()
  new Daylight(houseModelSchema.parse(raw), uniforms).open(level)
  const round = (v: number): number => Math.round(v * 100) / 100 + 0
  return uniforms.uPaneAt.value.slice(0, uniforms.uPaneCount.value).map((at, i) => {
    const room = uniforms.uPaneRoom.value[i]
    if (room === undefined) throw new Error('every window has a room')
    return { at: [round(at.x), round(-at.z)], x: [round(room.x), round(room.y)], y: [round(-room.w), round(-room.z)] }
  })
}

describe('a room as rectangles', () => {
  it('cuts one with a corner in two that do not overlap', () => {
    expect(blocksOf([[0, 0], [4, 0], [4, 2], [2, 2], [2, 5], [0, 5]])).toEqual([{ x: [0, 2], y: [0, 5] }, { x: [2, 4], y: [0, 2] }])
  })

  it('leaves a square one whole', () => {
    expect(blocksOf([[0, 0], [4, 0], [4, 2], [0, 2]])).toEqual([{ x: [0, 4], y: [0, 2] }])
  })
})

describe('daylight from the windows', () => {
  it('is only there for the storey that is open', () => {
    expect(lit(null)).toEqual([])
    expect(lit(0).length).toBeGreaterThan(0)
    expect(lit('all').length).toBeGreaterThan(lit(0).length)
  })

  it('goes on into an open kitchen, but not through a wall', () => {
    const kitchen = (q: { x: [number, number] }): boolean => q.x[0] > 1.5
    const fromLiving = lit(0).filter((q) => q.at[0] < 0 && q.at[1] < -3.4)
    expect(fromLiving.some(kitchen)).toBe(true)
    const raw = exampleHouse()
    raw.levels[0]?.walls.push({ from: [1.6, -3.45], to: [1.6, -0.2], thickness: 0.1 } as never)
    expect(lit(0, raw).filter((q) => q.at[0] < 0 && q.at[1] < -3.4).some(kitchen)).toBe(false)
  })

  it('is nothing in the dark and never yellow', () => {
    const uniforms = daylightUniforms()
    const light = new Daylight(houseModelSchema.parse(exampleHouse()), uniforms)
    light.shine(new Color(1, 0.8, 0.5), 1, true)
    expect(uniforms.uDay.value.b).toBeGreaterThan(uniforms.uDay.value.r)
    expect(uniforms.uRoofed.value).toBe(1)
    light.shine(new Color(1, 0.8, 0.5), 0, true)
    expect([uniforms.uDay.value.r, uniforms.uRoofed.value]).toEqual([0, 0])
  })
})
