import type { GableRoof, Point3 } from './schema'

/** A point on the outside of the sloping roof: `along` metres up from the eave, `over` metres above the tiles. */
export function roofPoint(roof: GableRoof, side: 'back' | 'front', x: number, along: number, over: number): Point3 {
  const eave = roof[side]
  const [dy, dz] = [roof.ridge[0] - eave[0], roof.ridge[1] - eave[1]]
  const long = Math.hypot(dy, dz)
  const out = side === 'back' ? 1 : -1
  return [x, eave[0] + (dy / long) * along - (dz / long) * out * over, eave[1] + (dz / long) * along + (dy / long) * out * over]
}
