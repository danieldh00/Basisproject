import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { HouseDayLog, HouseHistory, HouseStates } from '@/api/house'

import { exampleDevices, exampleHouse } from '../demo/example'
import { calmAir } from '../model/air'
import { airOf, sampleAt, skyAt } from '../model/atmosphere'
import { energyNow } from '../model/live'
import { averageAt, boundsOf, minutesOf, momentOf, statesAt } from '../model/moment'
import { moonAt, skyward, sunAt } from '../model/sky'
import { weatherAt } from '../model/weather'
import DaySlider from '../panels/DaySlider.vue'
import { useMoment } from '../useMoment'

const HOUR = 3_600_000
const file = exampleDevices()
const now = Date.parse('2026-12-22T14:00:00Z')
const seconds = (iso: string): number => Date.parse(iso) / 1000
const log: HouseDayLog = {
  status: 'ready', newer: 'none',
  fetched_at: '2026-12-22T13:55:00Z',
  weather: [
    { at: seconds('2026-12-22T06:00:00Z'), condition: 'snowy', temperature: -1 },
    { at: seconds('2026-12-22T09:00:00Z'), condition: 'cloudy', temperature: 0, wind: 18, bearing: 270, clouds: 90 },
  ],
  lamps: { 'light.voorbeeld_leeslamp': [[seconds('2026-12-21T23:00:00Z'), false, null, null, null], [seconds('2026-12-22T07:00:00Z'), true, 128, 2700, null]] },
  persons: { 'person.a': [[seconds('2026-12-21T23:00:00Z'), true], [seconds('2026-12-22T07:30:00Z'), false]], 'person.b': [[seconds('2026-12-22T12:00:00Z'), true]] },
}
const data: HouseStates = {
  connected: true,
  error: null,
  commands: [],
  live: true,
  seen_at: new Date(now).toISOString(),
  states: {},
  forecast: {
    fetched_at: new Date(now).toISOString(),
    failed: false,
    hours: [{ time: '2026-12-22T14:00:00Z', condition: 'rainy', temperature: 4, precipitation: 2 }, { time: '2026-12-22T15:00:00Z', condition: 'pouring', temperature: 3, precipitation: 5 }],
    days: [{ time: '2026-12-25T11:00:00Z', condition: 'sunny', temperature: 6, templow: -2 }],
  },
}

describe('the clock of a day', () => {
  it('follows Dutch time, also on the days the clock changes', () => {
    expect(new Date(momentOf('2026-12-22', 9 * 60)).toISOString()).toBe('2026-12-22T08:00:00.000Z')
    expect(new Date(momentOf('2026-07-01', 9 * 60)).toISOString()).toBe('2026-07-01T07:00:00.000Z')
    expect(minutesOf(now)).toBe(15 * 60)
    const hours = (date: string): number => (boundsOf(date)[1] - boundsOf(date)[0]) / HOUR
    expect([hours('2026-03-29'), hours('2026-12-22'), hours('2026-10-25')]).toEqual([23, 24, 25])
  })

  it('is live near the present, measured before it and a forecast after it', () => {
    const moment = useMoment(() => now, () => now + 72 * HOUR)
    expect([moment.live.value, moment.label.value]).toEqual([true, 'live'])
    moment.go(now - 3 * HOUR)
    expect([moment.live.value, moment.label.value]).toEqual([false, 'measured'])
    moment.go(now + 3 * HOUR)
    expect(moment.label.value).toBe('forecast')
    moment.go(now + 60_000)
    expect(moment.live.value).toBe(true)
    moment.goDay('2026-12-21')
    expect([moment.date.value, minutesOf(moment.at.value)]).toEqual(['2026-12-21', 15 * 60])
    moment.goDay('2027-02-01')
    expect(moment.date.value).toBe('2026-12-25')
    moment.back()
    expect(moment.live.value).toBe(true)
  })
})

describe('another moment', () => {
  it('knows who was at home then, and says nothing about somebody it did not see yet', () => {
    const home = (iso: string): (string | undefined)[] => {
      const states = statesAt(file, Date.parse(iso), null, log, now, { azimuth: 180, elevation: 10 })
      return ['person.a', 'person.b'].map((id) => states[id]?.state)
    }
    expect(home('2026-12-22T06:00:00Z')).toEqual(['home', undefined])
    expect(home('2026-12-22T11:00:00Z')).toEqual(['not_home', undefined])
    expect(home('2026-12-22T13:00:00Z')).toEqual(['not_home', 'home'])
  })

  const at = Date.parse('2026-12-22T11:20:00Z')
  const history: HouseHistory = {
    status: 'ready', newer: 'none',
    fetched_at: null,
    readings: {},
    start: '2026-12-21T23:00:00Z',
    end: '2026-12-22T23:00:00Z',
    series: Object.fromEntries(([[file.energy?.imported, 0.1], [file.energy?.exported, 0.04], [file.energy?.solarEnergy, 0.2]] as const).map(([id, change]) => [id ?? '', [{ start: seconds('2026-12-22T11:00:00Z'), change, mean: null, min: null, max: null }]])),
  }

  it('shows the lamps of then', () => {
    const lamp = (iso: string): string | undefined => statesAt(file, Date.parse(iso), null, log, now, { azimuth: 0, elevation: 10 })['light.voorbeeld_leeslamp']?.state
    expect([lamp('2026-12-22T06:59:00Z'), lamp('2026-12-22T07:01:00Z'), lamp('2026-12-21T20:00:00Z')]).toEqual(['off', 'on', undefined])
  })

  it('counts what went to the grid and came back in the same hour both ways', () => {
    const states = statesAt(file, at, history, log, now, { azimuth: 180, elevation: 14 })
    const energy = energyNow(file, states, at, averageAt(file.energy?.exported, at, history, now))
    const whole = Object.fromEntries(Object.entries(energy).map(([k, v]) => [k, typeof v === 'number' ? Math.round(v) : v]))
    expect(whole).toMatchObject({ fromGrid: 100, toGrid: 40, solar: 200, use: 260, solarToHouse: 160 })
  })

  it('has no power for an hour without a measurement', () => {
    const early = Date.parse('2026-12-22T05:00:00Z')
    expect(energyNow(file, statesAt(file, early, history, log, now, { azimuth: 90, elevation: -20 }), early)).toMatchObject({ grid: null, use: null })
  })

  it('tells recorded from forecast weather and never makes any up', () => {
    expect(weatherAt(data, log, at, now)).toMatchObject({ label: 'measured', known: true, condition: 'Bewolkt', temperature: 0 })
    expect(weatherAt(data, log, now + HOUR, now)).toMatchObject({ label: 'forecast', known: true, condition: 'Zware regen' })
    expect(weatherAt(data, null, Date.parse('2026-12-25T14:00:00Z'), now)).toMatchObject({ label: 'forecast', whole: true, condition: 'Zonnig', high: 6, low: -2 })
    expect(weatherAt(data, null, Date.parse('2026-12-01T14:00:00Z'), now)).toMatchObject({ label: 'measured', known: false, condition: 'Geen gegevens', temperature: null, hours: [] })
  })
})

describe('the sky', () => {
  it('puts the sun where it really is', () => {
    const noon = sunAt(Date.parse('2026-06-21T11:40:00Z'), [52.2, 5.4])
    expect(noon.elevation).toBeCloseTo(61.2, 0)
    expect(Math.abs(noon.azimuth - 180)).toBeLessThan(3)
    expect(sunAt(Date.parse('2026-12-21T11:37:00Z'), [52.2, 5.4]).elevation).toBeCloseTo(14.4, 0)
    expect(sunAt(Date.parse('2026-12-21T23:37:00Z'), [52.2, 5.4]).elevation).toBeLessThan(-55)
  })

  it('knows a full moon from a new one', () => {
    expect(moonAt(Date.parse('2026-12-24T01:28:00Z'), [52.2, 5.4]).lit).toBeGreaterThan(0.98)
    expect(moonAt(Date.parse('2026-12-09T00:52:00Z'), [52.2, 5.4]).lit).toBeLessThan(0.02)
  })

  it('turns with the house', () => {
    const [x, y, z] = skyward({ azimuth: 180, elevation: 0 }, 0)
    expect([Math.round(x), Math.round(y), Math.round(z)]).toEqual([0, 0, 1])
  })

  it('leaves snow only when it is likely, and a street wet for a while', () => {
    const at = Date.parse('2026-12-22T09:30:00Z')
    const before = log.weather.map((w) => ({ ...w, at: w.at * 1000 }))
    expect(airOf(sampleAt(before, at), before).white).toBeGreaterThan(0.5)
    expect(airOf({ at, condition: 'cloudy', temperature: 5 }, before).white).toBe(0)
    expect(airOf({ at, condition: 'cloudy', temperature: 5 }, [{ at: at - HOUR, condition: 'rainy' }]).wet).toBeGreaterThan(0)
    expect(airOf({ at, condition: 'cloudy', temperature: 5, wind: 36 })).toMatchObject({ wet: 0, rain: 0, wind: 10 })
    expect(sampleAt(before, at + 9 * HOUR)).toBeNull()
  })

  it('takes the place of the house file, or the middle of the country', () => {
    expect(skyAt(exampleHouse(), now, calmAir).sun.elevation).toBeCloseTo(sunAt(now, exampleHouse().outside.location ?? [52.2, 5.4]).elevation, 1)
  })
})

describe('the time slider', () => {
  it('moves by keyboard, says what it shows and goes back with one tap', async () => {
    const moment = useMoment(() => now, () => now + 72 * HOUR)
    const slider = mount(DaySlider, { props: { moment } })
    const thumb = slider.get('[role="slider"]')
    expect(thumb.attributes('aria-valuetext')).toContain('Live')
    await thumb.trigger('keydown', { key: 'PageDown' })
    expect(minutesOf(moment.at.value)).toBe(14 * 60)
    expect(thumb.attributes('aria-valuetext')).toBe('Vandaag 14:00, Gemeten')
    await slider.get('[aria-label="Volgende dag"]').trigger('click')
    expect(moment.date.value).toBe('2026-12-23')
    expect(slider.text()).toContain('Verwachting')
    await slider.findAll('button').find((b) => b.text() === 'Terug naar live')?.trigger('click')
    expect(moment.live.value).toBe(true)
  })
})
