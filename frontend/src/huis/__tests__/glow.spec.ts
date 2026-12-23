import { Mesh, MeshBasicMaterial } from 'three'
import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { Glow, panes } from '../scene/glow'
import { litUniforms } from '../scene/lit'

const opacities = (glow: Glow): number[] => glow.group.children.flatMap((m) => (m instanceof Mesh && m.material instanceof MeshBasicMaterial ? [m.material.opacity] : []))

/** The example house with one lamp, and with closed blinds behind every window of its room when asked. */
function make(blinds: boolean) {
  const house = structuredClone(exampleHouse())
  const [first] = panes(house)
  if (first === undefined) throw new Error('no windows')
  const level = house.levels.find((l) => l.rooms.some((r) => r.id === first.room))
  const some = level?.items[0]
  if (level === undefined || some === undefined) throw new Error('no items')
  level.items = level.items.filter((i) => i.shape !== 'blinds' && i.shape !== 'curtain')
  if (blinds) {
    for (const { corners: [a, b] } of panes(house).filter((p) => p.room === first.room)) {
      const turn = (Math.atan2(b[1] - a[1], b[0] - a[0]) * 180) / Math.PI
      level.items.push({ ...some, shape: 'blinds', at: [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2, 0.7], size: [Math.hypot(b[0] - a[0], b[1] - a[1]), 0.06, 1.6], turn })
    }
  }
  const lit = litUniforms()
  const glow = new Glow(house, lit)
  const file = { devices: [{ id: 'lamp', room: first.room }] } as unknown as HouseDevices
  const lamp = (brightness: number | null): void => {
    glow.update(file, new Map([['lamp', { glow: brightness === null ? null : { colour: [255, 200, 140], level: brightness } } as unknown as DeviceNow]]))
  }
  const strongest = (): number => Math.max(0, ...opacities(glow))
  return { glow, lit, lamp, strongest, room: first.room }
}

describe('lamps seen through the windows of the closed house', () => {
  it('lights the room behind the glass only in the dark, and only with a lamp on', () => {
    const { glow, lit, lamp } = make(false)
    lamp(1)
    expect(lit.uLitCount.value).toBe(0)
    glow.night(1, true)
    expect(lit.uLitCount.value).toBe(1)
    const bright = lit.uLitLight.value[0]?.length() ?? 0
    lamp(0.2)
    expect(lit.uLitLight.value[0]?.length()).toBeLessThan(bright * 0.6)
    lamp(null)
    expect(lit.uLitCount.value).toBe(0)
    expect(glow.group.visible).toBe(false)
  })

  it('never puts a bright pane in front of a window', () => {
    const { glow, lamp, strongest } = make(false)
    lamp(1)
    glow.night(1, true)
    expect(strongest()).toBeGreaterThan(0)
    expect(strongest()).toBeLessThan(0.2)
  })

  it('lets only a line of light past closed blinds', () => {
    const { glow, lamp } = make(true)
    lamp(1)
    glow.night(1, true)
    const shown = (): number[] => opacities(glow).filter((o) => o > 0)
    const open = shown()
    glow.night(1, false)
    const closed = shown()
    expect(closed.length).toBe(open.length + 1)
    expect(Math.min(...closed)).toBeLessThan(Math.min(...open))
  })
})
