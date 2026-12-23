import { describe, expect, it } from 'vitest'

import { Cars } from '../scene/cars'

describe('cars on the parking lot', () => {
  const cars = new Cars([
    { model: 'hatchback', paint: '#101112', at: [12, 9], turn: 0, person: 'person.sam' },
    { model: 'city', paint: '#b01818', at: [12, 12], turn: 180, person: 'person.robin' },
  ], 0)
  const there = (): boolean[] => cars.group.children.map((c) => c.visible)

  it('are only there while their owner is known to be at home', () => {
    expect(there()).toEqual([false, false])
    expect(cars.update(new Set(['person.robin']))).toBe(true)
    expect(there()).toEqual([false, true])
    expect(cars.update(new Set(['person.robin']))).toBe(false)
    expect(cars.update(new Set())).toBe(true)
    expect(there()).toEqual([false, false])
  })

  it('stand on the ground with finite geometry', () => {
    cars.group.traverse((o) => {
      if (!('geometry' in o)) return
      const { geometry } = o as unknown as { geometry: { getAttribute: (n: string) => { array: Float32Array } } }
      expect([...geometry.getAttribute('position').array].every(Number.isFinite)).toBe(true)
    })
    expect(cars.group.children[0]?.position.toArray()).toEqual([12, 0, -9])
  })
})
