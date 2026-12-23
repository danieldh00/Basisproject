import { describe, expect, it } from 'vitest'

import { exampleDevices } from '../demo/example'
import type { Device } from '../model/devices'
import { half } from '../scene/devices'
import { antiqueTable, blinds, chesterfield, foldingChair, officeChair, steelChair, steelTable } from '../scene/furniture'
import { deviceModel, HALF_SWITCH } from '../scene/models'
import { cushion } from '../scene/soft'

const [base] = exampleDevices().devices
if (base === undefined) throw new Error('The example has no device.')
const wallSwitch = (id: string, at: Device['at'], turn = 90): Device => ({ ...base, id, kind: 'wall-switch', level: 'begane-grond', at, turn, placed: true })

describe('a double switch', () => {
  it('is one frame with a left and a right rocker', () => {
    // Turned 90 degrees: its own right is y+.
    const [a, b] = [wallSwitch('a', [1, 2, 1.05]), wallSwitch('b', [1, 2 + HALF_SWITCH, 1.05])]
    expect([half(a, [a, b]), half(b, [a, b])]).toEqual([-1, 1])
  })

  it('is two switches when they hang apart, or one above the other', () => {
    const a = wallSwitch('a', [1, 2, 1.05])
    expect(half(a, [a, wallSwitch('b', [1, 2.09, 1.05])])).toBe(0)
    expect(half(a, [a, wallSwitch('b', [1, 2, 1.2])])).toBe(0)
  })
})

describe('an inverter', () => {
  it('has only shapes with an index, so they can be merged, and hangs with its back against the wall', () => {
    const { pieces } = deviceModel('inverter')
    for (const { geometry } of pieces) {
      expect(geometry.index).not.toBeNull()
      geometry.computeBoundingBox()
      expect(geometry.boundingBox?.min.z).toBeGreaterThanOrEqual(-0.076)
      expect(geometry.boundingBox?.max.z).toBeLessThanOrEqual(0.08)
    }
  })
})

describe('a chesterfield', () => {
  it('stays inside its size, with arms as high as the back', () => {
    const [w, d, h] = [2, 0.94, 0.74]
    const { blocks, rolls, buttons } = chesterfield(w, d, h, 'cognac')
    for (const b of blocks) {
      expect(b.x[0]).toBeGreaterThanOrEqual(-w / 2)
      expect(b.x[1]).toBeLessThanOrEqual(w / 2)
      expect(b.y[0]).toBeGreaterThanOrEqual(-d / 2 - 1e-9)
      expect(b.y[1]).toBeLessThanOrEqual(d / 2)
    }
    expect(rolls).toHaveLength(3)
    for (const r of rolls) expect(r.to[2] + r.radius).toBeCloseTo(h, 5)
    expect(buttons.length).toBeGreaterThan(20)
  })
})

describe('an antique table', () => {
  it('stays inside its size and stands on four turned legs that reach the top', () => {
    const [w, d, h] = [0.6, 1.2, 0.45]
    const { blocks, leg, feet } = antiqueTable(w, d, h, 'mahogany')
    for (const b of blocks) {
      expect(Math.max(-b.x[0], b.x[1])).toBeLessThanOrEqual(w / 2 + 1e-9)
      expect(Math.max(-b.y[0], b.y[1])).toBeLessThanOrEqual(d / 2 + 1e-9)
    }
    expect(Math.max(...blocks.map((b) => b.z[1]))).toBe(h)
    expect(feet).toHaveLength(4)
    const top = leg[leg.length - 1]?.[1] ?? 0
    expect(blocks.some((b) => Math.abs(b.z[0] - top) < 1e-9)).toBe(true)
    expect(leg.every(([, z], i) => i === 0 || z > (leg[i - 1]?.[1] ?? 0))).toBe(true)
  })
})

describe('an office chair', () => {
  it('stays inside its size, on five castors', () => {
    const [w, d, h] = [0.64, 0.66, 1.14]
    const { cushions, tubes, wheels } = officeChair(w, d, h)
    expect(wheels).toHaveLength(5)
    expect(wheels.every(({ at, radius }) => at[2] === radius && Math.hypot(at[0], at[1]) + radius <= Math.min(w, d) / 2 + 1e-9)).toBe(true)
    expect(tubes.every(({ from, to }) => [from, to].every((p) => Math.abs(p[0]) <= w / 2 && p[2] > 0 && p[2] < h))).toBe(true)
    for (const c of cushions) {
      const g = cushion(c.wide, c.thick, c.along, 1)
      g.computeBoundingBox()
      const { min, max } = g.boundingBox ?? {}
      expect(Object.values(max ?? {}).every(Number.isFinite)).toBe(true)
      expect(Math.max(c.x + (max?.x ?? 9), -c.x - (min?.x ?? -9))).toBeLessThanOrEqual(w / 2 + 0.001)
      expect(Math.max(max?.y ?? 9, -(min?.y ?? -9))).toBeLessThanOrEqual(d / 2 + 0.001)
      expect(max?.z).toBeLessThanOrEqual(h + 0.001)
    }
  })
})

describe('furniture on a frame', () => {
  it.each([
    ['a table on two steel V feet', steelTable, [1, 1.8, 0.75]],
    ['a table the other way round', steelTable, [1.8, 1, 0.75]],
    ['an armchair on a steel frame', steelChair, [0.55, 0.6, 0.87]],
    ['a blind', blinds, [2.7, 0.06, 1.78]],
    ['a folding chair', foldingChair, [0.56, 0.62, 1.08]],
  ] as const)('%s stays inside its size and stands on the ground', (_, draw, [w, d, h]) => {
    const { blocks, beams } = draw(w, d, h, 'wenge')
    const points = [...blocks.flatMap((b) => [0, 1].map((i) => [b.x[i as 0 | 1], b.y[i as 0 | 1], b.z[i as 0 | 1]])), ...beams.flatMap((b) => [b.from, b.to])]
    const reach = (axis: number): number => Math.max(...points.map((p) => Math.abs(p[axis] ?? 0)))
    // A beam is measured along its middle, so half its thickness may stick out.
    expect(reach(0)).toBeLessThanOrEqual(w / 2 + 0.005)
    expect(reach(1)).toBeLessThanOrEqual(d / 2 + 0.005)
    expect(reach(2)).toBeLessThanOrEqual(h + 0.005)
    expect(Math.min(...points.map((p) => p[2] ?? 1))).toBeLessThan(0.01)
  })
})
