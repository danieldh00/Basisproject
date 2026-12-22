import { describe, expect, it } from 'vitest'

import { exampleDevices } from '../demo/example'
import type { Device } from '../model/devices'
import { half } from '../scene/devices'
import { chesterfield } from '../scene/furniture'
import { HALF_SWITCH } from '../scene/models'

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
