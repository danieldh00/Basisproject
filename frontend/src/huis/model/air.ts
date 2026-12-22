/** The weather as the scene needs it: plain numbers, worked out in `atmosphere.ts` and blended by the scene. */
export interface Air {
  /** 0 is a clear sky, 1 is fully grey. */
  clouds: number
  /** How hard it rains or snows now, 0 to 1. */
  rain: number
  snow: number
  /** Wet paving and roofs, and snow that lies there. */
  wet: number
  white: number
  fog: number
  /** Metres per second. */
  wind: number
  /** Compass direction the wind comes from. */
  from: number
  thunder: boolean
}
export const calmAir: Air = { clouds: 0.15, rain: 0, snow: 0, wet: 0, white: 0, fog: 0, wind: 0, from: 225, thunder: false }
/** What lights the scene at one moment. */
export interface Sky {
  sun: { azimuth: number; elevation: number }
  moon: { azimuth: number; elevation: number; lit: number; waxing: boolean }
  air: Air
}
