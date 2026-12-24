import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import { calmAir } from '../model/air'
import type { DeviceNow } from '../model/live'
import { skyAt } from '../model/atmosphere'
import { seen } from '../scene/rest'
import type { HouseNow } from '../scene/view'

const lamp: DeviceNow = { condition: 'on', text: '8 W', power: 8, today: 0.1, temperature: null, warnings: [], facts: [], glow: { colour: [255, 220, 180], level: 0.5 } }
const base = (): HouseNow => ({
  devices: new Map([['lamp', lamp]]),
  rooms: new Map([['hal', { temperature: 20.1, motion: false }]]),
  streams: new Map([['grid', { power: 400, opacity: 1 }]]),
  home: new Set(),
  tint: false,
  ghost: false,
  sky: skyAt(exampleHouse(), Date.parse('2026-12-24T12:00:00Z'), calmAir),
  open: true,
})

describe('what of the live values can be seen', () => {
  it('leaves the picture alone when only numbers change', () => {
    const next = base()
    next.devices.set('lamp', { ...lamp, text: '9 W', power: 9, today: 0.2, facts: [{ name: 'Vermogen', value: '9 W' }] })
    next.rooms.set('hal', { temperature: 20.4, motion: false })
    next.streams.set('grid', { power: 401, opacity: 1 })
    expect(seen(next)).toEqual(seen(base()))
  })

  it('draws the house again for a lamp, a warning, the curtains and another view', () => {
    const { house } = seen(base())
    const other = (change: (now: HouseNow) => void): string => {
      const now = base()
      change(now)
      return seen(now).house
    }
    expect(other((n) => n.devices.set('lamp', { ...lamp, glow: null }))).not.toBe(house)
    expect(other((n) => n.devices.set('lamp', { ...lamp, glow: { colour: [255, 220, 180], level: 0.8 } }))).not.toBe(house)
    expect(other((n) => n.devices.set('lamp', { ...lamp, condition: 'unknown' }))).not.toBe(house)
    expect(other((n) => n.devices.set('lamp', { ...lamp, warnings: ['Batterij bijna leeg'] }))).not.toBe(house)
    expect(other((n) => (n.open = false))).not.toBe(house)
    expect(other((n) => (n.ghost = true))).not.toBe(house)
    expect(other((n) => n.streams.set('solar', { power: 900, opacity: 1 }))).not.toBe(house)
  })

  it('only follows the temperature while the floors are coloured by it', () => {
    const warm = (tint: boolean, temperature: number): string => seen({ ...base(), tint, rooms: new Map([['hal', { temperature, motion: false }]]) }).house
    expect(warm(true, 20)).not.toBe(warm(true, 23))
    expect(warm(false, 20)).toBe(warm(false, 23))
  })

  it('draws only the lights again when the power changes a lot or turns around, or someone moves', () => {
    const now = seen(base())
    const moved = seen({ ...base(), rooms: new Map([['hal', { temperature: 20.1, motion: true }]]) })
    expect(moved.house).toBe(now.house)
    expect(moved.lights).not.toBe(now.lights)
    for (const power of [2500, -400]) {
      const next = seen({ ...base(), streams: new Map([['grid', { power, opacity: 1 }]]) })
      expect(next.house).toBe(now.house)
      expect(next.lights).not.toBe(now.lights)
    }
  })
})
