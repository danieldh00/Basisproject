import type { InnerName } from './surfaces'
import { bloomNames, type Bloom } from '../model/blooms'
import type { MaterialName } from '../model/schema'

/**
 * Materials drawn in code: a colour map and a matching normal map per surface, repeating at real size. Nothing is
 * downloaded and there are no image files to keep.
 */
type Rgb = [number, number, number]
interface Sample {
  colour: Rgb
  /** Height in metres. */
  height: number
}
interface Recipe {
  /** Size in metres of one repeat. */
  period: [number, number]
  pixels: [number, number]
  /** x and y in metres within one repeat. */
  draw: (x: number, y: number) => Sample
}

const hash = (x: number, y: number, seed: number): number => {
  let h = Math.imul(x | 0, 374761393) ^ Math.imul(y | 0, 668265263) ^ Math.imul(seed, 1274126177)
  h = Math.imul(h ^ (h >>> 13), 1274126177)
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296
}
const mod = (a: number, n: number): number => ((a % n) + n) % n
const smooth = (t: number): number => t * t * (3 - 2 * t)
const step = (a: number, b: number, x: number): number => smooth(Math.min(1, Math.max(0, (x - a) / (b - a))))
const mix = (a: number, b: number, t: number): number => a + (b - a) * t
const blend = (a: Rgb, b: Rgb, t: number): Rgb => [mix(a[0], b[0], t), mix(a[1], b[1], t), mix(a[2], b[2], t)]
const shade = (c: Rgb, k: number): Rgb => [c[0] * k, c[1] * k, c[2] * k]

/** Value noise that repeats after `cx` by `cy` cells; u and v run from 0 to 1. */
function noise(u: number, v: number, cx: number, cy: number, seed: number): number {
  const x = u * cx
  const y = v * cy
  const ix = Math.floor(x)
  const iy = Math.floor(y)
  const fx = smooth(x - ix)
  const fy = smooth(y - iy)
  const at = (i: number, j: number): number => hash(mod(i, cx), mod(j, cy), seed)
  return mix(mix(at(ix, iy), at(ix + 1, iy), fx), mix(at(ix, iy + 1), at(ix + 1, iy + 1), fx), fy)
}
const cloud = (u: number, v: number, cx: number, cy: number, seed: number): number =>
  noise(u, v, cx, cy, seed) * 0.5 + noise(u, v, cx * 2, cy * 2, seed + 1) * 0.3 + noise(u, v, cx * 4, cy * 4, seed + 2) * 0.2

export function parseColour(hex: string): Rgb {
  return [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255) as Rgb
}

/** Stones in a running bond. */
function bond(c: Rgb, joint: Rgb, w: number, h: number, cols: number, rows: number, gap: number, vary: number, depth: number, pixels: [number, number], stagger = 0.5): Recipe {
  const period: [number, number] = [w * cols, h * rows]
  return {
    period,
    pixels,
    draw(x, y) {
      const row = Math.floor(y / h)
      const sx = x + (row % 2) * w * stagger
      const col = Math.floor(sx / w)
      const lx = sx - col * w
      const ly = y - row * h
      const edge = Math.min(lx, w - lx, ly, h - ly)
      const u = x / period[0]
      const v = y / period[1]
      const grain = noise(u, v, 180, 180, 5)
      const inside = step(gap * 0.5, gap * 0.5 + 0.004, edge + (grain - 0.5) * 0.002)
      const tone = 1 + (hash(mod(col, cols), row, 3) - 0.5) * vary + (cloud(u, v, 14, 14, 9) - 0.5) * 0.22 + (grain - 0.5) * 0.12
      const warm = (hash(mod(col, cols), row, 7) - 0.5) * vary * 0.35
      const stone: Rgb = [c[0] * (tone + warm), c[1] * tone, c[2] * (tone - warm)]
      return { colour: blend(shade(joint, 0.9 + grain * 0.2), stone, inside), height: inside * depth + grain * depth * 0.25 }
    },
  }
}

function rough(c: Rgb, period: number, cells: number, vary: number, depth: number, pixels = 256): Recipe {
  return {
    period: [period, period],
    pixels: [pixels, pixels],
    draw(x, y) {
      const u = x / period
      const v = y / period
      const n = cloud(u, v, cells, cells, 21)
      const fine = noise(u, v, 90, 90, 22)
      return { colour: shade(c, 1 + (n - 0.5) * vary + (fine - 0.5) * vary * 0.5), height: (n * 0.6 + fine * 0.4) * depth }
    },
  }
}

/** Carpet with a short pile: tufts that stand close together, brushed a little lighter and darker in broad strokes. */
function pile(c: Rgb): Recipe {
  const period = 1.2
  return {
    period: [period, period],
    pixels: [1024, 1024],
    draw(x, y) {
      const [u, v] = [x / period, y / period]
      const tuft = noise(u, v, 200, 200, 101) * 0.6 + noise(u, v, 420, 420, 102) * 0.4
      const stroke = cloud(u, v, 4, 3, 103)
      const fleck = step(0.7, 0.95, noise(u, v, 260, 260, 104))
      return { colour: blend(shade(c, 0.66 + tuft * 0.56 + (stroke - 0.5) * 0.1), shade(c, 1.5), fleck * 0.3), height: (tuft * 0.8 + stroke * 0.2) * 0.006 }
    },
  }
}

/** The black cloth of an office chair: threads over and under each other, so it does not turn into one dark spot. */
function woven(c: Rgb): Recipe {
  const [period, count] = [0.24, 40]
  return {
    period: [period, period],
    pixels: [512, 512],
    draw(x, y) {
      const [u, v] = [(x / period) * count, (y / period) * count]
      const over = (Math.floor(u) + Math.floor(v)) % 2 === 0
      const thread = Math.sin((over ? mod(v, 1) : mod(u, 1)) * Math.PI)
      const tone = 0.62 + thread * 0.5 + (over ? 0.12 : 0) + (cloud(x / period, y / period, 6, 6, 121) - 0.5) * 0.12
      return { colour: shade(c, tone), height: thread * 0.0009 }
    },
  }
}

/** Wall paint put on with a roller: an even colour with a very fine grain that only shows in light from the side. */
function rolled(c: Rgb): Recipe {
  const period = 0.8
  return {
    period: [period, period],
    pixels: [512, 512],
    draw(x, y) {
      const [u, v] = [x / period, y / period]
      const grain = noise(u, v, 110, 130, 111) * 0.6 + noise(u, v, 230, 210, 112) * 0.4
      return { colour: shade(c, 1 + (grain - 0.5) * 0.07 + (cloud(u, v, 5, 5, 113) - 0.5) * 0.025), height: grain * 0.0011 }
    },
  }
}

/** Wood with fine upright stripes, as on kitchen fronts. */
function streaks(c: Rgb): Recipe {
  const period = 1.2
  return {
    period: [period, period * 2],
    pixels: [1024, 128],
    draw(x, y) {
      const [u, v] = [x / period, y / (period * 2)]
      const line = noise(u, v, 340, 3, 81) * 0.55 + noise(u, v, 130, 2, 82) * 0.45
      return { colour: shade(c, 0.55 + line * 0.95), height: line * 0.0004 }
    },
  }
}

/**
 * Draws one leaf of a pattern into a square drawing that repeats: `body` is 1 inside it, `line` its fine outline and veins as
 * in a print. Only the points near the leaf are visited, so a dense pattern costs a moment and not seconds.
 */
function sprig(pixels: number, period: number, root: [number, number], angle: number, long: number, wide: number, paint: (index: number, body: number, line: number, far: number) => void): void {
  const [cos, sin] = [Math.cos(angle), Math.sin(angle)]
  const px = period / pixels
  const broad = wide * 1.2 + px
  const box = (from: number, way: number): [number, number] => [Math.floor((from + Math.min(0, way * long) - broad) / px), Math.ceil((from + Math.max(0, way * long) + broad) / px)]
  const [[x0, x1], [y0, y1]] = [box(root[0], cos), box(root[1], sin)]
  for (let j = y0; j <= y1; j++) {
    for (let i = x0; i <= x1; i++) {
      const [dx, dy] = [(i + 0.5) * px - root[0], (j + 0.5) * px - root[1]]
      const [along, across] = [dx * cos + dy * sin, Math.abs(dy * cos - dx * sin)]
      const t = along / long
      if (t < 0 || t > 1 || across > broad) continue
      const edge = wide * Math.sin(Math.pow(t, 0.72) * Math.PI) * (1 + 0.16 * Math.sin(t * 26)) - across
      if (edge < -0.0014) continue
      const side = Math.abs(mod(along - across * 1.1, long * 0.16) - long * 0.08)
      const line = Math.max(1 - step(0.0006, 0.0016, Math.abs(edge)), 1 - step(0.0004, 0.0012, across), (1 - step(0.0003, 0.0011, side)) * 0.6)
      paint(mod(j, pixels) * pixels + mod(i, pixels), step(-0.0004, 0.0006, edge), line, t)
    }
  }
}

/** Embossed wallpaper: thin stems with leaves and flowers, in the tone of the paper itself. */
function foliage(c: Rgb, motif: Rgb): Recipe {
  const [period, size] = [0.64, 1024]
  const stem = (y: number, k: number): number => (k + 0.5) * (period / 3) + Math.sin((y / period) * Math.PI * 2 + k * 2.1) * 0.05
  const [bodies, lines] = [new Float32Array(size * size), new Float32Array(size * size)]
  const paint = (i: number, body: number, line: number): void => {
    bodies[i] = Math.max(bodies[i] ?? 0, body)
    lines[i] = Math.max(lines[i] ?? 0, line)
  }
  // Every few centimetres a leaf to the left or to the right, and now and then a flower.
  const pitch = period / 9
  for (let key = 0; key < 3; key++) {
    for (let id = 0; id < 9; id++) {
      const at = (id + 0.5) * pitch
      const side = (id + key) % 2 === 0 ? 1 : -1
      const root = stem(at, key)
      const turn = hash(id, key, 91) * 0.5
      if (hash(id, key, 92) > 0.72) for (let p = 0; p < 7; p++) sprig(size, period, [root + side * 0.045, at + 0.02], (p / 7) * Math.PI * 2 + turn, 0.034, 0.0085, paint)
      else {
        for (const [by, long] of [[0, 0.062], [0.021, 0.046]] as const) {
          sprig(size, period, [stem(at + by, key), at + by], side > 0 ? 0.35 + turn + by * 18 : Math.PI - 0.35 - turn - by * 18, long, long * 0.24, paint)
        }
      }
    }
  }
  return {
    period: [period, period],
    pixels: [size, size],
    draw(x, y) {
      const i = Math.floor((y / period) * size) * size + Math.floor((x / period) * size)
      const body = bodies[i] ?? 0
      let line = lines[i] ?? 0
      for (let k = 0; k < 3; k++) line = Math.max(line, 1 - step(0.0012, 0.0024, Math.abs(x - stem(y, k))))
      const weave = 1 + (hash(Math.floor(x * 1600), Math.floor(y * 400), 90) - 0.5) * 0.05
      const paper = blend(c, motif, body * 0.3)
      return { colour: shade(blend(paper, shade(c, 0.52), line * 0.55), weave), height: body * 0.0005 - line * 0.0003 }
    },
  }
}

/** Wallpaper with a dense jungle: layers of soft grey-green leaves on a light ground, finely drawn. */
function jungle(ground: Rgb): Recipe {
  const [cell, cells, size] = [0.09, 9, 1024]
  const period = cell * cells
  const greens: Rgb[] = [[0.45, 0.52, 0.42], [0.3, 0.4, 0.31], [0.56, 0.6, 0.47], [0.38, 0.47, 0.42]]
  const drawn = new Float32Array(size * size * 3)
  const base = shade(ground, 0.94)
  for (let i = 0; i < drawn.length; i++) drawn[i] = base[i % 3] ?? 0
  const leaf = (root: [number, number], angle: number, long: number, wide: number, c: Rgb): void => {
    sprig(size, period, root, angle, long, wide, (at, body, line, far) => {
      for (let k = 0; k < 3; k++) drawn[at * 3 + k] = mix(mix(drawn[at * 3 + k] ?? 0, (c[k] ?? 0) * (0.86 + 0.28 * far), body), (c[k] ?? 0) * 0.55, line * 0.7)
    })
  }
  for (const layer of [0, 1]) {
    for (let a = 0; a < cells; a++) {
      for (let row = 0; row < cells; row++) {
        const b = row + layer * 40
        const root: [number, number] = [(a + 0.25 + hash(a, b, 95) * 0.5 - layer * 0.5) * cell, (row + 0.1 + hash(a, b, 96) * 0.4 - layer * 0.5) * cell]
        const kind = hash(a, b, 97)
        const tint = blend(ground, greens[Math.floor(hash(a, b, 98) * 4)] ?? ground, layer === 0 ? 0.45 : 0.85)
        if (kind > 0.93) for (let p = 0; p < 5; p++) leaf(root, 1.57 + (p - 2) * 0.42, 0.05, 0.007, [0.62, 0.4, 0.33])
        // A fan of narrow leaves, or one broad one.
        else if (kind > 0.45) for (let p = 0; p < 7; p++) leaf(root, 1.57 + (p - 3) * 0.44 + (hash(a, b, 94) - 0.5) * 0.8, 0.074 - Math.abs(p - 3) * 0.006, 0.0085, tint)
        else leaf(root, 0.5 + hash(a, b, 94) * 2.1, 0.088, 0.024, tint)
      }
    }
  }
  return {
    period: [period, period],
    pixels: [size, size],
    draw(x, y) {
      const i = (Math.floor((y / period) * size) * size + Math.floor((x / period) * size)) * 3
      return { colour: [drawn[i] ?? 0, drawn[i + 1] ?? 0, drawn[i + 2] ?? 0], height: 0 }
    },
  }
}

/** Polished stone with light veins. */
function veins(c: Rgb, vein: Rgb): Recipe {
  const period = 1.8
  return {
    period: [period, period],
    pixels: [512, 512],
    draw(x, y) {
      const [u, v] = [x / period, y / period]
      const bend = cloud(u, v, 5, 5, 71)
      const line = (cells: number, seed: number): number => 1 - step(0, 0.05, Math.abs(cloud(u + bend * 0.12, v + bend * 0.2, cells, cells, seed) - 0.5))
      const light = Math.min(1, line(4, 72) * 0.75 + line(9, 73) * 0.35 + step(0.6, 0.75, bend) * 0.3)
      return { colour: blend(c, vein, light), height: 0 }
    },
  }
}

/** Short grass: thin blades in three greens, with a few dry ones. */
function lawn(c: Rgb): Recipe {
  const period = 2.4
  return {
    period: [period, period],
    pixels: [512, 512],
    draw(x, y) {
      const [u, v] = [x / period, y / period]
      const blade = noise(u, v, 256, 96, 61) * 0.5 + noise(u, v, 90, 256, 62) * 0.5
      const tuft = cloud(u, v, 20, 20, 63)
      const dry = step(0.62, 0.8, noise(u, v, 60, 60, 64)) * 0.35
      const tone = 0.62 + blade * 0.56 + (tuft - 0.5) * 0.3
      return { colour: blend(shade(c, tone), shade([0.62, 0.56, 0.36], tone), dry), height: (blade * 0.7 + tuft * 0.3) * 0.02 }
    },
  }
}

/** Boards that run along the y direction. */
function boards(c: Rgb, width: number, cols: number, length: number, vary: number, depth: number): Recipe {
  const period: [number, number] = [width * cols, length * 2]
  return {
    period,
    pixels: [512, 512],
    draw(x, y) {
      const col = Math.floor(x / width)
      const sy = y + hash(col, 0, 31) * length
      const board = Math.floor(sy / length)
      const lx = x - col * width
      const ly = sy - board * length
      const key = hash(col, mod(board, 2), 33)
      const u = x / period[0]
      const v = y / period[1]
      const grain = noise(u + key * 0.13, v, 140, 5, 35) * 0.6 + noise(u, v, 60, 9, 36) * 0.4
      const inside = step(0.0008, 0.0035, Math.min(lx, width - lx, ly, length - ly))
      return { colour: shade(c, (1 + (key - 0.5) * vary + (grain - 0.5) * 0.3) * mix(0.42, 1, inside)), height: (inside + grain * 0.12) * depth }
    },
  }
}

function pans(c: Rgb): Recipe {
  const w = 0.205
  const h = 0.33
  const period: [number, number] = [w * 8, h * 6]
  return {
    period,
    pixels: [512, 512],
    draw(x, y) {
      const col = Math.floor(x / w)
      const row = Math.floor(y / h)
      const lx = x / w - col
      const ly = y / h - row
      const wave = Math.sin(lx * Math.PI * 2 + 0.5)
      const lap = step(0, 0.1, ly)
      const seam = step(0, 0.06, lx)
      const u = x / period[0]
      const v = y / period[1]
      const tone = 1 + (hash(col, row, 41) - 0.5) * 0.24 + (cloud(u, v, 10, 10, 42) - 0.5) * 0.35 + wave * 0.1
      return { colour: shade(c, tone * mix(0.4, 1, lap) * mix(0.72, 1, seam)), height: wave * 0.026 + (1 - ly) * 0.035 * lap }
    },
  }
}

function ribs(c: Rgb, other: Rgb | null, along: 'x' | 'y', pitch: number, count: number, depth: number): Recipe {
  const p = pitch * count
  return {
    period: [p, p],
    pixels: [512, 512],
    draw(x, y) {
      const wave = Math.sin(((along === 'x' ? x : y) / pitch) * Math.PI * 2)
      const u = x / p
      const v = y / p
      const patch = other === null ? 0 : step(0.5, 0.58, noise(u, v, 5, 2, 51) * 0.75 + noise(u, v, 24, 7, 52) * 0.25)
      const tone = 1 + wave * 0.12 + (cloud(u, v, 20, 10, 53) - 0.5) * 0.35
      return { colour: shade(other === null ? c : blend(c, other, patch), tone), height: wave * depth }
    },
  }
}

function cells(c: Rgb): Recipe {
  const w = 0.17
  return {
    period: [w * 2, w * 2],
    pixels: [256, 256],
    draw(x, y) {
      const lx = mod(x, w)
      const ly = mod(y, w)
      const line = 1 - step(0.0015, 0.004, Math.min(lx, w - lx, ly, w - ly))
      const wire = 1 - step(0.0006, 0.0018, Math.abs(mod(lx, w / 3) - w / 6))
      return { colour: blend(c, [0.4, 0.42, 0.46], Math.max(line * 0.5, wire * 0.22)), height: 0 }
    },
  }
}

export const defaultColours: Record<MaterialName, string> = {
  brick: '#a9694c',
  plaster: '#e9e6e0',
  white: '#eceae4',
  dark: '#26282a',
  trim: '#1f332c',
  glass: '#27343b',
  frosted: '#b9c4c4',
  planks: '#6b4c38',
  carpet: '#8d8a84',
  tiles: '#b7b2a8',
  pavers: '#80604f',
  clinkers: '#625750',
  concrete: '#b1ada4',
  soil: '#5c4937',
  grass: '#717d50',
  corrugated: '#7c4632',
  'corrugated-roof': '#93805f',
  'roof-tiles': '#5a514e',
  roofing: '#434545',
  metal: '#9aa0a3',
  clay: '#dcd9d3',
  solar: '#1d2839',
  wood: '#b08459',
  cabinet: '#5d5046',
  worktop: '#232324',
  fabric: '#c9bfb0',
  leaves: '#64794a',
  blossom: '#cfa9b6',
  paint: '#a9ae9b',
  'paint-low': '#9aa8bb',
  leather: '#6b3a2b',
  cognac: '#7d4526',
  mahogany: '#54231a',
  wenge: '#3a2a22',
  cream: '#cfc3a0',
  wallpaper: '#a98f4a',
  panelling: '#463a2b',
  zebrano: '#4b4037',
  rust: '#96603c',
  slate: '#3b3d3c',
  marble: '#4a3f35',
  stone: '#8b8172',
  pine: '#7a4a28',
  brass: '#b0904f',
  lacquer: '#6f8688',
  iron: '#8f8a80',
  navy: '#474d5e',
  moss: '#75855f',
  forest: '#66715f',
  anthracite: '#5b5c61',
  sage: '#8f8d79',
  taupe: '#a59b97',
  lime: '#b3c28f',
  jungle: '#dcd8c9',
  'tiles-wall': '#c4c6c8',
  'tiles-blue': '#5f7188',
  rug: '#9c8568',
  asphalt: '#8b898a',
  'far-brick': '#c4b2a4',
  'far-roof': '#857e7a',
  'far-wood': '#94806a',
  'far-glass': '#4a565d',
}

/** Flower colours, each with that of its heart. One small picture holds them all, so all flowers are one mesh. */
const petals: Record<Bloom | 'dry', [string, string]> = {
  white: ['#efece2', '#d9d2b4'],
  pink: ['#e3a3b4', '#c66f8c'],
  crimson: ['#efdfe4', '#a81c4c'],
  red: ['#c02436', '#86121f'],
  orange: ['#e99a5c', '#c9682c'],
  yellow: ['#ecc04a', '#c98f22'],
  lime: ['#bccb7c', '#93a852'],
  purple: ['#8a78c0', '#5f4d9c'],
  dry: ['#a08663', '#7d6547'],
}
const cellNames: (Bloom | 'dry')[] = [...bloomNames, 'dry']
/** Where a colour stands in the drawing of the petals, in cells. */
export const bloomCell = (name: Bloom | 'dry', heart: boolean): [number, number] => [cellNames.indexOf(name) + 0.5, heart ? 1.5 : 0.5]

function recipe(name: MaterialName | InnerName, c: Rgb): Recipe | null {
  switch (name) {
    case 'brick':
      return bond(c, [0.7, 0.66, 0.6], 0.22, 0.0625, 8, 32, 0.011, 0.34, 0.005, [1024, 1024])
    case 'far-brick':
      return bond(c, [0.72, 0.69, 0.64], 0.22, 0.0625, 8, 32, 0.011, 0.3, 0.004, [512, 512])
    case 'far-roof':
      return pans(c)
    case 'far-wood':
      return boards(c, 0.14, 8, 2.6, 0.4, 0.003)
    case 'cap':
      return rough(c, 0.8, 20, 0.12, 0.0006)
    case 'slabs':
      return bond(c, [0.4, 0.39, 0.35], 0.3, 0.3, 6, 6, 0.007, 0.2, 0.003, [512, 512])
    case 'petals':
      return {
        period: [cellNames.length, 2],
        pixels: [cellNames.length * 8, 16],
        draw: (x, y) => ({ colour: parseColour(petals[cellNames[Math.floor(x)] ?? 'dry'][Math.floor(y)] ?? '#ffffff'), height: 0 }),
      }
    case 'weave':
      return woven(c)
    case 'bark':
      return rough(c, 0.5, 9, 0.7, 0.012)
    case 'asphalt':
      return rough(c, 1.6, 12, 0.2, 0.002)
    case 'clinkers':
    case 'pavers':
      return bond(c, [0.33, 0.3, 0.27], 0.21, 0.07, 8, 24, 0.006, 0.4, 0.005, [512, 512])
    case 'tiles':
      return bond(c, [0.55, 0.53, 0.5], 0.6, 0.6, 2, 2, 0.004, 0.06, 0.0015, [512, 512])
    case 'planks':
      return boards(c, 0.17, 8, 1.6, 0.36, 0.0012)
    case 'pine':
      return boards(c, 0.16, 6, 2.2, 0.35, 0.001)
    case 'zebrano':
      return streaks(c)
    case 'wallpaper':
      return foliage(c, [0.84, 0.74, 0.55])
    case 'marble':
      return veins(c, [0.78, 0.72, 0.63])
    case 'rust':
      return bond(c, [0.32, 0.25, 0.2], 0.6, 0.3, 4, 6, 0.003, 0.25, 0.001, [512, 512])
    case 'jungle':
      return jungle(c)
    case 'tiles-wall':
      return bond(c, [0.62, 0.62, 0.61], 0.2, 0.25, 4, 4, 0.003, 0.05, 0.0008, [512, 512], 0)
    case 'tiles-blue':
      return bond(c, [0.55, 0.58, 0.62], 0.3, 0.3, 4, 4, 0.004, 0.12, 0.0008, [512, 512], 0)
    case 'iron':
      return rough(c, 0.4, 14, 0.42, 0.0012)
    case 'slate':
      return rough(c, 1.3, 7, 0.5, 0.004)
    case 'stone':
      return rough(c, 0.3, 12, 0.4, 0.004)
    case 'cream':
      return rough(c, 1.2, 8, 0.035, 0.0006)
    case 'wenge':
      return boards(c, 0.22, 6, 2.4, 0.3, 0.0008)
    case 'mahogany':
      return boards(c, 0.3, 4, 2.4, 0.16, 0.0003)
    case 'wood':
      return boards(c, 0.12, 8, 2.4, 0.24, 0.0008)
    case 'cabinet':
      return boards(c, 0.6, 2, 3, 0.05, 0.0004)
    case 'roof-tiles':
      return pans(c)
    case 'corrugated':
      return ribs(c, [0.5, 0.53, 0.55], 'x', 0.076, 32, 0.011)
    case 'corrugated-roof':
      return ribs(c, null, 'y', 0.18, 12, 0.018)
    case 'solar':
      return cells(c)
    case 'paint':
    case 'paint-low':
    case 'clay':
    case 'navy':
    case 'moss':
    case 'forest':
    case 'sage':
    case 'taupe':
    case 'plaster':
      return rolled(c)
    case 'anthracite':
      return rough(c, 0.4, 60, 0.05, 0.0003)
    case 'fabric':
      return rough(c, 0.3, 64, 0.07, 0.0012, 512)
    case 'leather':
    case 'cognac':
      return rough(c, 0.5, 9, 0.22, 0.0012)
    case 'rug':
      return rough(c, 0.4, 30, 0.4, 0.004)
    case 'carpet':
      return pile(c)
    case 'concrete':
      return rough(c, 2, 5, 0.14, 0.0015)
    case 'roofing':
      return rough(c, 1.5, 6, 0.24, 0.003)
    case 'soil':
      return rough(c, 1.1, 12, 0.75, 0.03, 512)
    case 'grass':
      return lawn(c)
    default:
      return null
  }
}

/** The pixels of a surface; plain data, so a worker can make it. */
export interface Painting {
  colour: Uint8Array<ArrayBuffer>
  normal: Uint8Array<ArrayBuffer>
  size: [number, number]
  /** Size in metres of one repeat. */
  period: [number, number]
}

const plainNames = new Set<MaterialName | InnerName>(['white', 'dark', 'trim', 'glass', 'far-glass', 'frosted', 'metal', 'brass', 'worktop', 'lacquer', 'lime', 'panelling', 'leaves', 'blossom'])
/** Whether a surface has a drawing; a plain one only needs its colour. A list, because preparing a drawing already takes time. */
export const isPainted = (name: MaterialName | InnerName): boolean => !plainNames.has(name)

/** Null for a plain surface, which only needs its colour. */
export function paintSurface(name: MaterialName | InnerName, colour: string): Painting | null {
  const chosen = recipe(name, parseColour(colour))
  if (chosen === null) return null
  const [w, h] = chosen.pixels
  const [pw, ph] = chosen.period
  const pixels = new Uint8Array(w * h * 4)
  const heights = new Float32Array(w * h)
  for (let y = 0, i = 0; y < h; y++) {
    for (let x = 0; x < w; x++, i++) {
      const s = chosen.draw(((x + 0.5) / w) * pw, ((y + 0.5) / h) * ph)
      heights[i] = s.height
      for (let k = 0; k < 3; k++) pixels[i * 4 + k] = Math.min(255, Math.max(0, (s.colour[k] ?? 0) * 255))
      pixels[i * 4 + 3] = 255
    }
  }
  const normals = new Uint8Array(w * h * 4)
  const at = (x: number, y: number): number => heights[mod(y, h) * w + mod(x, w)] ?? 0
  for (let y = 0, i = 0; y < h; y++) {
    for (let x = 0; x < w; x++, i += 4) {
      const nx = -((at(x + 1, y) - at(x - 1, y)) * w) / (2 * pw)
      const ny = -((at(x, y + 1) - at(x, y - 1)) * h) / (2 * ph)
      const length = Math.hypot(nx, ny, 1)
      normals[i] = (nx / length) * 127.5 + 127.5
      normals[i + 1] = (ny / length) * 127.5 + 127.5
      normals[i + 2] = 127.5 / length + 127.5
      normals[i + 3] = 255
    }
  }
  return { colour: pixels, normal: normals, size: [w, h], period: [pw, ph] }
}
