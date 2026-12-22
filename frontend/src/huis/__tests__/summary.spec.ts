import { describe, expect, it } from 'vitest'

import { exampleDevices } from '../demo/example'
import type { Device } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { summary } from '../model/summary'

const { devices } = exampleDevices()
const quiet: DeviceNow = { condition: 'quiet', text: '', power: null, today: null, temperature: null, warnings: [], facts: [], glow: null }
const of = (test: (d: Device) => boolean): Device => {
  const found = devices.find(test)
  if (found === undefined) throw new Error('not in the example house')
  return found
}
const lamp = of((d) => d.kind === 'lamp')
const lamps = devices.filter((d) => ['lamp', 'ceiling-lamp', 'outdoor-lamp'].includes(d.kind))
const alarm = of((d) => d.kind === 'smoke-alarm')
const fridge = of((d) => d.kind === 'fridge')
const meter = of((d) => d.kind === 'grid-meter')
const now = (...changes: [Device, Partial<DeviceNow>][]) => new Map(changes.map(([d, change]) => [d.id, { ...quiet, ...change }]))

describe('the line of the overview', () => {
  it('is gone when there is nothing to report', () => {
    expect(summary(devices, new Map())).toEqual([])
    expect(summary(devices, now([lamp, {}], [fridge, { power: 3 }]))).toEqual([])
  })

  it('puts smoke before an empty battery', () => {
    const facts = summary([lamp, fridge, alarm], now(
      [lamp, { warnings: ['Batterij bijna leeg (1%)'] }],
      [fridge, { warnings: ['Geen verbinding'] }],
      [alarm, { condition: 'on', warnings: ['Rook gemeten', 'Batterij bijna leeg'] }],
    ))
    expect(facts.map((f) => f.text)).toEqual([`${alarm.name}: rook gemeten`, `${lamp.name}: batterij bijna leeg`])
  })

  it('names the largest user and never the meter of the whole house', () => {
    const facts = summary(devices, now([meter, { power: 900 }], [fridge, { power: 120 }]))
    expect(facts).toEqual([{ id: fridge.id, text: expect.stringMatching(/120\sW$/) as string, warning: false }])
  })

  it('names one lamp and counts more', () => {
    expect(summary(devices, now([lamp, { condition: 'on' }]))).toEqual([{ id: lamp.id, text: `${lamp.name} aan`, warning: false }])
    expect(lamps.length).toBeGreaterThan(1)
    expect(summary(devices, now(...lamps.map((d): [Device, Partial<DeviceNow>] => [d, { condition: 'on' }])))).toEqual([{ id: 'lights', text: `${String(lamps.length)} lampen aan`, warning: false }])
  })
})
