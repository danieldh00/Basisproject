import { computed, type ComputedRef, type Ref } from 'vue'

import { houseErrorLabel } from '@/api/house'

import type { Sky } from './model/air'
import { airOf, liveSample, liveSun, skyAt } from './model/atmosphere'
import { curtainsOpen } from './model/curtains'
import type { HouseDevices } from './model/devices'
import { counted, withThisHour } from './model/history'
import { consumes, deviceNow, energyNow, readNumber, roomNow, type DeviceNow, type EnergyNow, type RoomNow } from './model/live'
import { averageAt, logSamples, statesAt } from './model/moment'
import type { HouseModel } from './model/schema'
import { MIDDLE, sunAt } from './model/sky'
import { sampleOf, weatherAt, weatherNow, type WeatherNow } from './model/weather'
import type { HouseSource } from './source'
import { useAsked } from './useAsked'
import { useControl, type HouseControl } from './useControl'
import { useHistory } from './useHistory'
import { useHouseLive } from './useHouseLive'
import { useMoment, type Moment } from './useMoment'

export interface HouseData {
  /** Everything below is about this moment; `live`, `value`, `today` and `persons` are always about now. */
  moment: Moment
  sky: ComputedRef<Sky>
  /** The curtains and blinds are drawn open. */
  open: ComputedRef<boolean>
  /** The recorded day of a past moment is still being fetched, or could not be. */
  record: ComputedRef<'loading' | 'ready' | 'failed'>
  devices: ComputedRef<Map<string, DeviceNow>>
  rooms: ComputedRef<Map<string, RoomNow>>
  energy: ComputedRef<EnergyNow>
  weather: ComputedRef<WeatherNow | null>
  /** What a meter says now; null when Home Assistant has no value. */
  value: (id: string | undefined) => number | null
  /** What a meter counted since midnight. */
  today: (id: string | undefined) => number | null
  persons: ComputedRef<{ name: string; home: boolean | null }[]>
  /** Who is at home at this moment, as their id in Home Assistant. Nobody is, as far as known, on a day without a record or in the future. */
  home: ComputedRef<ReadonlySet<string>>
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
export function useHouse(model: HouseModel, file: () => HouseDevices, source: HouseSource): HouseData {
  let waiting = (): boolean => false
  const { data, error, look } = useHouseLive(source.states, () => waiting())
  const forecast = computed(() => data.value?.forecast ?? null)
  const at = computed(() => (data.value?.seen_at == null ? Date.now() : Date.parse(data.value.seen_at)))
  const moment = useMoment(() => at.value, () => {
    const ends = [...(forecast.value?.hours ?? []), ...(forecast.value?.days ?? [])].map((h) => Date.parse(h.time))
    return ends.length === 0 ? null : Math.max(...ends)
  })
  const control = useControl(file, computed(() => data.value), source.command, look, Date.now, moment.live)
  waiting = () => file().devices.some((d) => control.busy(d.id))
  const live = computed(() => data.value?.live === true)
  const states = computed(() => (live.value ? (data.value?.states ?? {}) : {}))
  const value = (id: string | undefined): number | null => readNumber(states.value, id)
  const day = useHistory(() => ({ period: 'day', date: moment.today.value }), source.history)
  /** A history of yesterday stays a moment after midnight; it says nothing about today. */
  const soFar = computed(() => (day.data.value === null || Date.parse(day.data.value.end) <= at.value ? null : withThisHour(day.data.value, value, at.value)))
  const today = (id: string | undefined): number | null => (soFar.value === null || value(id) === null ? null : counted(soFar.value, id))

  // Another day than today: its meters and its weather and lamps. Those of today are always followed.
  const elsewhere = computed(() => (moment.date.value < moment.today.value ? moment.date.value : null))
  const thatDay = useHistory(() => (elsewhere.value === null ? null : { period: 'day', date: elsewhere.value }), source.history)
  const todayLog = useAsked(() => moment.today.value, source.day)
  const thatLog = useAsked(() => elsewhere.value, source.day)
  const answered = <A>(asked: { data: Ref<A | null>; key: Ref<string | null> }, question: unknown): A | null => (asked.key.value === JSON.stringify(question) ? asked.data.value : null)
  const log = computed(() => (elsewhere.value === null ? answered(todayLog, moment.today.value) : answered(thatLog, elsewhere.value)))
  const meters = computed(() => (elsewhere.value === null ? soFar.value : answered(thatDay, { period: 'day', date: elsewhere.value })))
  const shown = computed(() => (moment.live.value ? states.value : moment.label.value === 'forecast' ? {} : statesAt(file(), moment.at.value, meters.value, log.value, at.value, sunAt(moment.at.value, model.outside.location ?? MIDDLE))))
  const sky = computed(() => {
    if (moment.live.value) {
      const sample = liveSample(file(), states.value, at.value)
      const hour = forecast.value?.hours.find((h) => Date.parse(h.time) <= at.value && at.value < Date.parse(h.time) + 3_600_000)
      const air = airOf(sample === null ? null : { ...sample, rain: hour?.precipitation }, logSamples(answered(todayLog, moment.today.value)))
      return skyAt(model, at.value, air, liveSun(file(), states.value))
    }
    const { sample, before } = sampleOf(data.value, log.value, moment.at.value, at.value)
    return skyAt(model, moment.at.value, airOf(sample, before))
  })

  const devices = computed(() => new Map(file().devices.map((d) => {
    const now = deviceNow(d, shown.value, moment.at.value)
    if (!moment.live.value) return [d.id, now.condition === 'unknown' ? { ...now, text: 'Geen gegevens' } : now]
    return [d.id, { ...now, today: d.kind === 'inverter' || consumes(d) ? today(d.entities.energy) : null }]
  })))
  const rooms = computed(() => {
    const ids = new Set(file().devices.flatMap((d) => (d.room === undefined ? [] : [d.room])))
    return new Map([...ids].map((id) => [id, roomNow(file().devices.filter((d) => d.room === id), devices.value)]))
  })
  return {
    moment,
    sky,
    open: computed(() => curtainsOpen(model, moment.live.value ? at.value : moment.at.value, sky.value.sun.elevation)),
    record: computed(() => (log.value !== null ? 'ready' : (elsewhere.value === null ? todayLog : thatLog).status.value === 'failed' ? 'failed' : 'loading')),
    devices,
    rooms,
    energy: computed(() => energyNow(file(), shown.value, moment.at.value, moment.live.value ? null : averageAt(file().energy?.exported, moment.at.value, meters.value, at.value))),
    weather: computed(() => (!moment.live.value ? weatherAt(data.value, log.value, moment.at.value, at.value) : data.value === null ? null : weatherNow(file(), { ...data.value, states: states.value }, at.value))),
    value,
    today,
    persons: computed(() => file().persons.map((p) => {
      const state = states.value[p.entity]?.state
      return { name: p.name, home: state === 'home' ? true : state === 'not_home' ? false : null }
    })),
    home: computed(() => new Set(file().persons.filter((p) => shown.value[p.entity]?.state === 'home').map((p) => p.entity))),
    live,
    seenAt: computed(() => data.value?.seen_at ?? null),
    problem: computed(() => error.value ?? (data.value?.connected === false ? 'Er is nog geen koppeling met Home Assistant.' : houseErrorLabel(data.value?.error ?? null))),
    loaded: computed(() => data.value !== null || error.value !== null),
    control,
  }
}
