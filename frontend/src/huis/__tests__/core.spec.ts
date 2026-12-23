// @vitest-environment node
import { describe, expect, it } from 'vitest'

import type { HouseModel, Level } from '../model/schema'
import { wallCores } from '../scene/core'

const wall = { from: [3, -4], to: [3, 4], thickness: 0.2, height: 2.8, base: 0, right: 'brick', left: 'plaster', outer: true, underRoof: false, openings: [] } satisfies Level['walls'][number]

describe('the core of the outer walls', () => {
  it('stands in the middle of a closed outer wall, with a cap on both ends', () => {
    const at = [...wallCores([wall])]
    expect(at).toHaveLength(3 * 6 * 3)
    const along = (axis: number): number[] => at.filter((_, i) => i % 3 === axis)
    expect(Math.min(...along(0))).toBeCloseTo(2.9)
    expect(Math.max(...along(0))).toBeCloseTo(3.1)
    expect(Math.max(...along(1))).toBeCloseTo(2.8)
    expect(Math.min(...along(2))).toBeCloseTo(-4.1)
    expect(Math.max(...along(2))).toBeCloseTo(4.1)
  })

  it('leaves out walls with a window, and inner walls', () => {
    const opening = { from: 1, to: 2, sill: 1, head: 2, kind: 'window' } as Level['walls'][number]['openings'][number]
    expect(wallCores([{ ...wall, openings: [opening] }, { ...wall, outer: false }])).toHaveLength(0)
  })

  it('stays under a slope', () => {
    const roof = { ridge: [0, 8], back: [-4, 5], front: [4, 5], thickness: 0.1 } as unknown as NonNullable<HouseModel['roof']>
    const at = [...wallCores([{ ...wall, height: 3, underRoof: true }], roof, 5)]
    for (let i = 0; i < at.length; i += 3) expect(at[i + 1]).toBeLessThanOrEqual(Math.max(0, 3 - 0.75 * Math.abs(at[i + 2] ?? 0)) + 0.001)
    expect(Math.max(...at.filter((_, i) => i % 3 === 1))).toBeGreaterThan(2.5)
  })
})
