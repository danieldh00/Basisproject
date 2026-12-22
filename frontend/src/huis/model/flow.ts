import type { StreamNow } from '../scene/streams'

import type { Device, HouseDevices } from './devices'
import { consumes, counts, kwh, watts, type DeviceNow, type EnergyNow } from './live'
import type { HouseModel } from './schema'

/** Which streams are shown in a view, and what is known about one of them. */
export interface FlowView {
  level: number | null
  room: string | null
  /** The see-through energy view; otherwise the streams stay in the background. */
  energy: boolean
  shown: boolean
}
const LARGEST = 4
/** Less than this is no "large consumer". */
const WORTH_WATTS = 5

export function flows(house: HouseModel, file: HouseDevices, view: FlowView, energy: EnergyNow, devices: Map<string, DeviceNow>): Map<string, StreamNow> {
  const result = new Map<string, StreamNow>()
  const roles = file.energy
  if (roles === undefined || (!view.shown && !view.energy)) return result
  const add = (id: string, power: number | null): void => {
    if (power !== null && Math.abs(power) >= 1) result.set(id, { power, opacity: view.energy ? 1 : 0.8 })
  }
  const powerOf = (d: Device): number | null => devices.get(d.id)?.power ?? null
  const measured = file.devices.filter((d) => d.placed && consumes(d))
  const level = view.level === null ? undefined : house.levels[view.level]
  const here = (d: Device | undefined): boolean => d !== undefined && level !== undefined && d.level === level.id && (view.room === null || d.room === view.room)
  const find = (id: string | undefined): Device | undefined => file.devices.find((d) => d.id === id)

  if (view.room === null || here(find(roles.meter))) add('grid', energy.grid)
  if (view.room === null || here(find(roles.meter)) || here(find(roles.inverter))) add('solar', energy.solar)
  if (level === undefined) {
    if (!view.energy) return result
    add('unmeasured', energy.unmeasured)
    const largest = measured.flatMap((d) => {
      const power = powerOf(d)
      return power === null || power < WORTH_WATTS ? [] : [{ id: d.id, power }]
    })
    largest.sort((a, b) => b.power - a.power).slice(0, LARGEST).forEach((d) => {
      add(d.id, d.power)
    })
    return result
  }
  if (view.room === null && roles.unmeasured?.level === level.id) add('unmeasured', energy.unmeasured)
  measured.filter(here).forEach((d) => {
    add(d.id, powerOf(d))
  })
  return result
}

export interface StreamFacts {
  title: string
  from: string
  to: string
  power: string
  today: string | null
  todayName: string
  note: string | null
}

/** From, to, power now and use today of one stream. */
export function streamFacts(id: string, file: HouseDevices, energy: EnergyNow, devices: Map<string, DeviceNow>, counter: ((id: string | undefined) => number | null) | null): StreamFacts {
  // Without a counter it is about another moment, and nothing is said about today.
  const today = counter ?? ((): null => null)
  const roles = file.energy
  const show = (n: number | null): string => (n === null ? 'Niet beschikbaar' : watts(Math.abs(n)))
  const amount = (n: number | null): string | null => (n === null ? null : kwh(n))
  if (id === 'grid') {
    const back = energy.grid !== null && energy.grid < 0
    return {
      title: back ? 'Naar het net' : 'Van het net',
      from: back ? 'Meterkast' : 'Stroomnet',
      to: back ? 'Stroomnet' : 'Meterkast',
      power: show(energy.grid),
      today: amount(today(back ? roles?.exported : roles?.imported)),
      todayName: back ? 'Vandaag teruggeleverd' : 'Vandaag van het net',
      note: null,
    }
  }
  if (id === 'solar') {
    return { title: 'Zonnestroom', from: 'Zonnepanelen', to: 'Meterkast', power: show(energy.solar), today: amount(today(roles?.solarEnergy)), todayName: 'Vandaag opgewekt', note: null }
  }
  const mix = energy.use === null || energy.use < 1 || energy.solarToHouse === null
    ? null
    : `In de meterkast komt alles samen. ${counter === null ? 'Toen was' : 'Nu is'} ${String(Math.round((energy.solarToHouse / energy.use) * 100))}% daarvan eigen zon.`
  if (id === 'unmeasured') {
    const taken = today(roles?.imported)
    const sun = roles?.solarEnergy === undefined ? 0 : today(roles.solarEnergy)
    const given = roles?.exported === undefined ? 0 : today(roles.exported)
    const each = file.devices.filter(counts).map((d) => devices.get(d.id)?.today ?? null)
    const known = taken !== null && sun !== null && given !== null && each.every((n) => n !== null)
    return {
      title: 'Niet gemeten',
      from: 'Meterkast',
      to: 'De rest van het huis',
      power: show(energy.unmeasured),
      today: known ? kwh(Math.max(0, taken + sun - given - each.reduce((a, b) => a + b, 0))) : null,
      todayName: 'Verbruik vandaag',
      note: 'Alles zonder eigen meter: het verbruik van het huis min de gemeten apparaten.',
    }
  }
  const device = file.devices.find((d) => d.id === id)
  const now = devices.get(id)
  return { title: device?.name ?? id, from: 'Meterkast', to: device?.name ?? id, power: show(now?.power ?? null), today: amount(now?.today ?? null), todayName: 'Verbruik vandaag', note: mix }
}
