import { Color } from 'three'

import type { Air } from '../model/air'

/** Colours and strengths of the light for one height of the sun and one kind of weather. */
export interface Look {
  /** The sky as it is seen. */
  zenith: Color
  horizon: Color
  /** The sky as a lamp: from above, from the side and from the ground. */
  top: Color
  side: Color
  ground: Color
  ambient: number
  sun: Color
  strength: number
  /** 0 by day, 1 in the dark. */
  night: number
}

type Rgb = [number, number, number]
interface Stop { at: number; zenith: string; horizon: string; top: Rgb; side: Rgb; ground: Rgb; ambient: number; sun: string; strength: number }
const stops: Stop[] = [
  { at: -14, zenith: '#0b1531', horizon: '#1b2a4b', top: [0.13, 0.2, 0.42], side: [0.16, 0.21, 0.36], ground: [0.07, 0.08, 0.11], ambient: 1.25, sun: '#8fb0ea', strength: 0 },
  { at: -7, zenith: '#14234b', horizon: '#3a456b', top: [0.2, 0.28, 0.54], side: [0.34, 0.34, 0.48], ground: [0.12, 0.12, 0.15], ambient: 1.2, sun: '#8fb0ea', strength: 0 },
  { at: -4.5, zenith: '#23396a', horizon: '#6f767f', top: [0.25, 0.34, 0.61], side: [0.5, 0.48, 0.5], ground: [0.17, 0.16, 0.17], ambient: 1.18, sun: '#8fb0ea', strength: 0 },
  { at: -2.5, zenith: '#33508a', horizon: '#c08d80', top: [0.32, 0.42, 0.7], side: [0.78, 0.58, 0.52], ground: [0.24, 0.21, 0.2], ambient: 1.15, sun: '#ff9a55', strength: 0 },
  { at: 1, zenith: '#5478b3', horizon: '#e9b48d', top: [0.42, 0.54, 0.8], side: [1, 0.78, 0.6], ground: [0.36, 0.31, 0.27], ambient: 1.08, sun: '#ff9f5a', strength: 1.7 },
  { at: 7, zenith: '#6b97cd', horizon: '#eed2b2', top: [0.49, 0.62, 0.86], side: [1, 0.88, 0.75], ground: [0.44, 0.39, 0.33], ambient: 1.12, sun: '#ffc88c', strength: 3.5 },
  { at: 12, zenith: '#6ea1da', horizon: '#dfe2de', top: [0.53, 0.66, 0.88], side: [1, 0.93, 0.84], ground: [0.48, 0.43, 0.37], ambient: 1.24, sun: '#ffdbb2', strength: 3.7 },
  { at: 20, zenith: '#6fa3dc', horizon: '#dfe4e6', top: [0.54, 0.67, 0.88], side: [1, 0.95, 0.88], ground: [0.5, 0.45, 0.39], ambient: 1.26, sun: '#ffe6c8', strength: 3.9 },
  { at: 45, zenith: '#639ada', horizon: '#dfe6ea', top: [0.54, 0.67, 0.88], side: [1, 0.96, 0.9], ground: [0.5, 0.46, 0.4], ambient: 1.26, sun: '#fff2e0', strength: 4 },
]
const greyness = 0.86
const luma = (c: Color): number => c.r * 0.2126 + c.g * 0.7152 + c.b * 0.0722
const bend = (t: number): number => t * t * (3 - 2 * t)

export function lookFor(elevation: number, air: Pick<Air, 'clouds' | 'fog'>): Look {
  const height = Math.min(45, Math.max(-14, elevation))
  const next = Math.max(1, stops.findIndex((s) => s.at >= height))
  const [a, b] = [stops[next - 1], stops[next]] as [Stop, Stop]
  const t = (height - a.at) / (b.at - a.at)
  const named = (key: 'zenith' | 'horizon' | 'sun'): Color => new Color(a[key]).lerp(new Color(b[key]), t)
  const plain = (key: 'top' | 'side' | 'ground'): Color => new Color(...a[key]).lerp(new Color(...b[key]), t)
  const number = (key: 'ambient' | 'strength'): number => a[key] + (b[key] - a[key]) * t
  const night = bend(Math.min(1, Math.max(0, (1 - elevation) / 8)))
  // A closed sky takes the colour out of the light, and the sun with it. Fog does the same from nearby.
  const shut = Math.max(bend(air.clouds), air.fog)
  const pale = (c: Color, tint: Rgb, k: number): Color => {
    const light = luma(c) * k
    return c.lerp(new Color(tint[0] * light, tint[1] * light, tint[2] * light), shut * greyness)
  }
  // A closed sky at night still is blue, and holds the light of the town.
  const cool: Rgb = [0.95 - 0.3 * night, 1 - 0.06 * night, 1.07 + 0.7 * night]
  const town = 1 + 0.55 * night
  return {
    zenith: pale(named('zenith'), cool, (1.35 - 0.35 * night) * town),
    horizon: pale(named('horizon'), cool, 0.86 * town),
    top: pale(plain('top'), cool, 1.05 * town),
    side: pale(plain('side'), cool, 0.82 * town),
    ground: pale(plain('ground'), [1, 1, 1], 0.9 * town),
    // Under a closed sky the light that is lost from the sun comes from everywhere.
    ambient: number('ambient') * (1 + (0.18 - 0.28 * night) * shut),
    sun: named('sun'),
    strength: number('strength') * Math.pow(1 - shut, 1.4),
    night,
  }
}
