import { BufferGeometry, Float32BufferAttribute } from 'three'

/** Bedding: cloth has no straight edges, so it is a net of points instead of a block. Middle of the underside in 0, 0, 0. */
type Point = [number, number, number]

/** Waves in cloth: a few long ones at different angles, and smaller ones across. */
const creases = (x: number, y: number, seed: number): number =>
  0.5 * Math.sin(x * 7.1 + Math.sin(y * 3.3 + seed) * 1.7 + seed) * Math.sin(y * 5.3 + Math.sin(x * 4.1) * 1.2 + seed * 2)
  + 0.32 * Math.sin(x * 13 - y * 9 + Math.sin(y * 6 + seed) * 2 + seed) + 0.18 * Math.sin(y * 23 + Math.sin(x * 11) * 2.4 + seed * 3)

function net(across: number, along: number, at: (u: number, v: number) => Point, flip = false): BufferGeometry {
  const position: number[] = []
  const index: number[] = []
  for (let j = 0; j <= along; j++) for (let i = 0; i <= across; i++) position.push(...at((i / across) * 2 - 1, (j / along) * 2 - 1))
  for (let j = 0; j < along; j++) {
    for (let i = 0; i < across; i++) {
      const [a, b, c, d] = [j * (across + 1) + i, j * (across + 1) + i + 1, (j + 1) * (across + 1) + i + 1, (j + 1) * (across + 1) + i]
      index.push(...(flip ? [a, c, b, a, d, c] : [a, b, c, a, c, d]))
    }
  }
  const geometry = new BufferGeometry()
  geometry.setAttribute('position', new Float32BufferAttribute(position, 3))
  geometry.setIndex(index)
  geometry.computeVertexNormals()
  return geometry
}

/** A filled pillow: thick in the middle, thin at the seam, with ears at the corners. */
export function pillow(w: number, d: number, h: number, seed: number, detail: number): BufferGeometry[] {
  const steps = Math.max(8, Math.round(18 * detail))
  const half = (side: 1 | -1) => (u: number, v: number): Point => {
    const full = Math.pow((1 - u ** 4) * (1 - v ** 4), 0.42)
    const [x, y] = [u * (1 - 0.07 * (1 - v * v)) * (w / 2), v * (1 - 0.07 * (1 - u * u)) * (d / 2)]
    return [x, y, h * 0.42 + side * full * h * (side > 0 ? 0.58 : 0.42) + (side > 0 ? creases(x * 1.6, y * 1.6, seed) * h * 0.09 * full : 0)]
  }
  return [net(steps, steps, half(1)), net(steps, steps, half(-1), true)]
}

/** A duvet that lies over a mattress and hangs over its sides and its foot (y-); the head end (y+) is turned back. */
export function duvet(w: number, d: number, h: number, seed: number, detail: number): BufferGeometry[] {
  const drop = h * 0.92
  const bend = Math.min(0.07, h * 0.5)
  /** Distance over the cloth from the middle to a place, and how far it has dropped there. */
  const over = (s: number, half: number): [number, number] => {
    const flat = half - bend
    if (s <= flat) return [s, 0]
    const turn = Math.min(Math.PI / 2, (s - flat) / bend)
    return [flat + Math.sin(turn) * bend, (1 - Math.cos(turn)) * bend + Math.max(0, s - flat - (bend * Math.PI) / 2)]
  }
  const [reachX, reachY] = [w / 2 - bend + (bend * Math.PI) / 2 + drop - bend, d - bend + (bend * Math.PI) / 2 + drop - bend]
  const at = (u: number, v: number): Point => {
    const [x, downX] = over(Math.abs(u) * reachX, w / 2)
    const [y, downY] = over(((1 - v) / 2) * reachY, d)
    const down = Math.min(drop, Math.max(downX, downY))
    const [px, py] = [Math.sign(u) * x, d / 2 - y]
    const hem = down / drop
    // The hanging part falls in folds, the top is a little puffy.
    const fold = Math.sin((downX > downY ? py : px) * 15 + seed) * 0.016 * hem
    const head = Math.exp(-(((py - d / 2 + 0.16) / 0.13) ** 2)) * 0.035
    const puff = creases(px * 1.15, py * 1.15, seed) * 0.02 * (1 - hem * 0.6) + head
    return [px + (downX > 0 ? Math.sign(u) * fold : 0), py - (downY > 0 ? fold : 0), h - down + puff]
  }
  return [net(Math.max(16, Math.round(46 * detail)), Math.max(20, Math.round(58 * detail)), at)]
}

/** A curtain in deep pleats that hang a little uneven. Width in x, pleats in y. */
export function curtain(w: number, d: number, h: number, seed: number, detail: number): BufferGeometry[] {
  const pleats = Math.max(2, Math.round(w / 0.11))
  const at = (u: number, v: number): Point => {
    const low = (1 - v) / 2
    const wave = u * Math.PI * pleats + Math.sin(u * 9 + seed) * 0.5 * low
    return [(u * w) / 2 + Math.sin(wave * 2) * 0.012, Math.sin(wave) * (d / 2) * (0.7 + 0.3 * low), ((v + 1) / 2) * h]
  }
  const steps = Math.round(pleats * (detail < 1 ? 8 : 14))
  return [net(steps, 10, at), net(steps, 10, at, true)]
}

/**
 * An upholstered cushion, `thick` through and through and round at every edge, which follows a line of points (y, z), such as
 * a back that leans and bends.
 */
export function cushion(wide: number, thick: number, along: [number, number][], detail: number): BufferGeometry {
  const parts = along.slice(1).map(([y, z], i) => Math.hypot(y - (along[i]?.[0] ?? y), z - (along[i]?.[1] ?? z)))
  const long = parts.reduce((sum, n) => sum + n, 0)
  const spot = (at: number): [number, number] => {
    let left = at
    for (const [i, part] of parts.entries()) {
      const [[y0, z0], [y1, z1]] = [along[i] ?? [0, 0], along[i + 1] ?? [0, 0]]
      if (left <= part || i === parts.length - 1) return [y0 + ((y1 - y0) * left) / part, z0 + ((z1 - z0) * left) / part]
      left -= part
    }
    return along[0] ?? [0, 0]
  }
  /** A softened line: the middle of a few points around it. */
  const smooth = (at: number): [number, number] => {
    const reach = Math.min(0.09, at, long - at)
    const list = [-1, -0.5, 0, 0.5, 1].map((k) => spot(at + k * reach))
    return [list.reduce((sum, p) => sum + p[0], 0) / 5, list.reduce((sum, p) => sum + p[1], 0) / 5]
  }
  const round = (v: number, power: number): number => Math.pow(Math.max(0, 1 - Math.abs(v) ** power), 1 / power)
  const power = (v: number, p: number): number => Math.sign(v) * Math.abs(v) ** p
  return net(Math.max(20, Math.round(36 * detail)), Math.max(16, Math.round(34 * detail)), (u, v) => {
    // Closer together near both ends, where it bends most.
    const t = Math.sin((v * Math.PI) / 2)
    const at = ((t + 1) / 2) * long
    const [[y, z], [ay, az], [by, bz]] = [smooth(at), smooth(Math.max(0, at - 0.01)), smooth(Math.min(long, at + 0.01))]
    const size = Math.hypot(by - ay, bz - az) || 1
    const [ny, nz] = [(az - bz) / size, (by - ay) / size]
    const angle = u * Math.PI
    const side = (power(Math.cos(angle), 0.45) * wide * round(t, 7)) / 2
    const deep = (power(Math.sin(angle), 0.75) * thick * round(t, 4)) / 2
    return [side, y + ny * deep, z + nz * deep]
  })
}
