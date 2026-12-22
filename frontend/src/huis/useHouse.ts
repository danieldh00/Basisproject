import { computed, type ComputedRef, type Ref } from 'vue'

import { houseErrorLabel } from '@/api/house'

import type { HouseDevices } from './model/devices'
import { counted, isoDate, withThisHour } from './model/history'
import { consumes, deviceNow, energyNow, readNumber, roomNow, type DeviceNow, type EnergyNow, type RoomNow } from './model/live'
import { weatherNow, type WeatherNow } from './model/weather'
import type { HouseSource } from './source'
import { useControl, type HouseControl } from './useControl'
import { useHistory } from './useHistory'
import { useHouseLive } from './useHouseLive'

export interface HouseData {
  devices: ComputedRef<Map<string, DeviceNow>>
  rooms: ComputedRef<Map<string, RoomNow>>
  energy: ComputedRef<EnergyNow>
  weather: ComputedRef<WeatherNow | null>
  /** What a meter says now; null when Home Assistant has no value. */
  value: (id: string | undefined) => number | null
  /** What a meter counted since midnight. */
  today: (id: string | undefined) => number | null
  persons: ComputedRef<{ name: string; home: boolean | null }[]>
  live: ComputedRef<boolean>
  /** Time of the last good read. */
  seenAt: ComputedRef<string | null>
  problem: ComputedRef<string | null>
  loaded: Ref<boolean>
  control: HouseControl
}

/**
 * Everything live on the page, from one request every two seconds. When the values are not live, every device becomes
 * "niet beschikbaar": the page never shows an old value as if it were current.
 */
export function useHouse(file: () => HouseDevices, source: HouseSource): HouseData {
  let waiting = (): boolean => false
  const { data, error, look } = useHouseLive(source.states, () => waiting())
  const control = useControl(file, computed(() => data.value), source.command, look)
  waiting = () => file().devices.some((d) => control.busy(d.id))
  const live = computed(() => data.value?.live === true)
  const states = computed(() => (live.value ? (data.value?.states ?? {}) : {}))
  const at = computed(() => (data.value?.seen_at == null ? Date.now() : Date.parse(data.value.seen_at)))
  const value = (id: string | undefined): number | null => readNumber(states.value, id)
  const day = useHistory(() => ({ period: 'day', date: isoDate(new Date(at.value)) }), source.history)
  /** A history of yesterday stays a moment after midnight; it says nothing about today. */
  const soFar = computed(() => (day.data.value === null || Date.parse(day.data.value.end) <= at.value ? null : withThisHour(day.data.value, value, at.value)))
  const today = (id: string | undefined): number | null => (soFar.value === null || value(id) === null ? null : counted(soFar.value, id))
  const devices = computed(() => new Map(file().devices.map((d) => [d.id, { ...deviceNow(d, states.value, at.value), today: d.kind === 'inverter' || consumes(d) ? today(d.entities.energy) : null }])))
  const rooms = computed(() => {
    const ids = new Set(file().devices.flatMap((d) => (d.room === undefined ? [] : [d.room])))
    return new Map([...ids].map((id) => [id, roomNow(file().devices.filter((d) => d.room === id), devices.value)]))
  })
  return {
    devices,
    rooms,
    energy: computed(() => energyNow(file(), states.value, at.value)),
    weather: computed(() => (data.value === null ? null : weatherNow(file(), { ...data.value, states: states.value }, at.value))),
    value,
    today,
    persons: computed(() => file().persons.map((p) => {
      const state = states.value[p.entity]?.state
      return { name: p.name, home: state === 'home' ? true : state === 'not_home' ? false : null }
    })),
    live,
    seenAt: computed(() => data.value?.seen_at ?? null),
    problem: computed(() => error.value ?? (data.value?.connected === false ? 'Er is nog geen koppeling met Home Assistant.' : houseErrorLabel(data.value?.error ?? null))),
    loaded: computed(() => data.value !== null || error.value !== null),
    control,
  }
}
