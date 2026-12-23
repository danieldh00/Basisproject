import { describe, expect, it, vi } from 'vitest'

import { exampleHouse } from '../demo/example'
import { Viewer } from '../scene/viewer'

const insets = { top: 117, right: 8, bottom: 142, left: 8 }

describe('the cut house', () => {
  it('stays where the camera arrives, also after an open floor on a phone', () => {
    const viewer = new Viewer(document.createElement('canvas'), exampleHouse(), { placed: () => undefined, shown: () => undefined }, false, vi.fn())
    // The first size that comes in is that of an open floor, which is looked at from nearby.
    viewer.show({ level: 0, room: null }, undefined, true)
    viewer.resize(393, 810, insets)
    viewer.show({ level: null, room: null }, undefined, false)
    expect(viewer.fly(performance.now() + 2000)).toBe(true)
    const arrived = viewer.camera.position.clone()
    for (let i = 0; i < 5; i++) viewer.roam(0.02)
    expect(viewer.camera.position.distanceTo(arrived)).toBeLessThan(0.01)
    viewer.show({ level: null, room: null, cut: -1 }, undefined, false)
    viewer.fly(performance.now() + 2000)
    const beside = viewer.camera.position.clone()
    for (let i = 0; i < 5; i++) viewer.roam(0.02)
    expect(viewer.camera.position.distanceTo(beside)).toBeLessThan(0.01)
  })
})

describe('a tap on a floor that is not ready yet', () => {
  it('sends the camera there at once and lets it finish that flight when the floor opens', () => {
    const viewer = new Viewer(document.createElement('canvas'), exampleHouse(), { placed: () => undefined, shown: () => undefined }, false, vi.fn())
    viewer.resize(393, 810, insets)
    viewer.show({ level: null, room: null }, undefined, true)
    const start = viewer.camera.position.clone()
    viewer.approach({ level: 1, room: null })
    // The house itself is still closed.
    expect(viewer.shown).toBeNull()
    viewer.fly(performance.now() + 2000)
    const arrived = viewer.camera.position.clone()
    expect(arrived.distanceTo(start)).toBeGreaterThan(1)
    viewer.show({ level: 1, room: null }, undefined, false)
    viewer.fly(performance.now() + 2000)
    expect(viewer.shown).toBe(1)
    expect(viewer.camera.position.distanceTo(arrived)).toBeLessThan(0.1)
  })
})
