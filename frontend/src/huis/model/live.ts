import type { HouseStates } from '@/api/house'

import type { Device, HouseDevices } from './devices'

/**
 * What the states of Home Assistant mean for a device and for the whole house. Pure, so every rule about old, missing
 * and stale values can be tested: a value that is not known is null, never zero.
 */
type States = HouseStates['states']
export type EntityState = States[string]

const MISSING = ['unavailable', 'unknown', '']
/** The inverter answers every five minutes; after this many minutes its value is too old to count with. */
const SOLAR_MINUTES = 20
const LOW_BATTERY = 15

export function read(states: States, id: string | undefined): EntityState | null {
  const found = id === undefined ? undefined : states[id]
  return found === undefined || MISSING.includes(found.state) ? null : found
}
export function readNumber(states: States, id: string | undefined): number | null {
  const found = read(states, id)
  const value = found === null ? NaN : Number(found.state)
  return Number.isFinite(value) ? value : null
}

const decimals = (max: number, min = 0): Intl.NumberFormat => new Intl.NumberFormat('nl-NL', { maximumFractionDigits: max, minimumFractionDigits: min })
const whole = decimals(0)
const one = decimals(1, 1)
const two = decimals(2, 2)
const euro = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' })
const clock = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', hour: '2-digit', minute: '2-digit' })
export const watts = (value: number): string => `${whole.format(Math.abs(value) < 0.5 ? 0 : value)} W`
export const kwh = (value: number): string => `${two.format(Math.abs(value) < 0.005 ? 0 : value)} kWh`
export const cubic = (value: number): string => `${two.format(value)} m³`
export const degrees = (value: number): string => `${one.format(value)}°`
export const money = (value: number): string => euro.format(Math.abs(value) < 0.005 ? 0 : value)
export const time = (value: string): string => clock.format(new Date(value))

/** `unknown` = Home Assistant has no value now; `quiet` = known, but off or nothing to report. */
export type Condition = 'on' | 'quiet' | 'unknown'
export interface DeviceNow {
  condition: Condition
  /** The one line that belongs on a small label. */
  text: string
  power: number | null
  /** Use today, from the meter and its history; filled in by `useHouse`. */
  today: number | null
  temperature: number | null
  /** Small, calm warnings in plain Dutch. */
  warnings: string[]
  /** Extra lines for the panel. */
  facts: { name: string; value: string }[]
  /** Light colour (0-255) and how bright (0-1), for lamps that are on and for the switch or plug of a lamp. */
  glow: { colour: [number, number, number]; level: number } | null
}

const whiteOf = (kelvin: number): [number, number, number] => {
  // From candle light to daylight, enough to tell warm from cool.
  const t = Math.min(1, Math.max(0, (kelvin - 2000) / 4500))
  return [255, Math.round(186 + 62 * t), Math.round(112 + 132 * t)]
}

const switching = ['light', 'switch']
const isLamp = (d: Device): boolean => ['lamp', 'ceiling-lamp', 'outdoor-lamp'].includes(d.kind)
const isAlarm = (d: Device): boolean => ['smoke-alarm', 'co-alarm'].includes(d.kind)

export function deviceNow(device: Device, states: States, now: number): DeviceNow {
  const e = device.entities
  const main = read(states, e.state)
  const power = readNumber(states, e.power)
  const battery = readNumber(states, e.battery)
  const domain = e.state?.split('.')[0] ?? ''
  const on = main?.state === 'on'
  const thermostat = domain === 'climate' ? main : null
  const temperature = numberOf(thermostat?.attributes.current_temperature) ?? readNumber(states, e.temperature)
  const result: DeviceNow = { condition: 'unknown', text: 'Niet beschikbaar', power, today: null, temperature, warnings: [], facts: [], glow: null }
  const fact = (name: string, value: string | null): void => {
    if (value !== null) result.facts.push({ name, value })
  }

  if (battery !== null && battery <= LOW_BATTERY) result.warnings.push(`Batterij bijna leeg (${whole.format(battery)}%)`)
  if (read(states, e.batteryLow)?.state === 'on') result.warnings.push('Batterij bijna leeg')
  if (read(states, e.fault)?.state === 'on') result.warnings.push('Meldt een storing')
  if (read(states, e.online)?.state === 'off') result.warnings.push('Geen verbinding')

  // A plug that is offline has no state at all; one measuring value is enough to know that it is alive.
  const known = main !== null || power !== null || [e.alarm, e.temperature, e.battery, e.value].some((id) => read(states, id) !== null)
  if (!known) return result
  result.condition = 'quiet'
  result.text = 'Uit'

  if (isAlarm(device)) {
    const danger = read(states, e.alarm)
    if (danger === null) return { ...result, condition: 'unknown', text: 'Niet beschikbaar' }
    if (danger.state === 'on') result.warnings.unshift(device.kind === 'co-alarm' ? 'Koolmonoxide gemeten' : 'Rook gemeten')
    return { ...result, condition: danger.state === 'on' ? 'on' : 'quiet', text: danger.state === 'on' ? 'Alarm' : 'Veilig' }
  }
  if (thermostat !== null) {
    const goal = numberOf(thermostat.attributes.temperature)
    const heating = thermostat.attributes.hvac_action === 'heating'
    fact('Ingesteld', goal === null ? null : degrees(goal))
    fact('Verwarming', thermostat.state === 'off' ? 'Uit' : heating ? 'Aan het verwarmen' : 'In rust')
    return { ...result, condition: heating ? 'on' : 'quiet', text: temperature === null ? 'Aan' : degrees(temperature) }
  }
  if (device.kind === 'motion') {
    fact('Temperatuur', temperature === null ? null : degrees(temperature))
    const light = readNumber(states, e.illuminance)
    fact('Licht', light === null ? null : `${whole.format(light)} lx`)
    fact('Laatste verandering', main === null ? null : time(main.changed_at))
    if (main === null) return { ...result, condition: 'unknown', text: 'Niet beschikbaar' }
    return { ...result, condition: on ? 'on' : 'quiet', text: on ? 'Beweging' : 'Rustig' }
  }
  if (isLamp(device) || domain === 'light') {
    if (main === null) return { ...result, condition: 'unknown', text: 'Niet beschikbaar' }
    if (!on) return result
    const level = (numberOf(main.attributes.brightness) ?? 255) / 255
    const kelvin = numberOf(main.attributes.color_temp_kelvin)
    result.glow = { colour: main.attributes.rgb_color ?? whiteOf(kelvin ?? 2700), level }
    fact('Helderheid', main.attributes.brightness === undefined ? null : `${whole.format(level * 100)}%`)
    fact('Kleur van het licht', kelvin === null ? null : `${whole.format(kelvin)} K`)
    return { ...result, condition: 'on', text: main.attributes.brightness === undefined ? 'Aan' : `${whole.format(level * 100)}%` }
  }
  if (device.kind === 'inverter' || device.kind === 'solar-panels') {
    const age = reportedMinutes(states, e.power, now)
    const when = states[e.power ?? '']?.reported_at
    if (when !== undefined) fact('Gemeten om', time(when))
    if (power === null || (age !== null && age > SOLAR_MINUTES)) return { ...result, power: null, condition: 'unknown', text: 'Geen recente meting' }
    return { ...result, condition: power > 0 ? 'on' : 'quiet', text: watts(power) }
  }
  if (device.kind === 'grid-meter' && power !== null) {
    return { ...result, condition: 'on', text: power < 0 ? `${watts(-power)} terug` : watts(power) }
  }
  const value = read(states, e.value)
  if (value !== null) {
    const amount = Number(value.state)
    const text = Number.isFinite(amount) ? `${two.format(amount)}${value.unit === null ? '' : ` ${value.unit}`}` : value.state
    return { ...result, condition: 'quiet', text }
  }
  if (device.kind === 'script') return { ...result, condition: on ? 'on' : main === null ? 'unknown' : 'quiet', text: on ? 'Bezig' : main === null ? 'Niet beschikbaar' : 'Klaar om te starten' }
  if ((device.kind === 'wall-switch' || device.lights === true) && on) result.glow = { colour: whiteOf(2700), level: 1 }
  if (device.kind === 'remote') return { ...result, text: battery === null ? 'Aan' : `Batterij ${whole.format(battery)}%` }

  const working = power !== null && Math.abs(power) >= 1
  // A machine keeps its last percentage after it has finished.
  const progress = readNumber(states, e.progress)
  if (working && progress !== null && progress > 0) fact('Programma', `${whole.format(progress)}%`)
  const finish = read(states, e.finish)
  if (finish !== null && !Number.isNaN(Date.parse(finish.state)) && Date.parse(finish.state) > now) fact('Klaar om', time(finish.state))
  if (switching.includes(domain) && main !== null) fact('Schakelaar', on ? 'Aan' : 'Uit')
  if (power !== null) return { ...result, condition: working ? 'on' : 'quiet', text: watts(power) }
  return main === null ? result : { ...result, condition: on ? 'on' : 'quiet', text: on ? 'Aan' : 'Uit' }
}

function numberOf(value: unknown): number | null {
  return typeof value === 'number' && Number.isFinite(value) ? value : null
}
function reportedMinutes(states: States, id: string | undefined, now: number): number | null {
  const found = id === undefined ? undefined : states[id]
  return found === undefined ? null : (now - Date.parse(found.reported_at)) / 60_000
}

export interface EnergyNow {
  /** Positive is taken from the grid, negative is fed back. */
  grid: number | null
  solar: number | null
  use: number | null
  /** What the house uses but no plug measures. */
  unmeasured: number | null
  solarToHouse: number | null
  fromGrid: number | null
  toGrid: number | null
  /** Time of the last solar measurement, which is older than the rest. */
  solarAt: string | null
}

/** Over a whole hour power can go both ways; `returned` is then what went back, which the balance alone hides. */
export function energyNow(file: HouseDevices, states: States, now: number, returned: number | null = null): EnergyNow {
  const roles = file.energy
  const nothing: EnergyNow = { grid: null, solar: null, use: null, unmeasured: null, solarToHouse: null, fromGrid: null, toGrid: null, solarAt: null }
  if (roles === undefined) return nothing
  const grid = readNumber(states, roles.power)
  const solarAt = roles.solarPower === undefined ? null : (states[roles.solarPower]?.reported_at ?? null)
  const solar = roles.solarPower === undefined ? 0 : solarNow(file, states, now)
  const toGrid = grid === null ? null : Math.max(0, -grid, returned ?? 0)
  const fromGrid = grid === null || toGrid === null ? null : grid + toGrid
  if (grid === null || solar === null) return { ...nothing, grid, solar, fromGrid, toGrid, solarAt }
  // The solar value lags behind the meter, so the sum can dip below zero for a moment.
  const use = Math.max(0, grid + solar)
  const measured = file.devices.filter(counts).reduce((sum, d) => sum + Math.max(0, readNumber(states, d.entities.power) ?? 0), 0)
  return { grid, solar, use, unmeasured: Math.max(0, use - measured), solarToHouse: Math.min(Math.max(0, returned === null ? solar : solar - returned), use), fromGrid, toGrid, solarAt }
}

function solarNow(file: HouseDevices, states: States, now: number): number | null {
  const id = file.energy?.solarPower
  const value = readNumber(states, id)
  const age = reportedMinutes(states, id, now)
  if (value !== null && age !== null && age <= SOLAR_MINUTES) return Math.max(0, value)
  // After sunset the inverter switches itself off; then there is no sun power, not an unknown amount.
  const height = numberOf(states[file.weather?.sun ?? 'sun.sun']?.attributes.elevation)
  return height !== null && height < -2 ? 0 : null
}

/** Appliances with a meter of their own; meters and the inverter are not consumers. */
export function consumes(d: Device): boolean {
  return d.entities.power !== undefined && !['grid-meter', 'gas-meter', 'water-meter', 'inverter', 'solar-panels'].includes(d.kind)
}

/** Counts in a sum: not when another meter in the list measures it too. */
export const counts = (d: Device): boolean => consumes(d) && d.within === undefined

export interface RoomNow {
  temperature: number | null
  power: number | null
  /** Names of what is on. */
  on: string[]
  motion: boolean
  warnings: number
}

export function roomNow(devices: Device[], now: Map<string, DeviceNow>): RoomNow {
  const known = devices.flatMap((d) => {
    const state = now.get(d.id)
    return state === undefined ? [] : [{ d, state }]
  })
  const powers = known.filter(({ d }) => counts(d)).flatMap(({ state }) => (state.power === null ? [] : [state.power]))
  const temperatures = known.filter(({ d }) => d.kind === 'thermostat' || d.kind === 'motion').sort((a) => (a.d.kind === 'thermostat' ? -1 : 1))
  return {
    temperature: temperatures.find(({ state }) => state.temperature !== null)?.state.temperature ?? null,
    power: powers.length === 0 ? null : powers.reduce((a, b) => a + b, 0),
    on: known.filter(({ d, state }) => state.condition === 'on' && !['motion', 'smoke-alarm', 'co-alarm', 'solar-panels', 'inverter', 'grid-meter', 'thermostat'].includes(d.kind)).map(({ d }) => d.name),
    motion: known.some(({ d, state }) => d.kind === 'motion' && state.condition === 'on'),
    warnings: known.filter(({ state }) => state.warnings.length > 0).length,
  }
}
