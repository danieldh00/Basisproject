import type { HouseStates } from '@/api/house'

import type { Device } from './devices'

/**
 * What a device can do (ADR 0081), read from what Home Assistant says about it. The server decides again before anything
 * is sent; this only decides which controls the page shows.
 */
export type Rgb = [number, number, number]
export type Action = 'power' | 'brightness' | 'warmth' | 'colour' | 'temperature' | 'mode' | 'run'
export interface Wish {
  device: string
  action: Action
  value: boolean | number | string | Rgb
  confirmed?: boolean
}
export interface Ability {
  /** The user has to say yes first. */
  confirm: boolean
  /** False when Home Assistant has no contact with the device. */
  ready: boolean
  /** On or off; null when the device has no such switch. */
  on: boolean | null
  /** Percent, 0 when off; null when the lamp cannot be dimmed. */
  brightness: number | null
  /** In kelvin; `value` is null while the lamp is off or shows a colour. */
  warmth: { value: number | null; min: number; max: number } | null
  colour: { value: Rgb | null } | null
  heating: { goal: number | null; min: number; max: number; step: number; mode: string; modes: string[] } | null
  /** A script: only to be started. */
  run: boolean
}

export function abilityOf(device: Device, states: HouseStates['states']): Ability | null {
  const id = device.entities.state
  if (device.control === undefined || id === undefined) return null
  const state = states[id]
  const attributes = state?.attributes ?? {}
  const domain = id.split('.')[0]
  const on = state?.state === 'on'
  const modes = attributes.supported_color_modes ?? []
  const result: Ability = { confirm: device.control === 'confirm', ready: state !== undefined && state.state !== 'unavailable', on: null, brightness: null, warmth: null, colour: null, heating: null, run: domain === 'script' }
  if (domain === 'climate') {
    result.heating = {
      goal: attributes.temperature ?? null, min: attributes.min_temp ?? 7, max: attributes.max_temp ?? 35, step: attributes.target_temp_step ?? 0.5,
      mode: state?.state ?? '', modes: (attributes.hvac_modes ?? []).filter((m) => m in modeNames),
    }
  } else if (!result.run) {
    result.on = on
  }
  if (domain === 'light') {
    if (modes.some((m) => m !== 'onoff' && m !== 'unknown')) result.brightness = on ? Math.max(1, Math.round((attributes.brightness ?? 255) / 2.55)) : 0
    if (modes.includes('color_temp')) result.warmth = { value: on ? (attributes.color_temp_kelvin ?? null) : null, min: attributes.min_color_temp_kelvin ?? 2000, max: attributes.max_color_temp_kelvin ?? 6500 }
    if (modes.some((m) => ['hs', 'xy', 'rgb', 'rgbw', 'rgbww'].includes(m))) result.colour = { value: on && attributes.color_temp_kelvin === undefined ? (attributes.rgb_color ?? null) : null }
  }
  return result
}

export const modeNames: Record<string, string> = { off: 'Uit', heat: 'Aan', auto: 'Automatisch', cool: 'Koelen', heat_cool: 'Verwarmen en koelen' }

/** A few clear colours, far enough apart to tell on any lamp. */
export const swatches: { name: string; value: Rgb }[] = [
  { name: 'Rood', value: [255, 40, 20] }, { name: 'Oranje', value: [255, 130, 20] }, { name: 'Geel', value: [255, 210, 40] }, { name: 'Groen', value: [60, 220, 70] },
  { name: 'Turquoise', value: [30, 210, 200] }, { name: 'Blauw', value: [40, 90, 255] }, { name: 'Paars', value: [150, 60, 255] }, { name: 'Roze', value: [255, 70, 170] },
]
