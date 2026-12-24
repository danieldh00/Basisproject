import { describe, expect, it } from 'vitest'

import { exampleDevices } from '../demo/example'
import type { Device } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { lineOf, overviewOf } from '../model/overview'

const { devices } = exampleDevices()
const quiet: DeviceNow = { condition: 'quiet', text: '', power: null, today: null, temperature: null, warnings: [], facts: [], glow: null }
const of = (id: string): Device => {
  const found = devices.find((d) => d.id === id)
  if (found === undefined) throw new Error(`${id} is not in the example house`)
  return found
}
const now = (changes: Record<string, Partial<DeviceNow>>) => new Map(Object.entries(changes).map(([id, change]) => [id, { ...quiet, ...change }]))
const look = (changes: Record<string, Partial<DeviceNow>>, { use = null, present = true, list = devices }: { use?: number | null; present?: boolean; list?: Device[] } = {}) => {
  const states = now(changes)
  const overview = overviewOf(list, states, use, present)
  const ids = (some: Device[] | null) => some?.map((d) => d.id) ?? null
  return { line: lineOf(overview, states), alerts: ids(overview.alerts), lamps: ids(overview.lamps), others: ids(overview.others), rest: overview.rest, silent: ids(overview.silent) }
}

describe('the overview of the house', () => {
  it('says so when there is nothing to worry about, and nothing at all without values', () => {
    expect(look({ leeslamp: {} }).line).toEqual({ text: 'Niets om op te letten · niets aan', tone: 'calm' })
    expect(look({ leeslamp: { condition: 'unknown' } }).line).toBeNull()
    expect(look({}).line).toBeNull()
  })

  it('counts what needs attention and what is on', () => {
    expect(look({ afstandsbediening: { warnings: ['Batterij bijna leeg (1%)'] }, leeslamp: { condition: 'on' } }).line).toEqual({ text: '1 aandachtspunt · 1 ding aan', tone: 'warning' })
    const more = look({ afstandsbediening: { warnings: ['Batterij bijna leeg'] }, beweging: { warnings: ['Geen verbinding'] }, leeslamp: { condition: 'on' }, oven: { condition: 'on', power: 2100 } })
    expect(more.line?.text).toBe('2 aandachtspunten · 2 dingen aan')
  })

  it('puts smoke first, in words', () => {
    const found = look({ afstandsbediening: { warnings: ['Batterij bijna leeg'] }, 'rookmelder-keuken': { condition: 'on', warnings: ['Rook gemeten', 'Batterij bijna leeg'] } }, { list: [of('afstandsbediening'), of('rookmelder-keuken')] })
    expect(found.alerts).toEqual(['rookmelder-keuken', 'afstandsbediening'])
    expect(found.line).toEqual({ text: 'Rookmelder keuken: rook gemeten', tone: 'warning' })
  })

  it('names the largest user first, and leaves what is always on, small or not measured in the rest', () => {
    const found = look({ meterkast: { condition: 'on', power: 3000 }, wasmachine: { condition: 'on', power: 400 }, oven: { condition: 'on', power: 2000 }, koelkast: { condition: 'on', power: 60 }, server: { condition: 'on', power: 90 }, vaatwasser: { condition: 'on', power: 3 }, kerstverlichting: { condition: 'on' } }, { use: 3000 })
    expect(found.others).toEqual(['oven', 'wasmachine', 'kerstverlichting'])
    expect(found.rest).toBe(600)
  })

  it('does not count a device twice that another meter measures too', () => {
    const oven = of('oven')
    const inside: Device = { ...of('wasmachine'), within: oven.id }
    expect(look({ oven: { condition: 'on', power: 2000 }, wasmachine: { condition: 'on', power: 400 } }, { use: 2500, list: [oven, inside] }).rest).toBe(500)
  })

  it('takes a wall switch, and a plug that lamps of the house follow, for a lamp', () => {
    const plug: Device = { ...of('stekker'), lights: true }
    const found = look({ schakelaar: { condition: 'on' }, stekker: { condition: 'on' } }, { list: [of('schakelaar'), plug] })
    expect(found.lamps).toEqual(['schakelaar', 'stekker'])
    expect(found.others).toEqual([])
  })

  it('names a lamp without contact, but not as something that needs attention', () => {
    const found = look({ logeerlamp: { condition: 'unknown' }, leeslamp: {} })
    expect(found.silent).toEqual(['logeerlamp'])
    expect(found.line?.tone).toBe('calm')
  })

  it('says nothing about batteries and faults of a past moment', () => {
    const past = look({ leeslamp: { condition: 'on' }, logeerlamp: { condition: 'unknown' } }, { present: false })
    expect(past.alerts).toBeNull()
    expect(past.silent).toEqual([])
    expect(past.line).toEqual({ text: '1 ding aan', tone: 'plain' })
    expect(look({ leeslamp: {} }, { present: false }).line).toBeNull()
  })
})
