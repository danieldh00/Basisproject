import { describe, expect, it } from 'vitest'

import { Parts } from '../scene/parts'

/** How often the shadows are drawn again until everything stands still. */
function settle(parts: Parts): { frames: number; shadows: number } {
  const count = { frames: 0, shadows: 0 }
  for (let moving = true; moving && count.frames < 1000; count.frames++) {
    moving = parts.step(1 / 60, false)
    if (parts.cast) count.shadows++
  }
  return count
}

describe('shadows', () => {
  it('stay as they are while nothing moves, and for a wall that keeps its shadow', () => {
    const parts = new Parts()
    const wall = parts.add()
    parts.stay(wall)
    settle(parts)
    expect(settle(parts)).toEqual({ frames: 1, shadows: 0 })
    parts.aim(wall, { cut: 0.3 }, 3)
    const { frames, shadows } = settle(parts)
    expect(frames).toBeGreaterThan(10)
    expect(shadows).toBe(0)
  })

  it('stay for a tree that makes way for the view but still stands there', () => {
    const parts = new Parts()
    const tree = parts.add()
    parts.aim(tree, { fade: 1, shade: true }, 0)
    settle(parts)
    parts.aim(tree, { fade: 0, shade: true }, 0)
    expect(settle(parts).shadows).toBe(0)
  })

  it('follow a fence that sinks, not for steps nobody sees, and end where the fence ends', () => {
    const parts = new Parts()
    const fence = parts.add()
    settle(parts)
    parts.aim(fence, { cut: 0.3 }, 1.8)
    const { frames, shadows } = settle(parts)
    expect(shadows).toBeGreaterThan(5)
    expect(shadows).toBeLessThan(frames * 0.75)
    expect(parts.uniform.value[fence]?.x).toBe(0.3)
    parts.aim(fence, { cut: 0.305 }, 1.8)
    let drawn = false
    while (parts.step(1 / 60, false)) drawn ||= parts.cast
    expect(drawn).toBe(true)
  })
})
