import { BoxGeometry, CylinderGeometry, ExtrudeGeometry, Shape, SphereGeometry, TorusGeometry, type BufferGeometry } from 'three'

import type { DeviceKind } from '../model/devices'

/** `shine` is the part of a lamp that lights up, `sign` the small light of an appliance that is working. */
/** Width of one rocker of a double switch; two switches this far apart are one. */
export const HALF_SWITCH = 0.045
export type Finish = 'white' | 'dark' | 'steel' | 'glass' | 'brass' | 'grey' | 'shine' | 'sign'
export interface Piece {
  geometry: BufferGeometry
  finish: Finish
}

/**
 * Every kind of device as a few simple shapes at real size, in house directions: x right, y to the back (y+ stands
 * against the wall), z up, standing on or hanging from its own zero point. `half` is the left (-1) or right (1) rocker of a
 * double switch, which share one frame.
 */
export function deviceModel(kind: DeviceKind, half: -1 | 0 | 1 = 0): { pieces: Piece[]; height: number } {
  const pieces: Piece[] = []
  const put = (g: BufferGeometry, x: number, y: number, z: number, finish: Finish): void => {
    g.translate(x, z, -y)
    pieces.push({ geometry: g, finish })
  }
  /** Middle x and y, underside z. */
  const box = (x: number, y: number, z: number, w: number, d: number, h: number, finish: Finish): void => {
    put(new BoxGeometry(w, h, d), x, y, z + h / 2, finish)
  }
  const tube = (x: number, y: number, z: number, r: number, h: number, finish: Finish, top = r): void => {
    put(new CylinderGeometry(top, r, h, 28), x, y, z + h / 2, finish)
  }
  /** A round thing on the front (y-). */
  const dial = (x: number, y: number, z: number, r: number, d: number, finish: Finish): void => {
    const g = new CylinderGeometry(r, r, d, 32)
    g.rotateX(Math.PI / 2)
    put(g, x, y, z, finish)
  }
  const ring = (x: number, y: number, z: number, r: number, t: number, finish: Finish): void => {
    put(new TorusGeometry(r, t, 10, 36), x, y, z, finish)
  }

  /** A plate with round corners and a soft edge; `y` is its back. */
  const slab = (x: number, y: number, z: number, w: number, d: number, h: number, r: number, finish: Finish): void => {
    const edge = Math.min(0.012, d / 3)
    const [a, b, c] = [w / 2 - edge, h / 2 - edge, r - edge]
    const outline = new Shape()
    outline.moveTo(c - a, -b).lineTo(a - c, -b).absarc(a - c, c - b, c, -Math.PI / 2, 0, false)
    outline.lineTo(a, b - c).absarc(a - c, b - c, c, 0, Math.PI / 2, false)
    outline.lineTo(c - a, b).absarc(c - a, b - c, c, Math.PI / 2, Math.PI, false)
    outline.lineTo(-a, c - b).absarc(c - a, c - b, c, Math.PI, Math.PI * 1.5, false)
    const g = new ExtrudeGeometry(outline, { depth: d - edge * 2, bevelSize: edge, bevelThickness: edge, bevelSegments: 3, curveSegments: 10 })
    g.translate(0, 0, edge)
    // Every other shape here has an index; only then they can be merged.
    g.setIndex([...Array(g.getAttribute('position').count).keys()])
    g.clearGroups()
    put(g, x, y, z + h / 2, finish)
  }

  switch (kind) {
    case 'lamp':
      tube(0, 0, 0, 0.065, 0.02, 'brass')
      tube(0, 0, 0.02, 0.011, 0.2, 'brass')
      tube(0, 0, 0.19, 0.13, 0.17, 'shine', 0.085)
      return { pieces, height: 0.38 }
    case 'ceiling-lamp':
      tube(0, 0, -0.03, 0.05, 0.03, 'dark')
      tube(0, 0, -0.42, 0.007, 0.4, 'dark')
      put(new SphereGeometry(0.13, 28, 18), 0, 0, -0.5, 'shine')
      return { pieces, height: 0 }
    case 'outdoor-lamp':
      box(0, 0.03, 0, 0.1, 0.04, 0.24, 'dark')
      box(0, -0.05, 0.19, 0.13, 0.14, 0.05, 'dark')
      box(0, -0.05, 0.05, 0.09, 0.1, 0.14, 'shine')
      return { pieces, height: 0.26 }
    case 'wall-switch':
      if (half === 0) {
        box(0, 0, 0, 0.09, 0.02, 0.09, 'white')
        box(0, -0.012, 0.012, 0.062, 0.015, 0.066, 'grey')
      } else {
        box(0, 0, 0, HALF_SWITCH, 0.02, 0.09, 'white')
        box(-half * 0.005, -0.012, 0.012, HALF_SWITCH - 0.012, 0.015, 0.066, 'grey')
      }
      return { pieces, height: 0.1 }
    case 'plug':
      box(0, 0, 0, 0.09, 0.02, 0.09, 'white')
      dial(0, -0.035, 0.045, 0.034, 0.05, 'white')
      dial(0.02, -0.062, 0.062, 0.005, 0.004, 'sign')
      return { pieces, height: 0.1 }
    case 'remote':
      box(0, 0, 0, 0.05, 0.13, 0.015, 'white')
      box(0, 0.02, 0.015, 0.032, 0.05, 0.004, 'grey')
      return { pieces, height: 0.04 }
    case 'thermostat':
      dial(0, 0, 0.06, 0.06, 0.028, 'white')
      dial(0, -0.017, 0.06, 0.042, 0.006, 'dark')
      dial(0, -0.022, 0.034, 0.005, 0.003, 'sign')
      return { pieces, height: 0.13 }
    case 'motion':
      box(0, 0, 0, 0.06, 0.04, 0.09, 'white')
      put(new SphereGeometry(0.022, 20, 14), 0, -0.024, 0.055, 'grey')
      return { pieces, height: 0.1 }
    case 'smoke-alarm':
    case 'co-alarm':
      if (kind === 'co-alarm') {
        box(0, 0, 0, 0.12, 0.035, 0.08, 'white')
        box(-0.02, -0.019, 0.03, 0.05, 0.004, 0.026, 'dark')
        dial(0.04, -0.02, 0.045, 0.006, 0.004, 'sign')
        return { pieces, height: 0.09 }
      }
      tube(0, 0, -0.018, 0.06, 0.018, 'white')
      tube(0, 0, -0.042, 0.04, 0.026, 'white', 0.056)
      tube(0.03, 0, -0.045, 0.005, 0.006, 'sign')
      return { pieces, height: 0 }
    case 'fridge':
      box(0, 0, 0.03, 0.59, 0.6, 1.82, 'white')
      box(-0.25, -0.325, 0.75, 0.02, 0.03, 0.5, 'grey')
      box(0.2, -0.304, 1.7, 0.05, 0.006, 0.012, 'sign')
      return { pieces, height: 1.88 }
    case 'freezer':
      // An upright one, with its handle across the top of the door.
      box(0, 0, 0.03, 0.59, 0.6, 1.72, 'white')
      box(0, -0.303, 0.12, 0.57, 0.008, 0.006, 'grey')
      box(0, -0.315, 1.42, 0.34, 0.025, 0.02, 'steel')
      box(0.2, -0.304, 1.62, 0.06, 0.006, 0.012, 'sign')
      return { pieces, height: 1.78 }
    case 'oven':
      box(0, 0, 0, 0.59, 0.05, 0.58, 'dark')
      box(0, -0.028, 0.06, 0.5, 0.008, 0.34, 'glass')
      box(0, -0.05, 0.44, 0.48, 0.022, 0.018, 'steel')
      for (const x of [-0.2, -0.12, 0.12, 0.2]) dial(x, -0.035, 0.52, 0.018, 0.024, 'steel')
      box(0, -0.028, 0.505, 0.1, 0.006, 0.03, 'sign')
      return { pieces, height: 0.6 }
    case 'dishwasher':
      box(0, 0, 0, 0.59, 0.03, 0.74, 'steel')
      box(0, -0.018, 0.66, 0.57, 0.008, 0.07, 'dark')
      box(0, -0.035, 0.61, 0.4, 0.02, 0.018, 'grey')
      box(0.2, -0.024, 0.685, 0.06, 0.005, 0.02, 'sign')
      return { pieces, height: 0.76 }
    case 'washer':
      box(0, 0, 0.02, 0.59, 0.56, 0.83, 'white')
      box(0, -0.283, 0.73, 0.58, 0.01, 0.1, 'grey')
      dial(0, -0.29, 0.39, 0.2, 0.03, 'steel')
      dial(0, -0.302, 0.39, 0.155, 0.03, 'glass')
      dial(0.02, -0.295, 0.78, 0.028, 0.03, 'steel')
      box(0.18, -0.289, 0.765, 0.11, 0.006, 0.035, 'sign')
      return { pieces, height: 0.87 }
    case 'boiler':
      tube(0, 0, 0, 0.23, 0.72, 'white')
      put(new SphereGeometry(0.23, 28, 12, 0, Math.PI * 2, 0, Math.PI / 2).scale(1, 0.3, 1), 0, 0, 0.72, 'white')
      dial(0, -0.23, 0.2, 0.035, 0.03, 'dark')
      dial(0.07, -0.222, 0.2, 0.01, 0.03, 'sign')
      return { pieces, height: 0.8 }
    case 'fryer':
      box(0, 0, 0, 0.27, 0.33, 0.24, 'dark')
      box(0, 0.02, 0.24, 0.24, 0.26, 0.03, 'steel')
      box(0, -0.2, 0.17, 0.05, 0.09, 0.03, 'dark')
      dial(0, -0.17, 0.07, 0.024, 0.02, 'steel')
      dial(0.07, -0.168, 0.07, 0.007, 0.01, 'sign')
      return { pieces, height: 0.3 }
    case 'server':
      box(0, 0, 0, 0.19, 0.19, 0.055, 'dark')
      box(0.06, -0.097, 0.025, 0.02, 0.005, 0.006, 'sign')
      return { pieces, height: 0.08 }
    case 'grid-meter':
      box(0, 0, 0, 0.24, 0.09, 0.36, 'white')
      box(0, -0.048, 0.2, 0.15, 0.008, 0.07, 'dark')
      box(0.07, -0.048, 0.1, 0.02, 0.006, 0.02, 'sign')
      return { pieces, height: 0.38 }
    case 'gas-meter':
      box(0, 0, 0, 0.23, 0.15, 0.22, 'grey')
      for (const x of [-0.07, 0.07]) tube(x, 0, 0.22, 0.017, 0.14, 'brass')
      box(0, -0.077, 0.13, 0.12, 0.006, 0.035, 'dark')
      return { pieces, height: 0.37 }
    case 'water-meter':
      dial(0, -0.02, 0.06, 0.055, 0.07, 'dark')
      ring(0, -0.056, 0.06, 0.045, 0.005, 'brass')
      box(0, 0, 0.045, 0.24, 0.03, 0.03, 'brass')
      return { pieces, height: 0.13 }
    case 'inverter':
      box(0, 0.05, 0.03, 0.3, 0.05, 0.34, 'grey')
      slab(0, 0.025, 0, 0.37, 0.09, 0.4, 0.07, 'white')
      slab(0, -0.064, 0.07, 0.14, 0.004, 0.11, 0.045, 'dark')
      box(0, -0.0685, 0.14, 0.03, 0.003, 0.008, 'sign')
      box(0, -0.0655, 0.25, 0.075, 0.003, 0.05, 'brass')
      return { pieces, height: 0.42 }
    case 'solar-panels':
      return { pieces, height: 0.2 }
    // Not a thing in the house.
    case 'automation':
    case 'script':
      return { pieces, height: 0 }
  }
}
