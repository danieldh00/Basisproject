import { describe, expect, it, vi } from 'vitest'

import { Touch } from '../scene/touch'

function hand() {
  const act = { turn: vi.fn(), fling: vi.fn(), hold: vi.fn(), carry: vi.fn() }
  const touch = new Touch(() => ({ width: 400, height: 800 }), act)
  /** One finger over a line, in steps of 20 ms. */
  const swipe = (points: [number, number][]): void => {
    points.forEach(([x, y], i) => {
      if (i === 0) touch.down(1, x, y, 0)
      else touch.move(1, x, y, i * 20)
    })
  }
  const total = (axis: 0 | 1): number => act.turn.mock.calls.reduce((sum: number, call: number[]) => sum + (call[axis] ?? 0), 0)
  return { act, touch, swipe, total }
}

describe('one finger', () => {
  it('only turns when it goes sideways, also when it drifts a little', () => {
    const { swipe, total } = hand()
    swipe([[100, 400], [112, 402], [160, 410], [220, 425]])
    expect(total(0)).toBeCloseTo((220 - 112) / 400)
    expect(total(1)).toBe(0)
  })

  it('only tilts when it goes up or down', () => {
    const { swipe, total } = hand()
    swipe([[100, 400], [102, 412], [108, 470], [118, 540]])
    expect(total(0)).toBe(0)
    expect(total(1)).toBeCloseTo((540 - 412) / 800)
  })

  it('does both when it starts at a slant, or clearly leaves its line', () => {
    const slant = hand()
    slant.swipe([[100, 400], [110, 410], [150, 450]])
    expect(slant.total(0)).toBeGreaterThan(0)
    expect(slant.total(1)).toBeGreaterThan(0)
    const bend = hand()
    bend.swipe([[100, 400], [112, 400], [140, 430], [150, 460], [150, 500]])
    expect(bend.total(1)).toBeGreaterThan(0)
  })

  it('is a tap while it hardly moves, and rests without a swing', () => {
    const { act, touch, swipe } = hand()
    swipe([[100, 400], [104, 403]])
    touch.up(1, 60)
    expect(act.turn).not.toHaveBeenCalled()
    swipe([[100, 400], [120, 400], [180, 400]])
    touch.up(1, 400)
    expect(act.fling).not.toHaveBeenCalled()
  })
})

describe('two fingers', () => {
  it('slide without zooming or turning until that is meant', () => {
    const { act, touch } = hand()
    touch.down(1, 100, 400, 0)
    touch.down(2, 200, 400, 5)
    expect(act.hold).toHaveBeenCalledWith(150, 400)
    for (let i = 1; i <= 10; i++) {
      touch.move(1, 100 + i * 3, 400 + i * 4, i * 10)
      touch.move(2, 200 + i * 3.1, 400 + i * 4.1, i * 10)
    }
    expect(act.carry.mock.lastCall).toEqual([180.5, 440.5, 1, expect.closeTo(0)])
    touch.move(2, 330, 441, 140)
    touch.move(2, 380, 441, 160)
    expect(act.carry.mock.lastCall?.[2]).toBeGreaterThan(1.2)
  })

  it('leave the house alone once one of them is lifted', () => {
    const { act, touch } = hand()
    touch.down(1, 100, 400, 0)
    touch.down(2, 200, 400, 5)
    touch.up(2, 50)
    touch.move(1, 300, 600, 70)
    touch.up(1, 80)
    expect(act.turn).not.toHaveBeenCalled()
    expect(act.fling).not.toHaveBeenCalled()
    expect(touch.busy).toBe(false)
  })
})
