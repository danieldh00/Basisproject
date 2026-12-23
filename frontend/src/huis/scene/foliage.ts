import { DataTexture, LinearFilter, LinearMipmapLinearFilter, RGBAFormat, SRGBColorSpace } from 'three'

/** Small cards with a drawing of leaves, needles or twigs on them; what is not leaf is see-through. */
export const cardNames = ['foliage', 'foliage-fresh', 'foliage-gold', 'foliage-rust', 'twigs', 'needles', 'tuft', 'litter', 'litter-fresh'] as const
export type CardName = (typeof cardNames)[number]

type Pen = CanvasRenderingContext2D
type Random = () => number
const SIZE = 512

const pick = (rnd: Random, list: string[]): string => list[Math.floor(rnd() * list.length)] ?? '#556b2f'

/** Loose leaves around thin stems, densest in the middle. */
const foliage = (greens: string[]) => (pen: Pen, rnd: Random): void => {
  pen.lineCap = 'round'
  for (let i = 0; i < 14; i++) {
    const a = rnd() * Math.PI * 2
    pen.strokeStyle = '#4a3d2c'
    pen.lineWidth = 3
    pen.beginPath()
    pen.moveTo(256, 256)
    pen.lineTo(256 + Math.cos(a) * 190, 256 + Math.sin(a) * 190)
    pen.stroke()
  }
  for (let i = 0; i < 330; i++) {
    const a = rnd() * Math.PI * 2
    const r = Math.sqrt(rnd()) * 222 * (0.8 + 0.2 * Math.sin(a * 5 + 1))
    const long = 17 + rnd() * 15
    pen.save()
    pen.translate(256 + Math.cos(a) * r, 256 + Math.sin(a) * r)
    pen.rotate(a + (rnd() - 0.5) * 2.4)
    // Deeper leaves are drawn first and are darker.
    pen.globalAlpha = 1
    pen.fillStyle = pick(rnd, i < 130 ? greens.slice(0, 3) : greens)
    pen.beginPath()
    pen.moveTo(-long, 0)
    pen.quadraticCurveTo(0, -long * 0.62, long, 0)
    pen.quadraticCurveTo(0, long * 0.62, -long, 0)
    pen.fill()
    pen.strokeStyle = 'rgba(210,220,160,0.35)'
    pen.lineWidth = 1.2
    pen.beginPath()
    pen.moveTo(-long * 0.8, 0)
    pen.lineTo(long * 0.8, 0)
    pen.stroke()
    pen.restore()
  }
}

/** A bare branch that keeps splitting, from the bottom of the card to the top. */
function twigs(pen: Pen, rnd: Random): void {
  pen.lineCap = 'round'
  const grow = (x: number, y: number, a: number, long: number, thick: number): void => {
    const bend = a + (rnd() - 0.5) * 0.35
    const [mx, my] = [x + Math.cos(a) * long * 0.5, y - Math.sin(a) * long * 0.5]
    const [ex, ey] = [mx + Math.cos(bend) * long * 0.5, my - Math.sin(bend) * long * 0.5]
    pen.strokeStyle = pick(rnd, ['#5d5143', '#6e6151', '#4e4438', '#7b6e5c'])
    pen.lineWidth = Math.max(2.1, thick)
    pen.beginPath()
    pen.moveTo(x, y)
    pen.quadraticCurveTo(mx, my, ex, ey)
    pen.stroke()
    if (long < 22) return
    grow(ex, ey, bend + 0.1 + rnd() * 0.3, long * (0.68 + rnd() * 0.16), thick * 0.72)
    grow(ex, ey, bend - 0.1 - rnd() * 0.35, long * (0.64 + rnd() * 0.16), thick * 0.68)
    if (rnd() < 0.55) grow(mx, my, bend + (rnd() < 0.5 ? 1 : -1) * (0.5 + rnd() * 0.4), long * 0.55, thick * 0.5)
  }
  grow(256, 510, Math.PI / 2, 122, 9)
  grow(256, 505, Math.PI / 2 + 0.5, 96, 6)
  grow(256, 505, Math.PI / 2 - 0.5, 96, 6)
}

/** One spruce branch from above: a stem at the bottom, side twigs with needles hanging off it. */
function needles(pen: Pen, rnd: Random): void {
  const greens = ['#33481f', '#405827', '#4d6630', '#5f773b', '#2a3b1c', '#718545']
  const brush = (x0: number, y0: number, x1: number, y1: number, long: number): void => {
    const length = Math.hypot(x1 - x0, y1 - y0)
    const a = Math.atan2(y1 - y0, x1 - x0)
    pen.strokeStyle = '#43352a'
    pen.lineWidth = 4
    pen.beginPath()
    pen.moveTo(x0, y0)
    pen.lineTo(x1, y1)
    pen.stroke()
    for (let d = 0; d < length; d += 2.2) {
      const [x, y] = [x0 + Math.cos(a) * d, y0 + Math.sin(a) * d]
      for (const s of [-1, 1]) {
        const lean = a + s * (0.65 + rnd() * 0.5)
        const l = long * (0.7 + rnd() * 0.5)
        pen.strokeStyle = pick(rnd, greens)
        pen.lineWidth = 2.6
        pen.beginPath()
        pen.moveTo(x, y)
        pen.lineTo(x + Math.cos(lean) * l, y + Math.sin(lean) * l)
        pen.stroke()
      }
    }
  }
  brush(256, 512, 256, 22, 20)
  for (let i = 0; i < 17; i++) {
    const y = 490 - i * 27
    // Widest at a third, pointed at the tip.
    const wide = 215 * Math.min(1, 0.45 + i * 0.14) * (1 - i / 19)
    for (const s of [-1, 1]) brush(256, y, 256 + s * wide * (0.86 + rnd() * 0.2), y - wide * (0.42 + rnd() * 0.2), 19)
  }
}

/** A tuft of long grass, blades fanning out from the foot. */
function tuft(pen: Pen, rnd: Random): void {
  for (let i = 0; i < 95; i++) {
    const x = 256 + (rnd() - 0.5) * 210
    const lean = (x - 256) * 0.7 + (rnd() - 0.5) * 190
    const high = 170 + rnd() * 300
    pen.fillStyle = pick(rnd, ['#5b6a34', '#6a783e', '#77824a', '#8d8c57', '#a39a68', '#4c5a2c'])
    pen.beginPath()
    pen.moveTo(x - 6, 512)
    pen.quadraticCurveTo(x + lean * 0.2, 512 - high * 0.6, x + lean, 512 - high)
    pen.quadraticCurveTo(x + lean * 0.2 + 8, 512 - high * 0.55, x + 6, 512)
    pen.fill()
  }
}

/** Fallen leaves, lying loose. */
const litter = (browns: string[]) => (pen: Pen, rnd: Random): void => {
  for (let i = 0; i < 190; i++) {
    const a = rnd() * Math.PI * 2
    const r = Math.sqrt(rnd()) * 235
    const long = 10 + rnd() * 11
    pen.save()
    pen.translate(256 + Math.cos(a) * r, 256 + Math.sin(a) * r)
    pen.rotate(rnd() * 6.3)
    pen.fillStyle = pick(rnd, browns)
    pen.beginPath()
    pen.moveTo(-long, 0)
    pen.quadraticCurveTo(0, -long * 0.8, long, 0)
    pen.quadraticCurveTo(0, long * 0.8, -long, 0)
    pen.fill()
    pen.restore()
  }
}

const painters: Record<CardName, (pen: Pen, rnd: Random) => void> = {
  foliage: foliage(['#3f5429', '#4b6330', '#587238', '#667f41', '#74894a', '#34471f']),
  // The darkest three come first: those lie at the back.
  'foliage-fresh': foliage(['#5a7a30', '#688a38', '#789a44', '#8bac52', '#9cba62', '#547330']),
  'foliage-gold': foliage(['#8a6a22', '#a07c28', '#b58d30', '#c79f3c', '#d6b14e', '#7f8a3a']),
  'foliage-rust': foliage(['#6e3a1e', '#864a22', '#9c5a28', '#b06c30', '#bf8038', '#7a6a2c']),
  twigs,
  needles,
  tuft,
  litter: litter(['#6e5236', '#80613e', '#927149', '#5c432d', '#865c36', '#9c7c54']),
  'litter-fresh': litter(['#b5832f', '#c99a3a', '#a4622b', '#8c4a24', '#d1ab4c', '#8f6c42', '#98893e']),
}

/** Null where nothing can be drawn, as in a test. */
export function drawCard(name: CardName, rnd: Random, anisotropy: number): DataTexture | null {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = SIZE
  const pen = canvas.getContext('2d', { willReadFrequently: true })
  if (pen === null) return null
  painters[name](pen, rnd)
  const { data } = pen.getImageData(0, 0, SIZE, SIZE)
  // The see-through part gets the average colour, otherwise the edges turn black from afar.
  const sum = [0, 0, 0]
  let count = 0
  for (let i = 0; i < data.length; i += 4) {
    if ((data[i + 3] ?? 0) < 200) continue
    count++
    for (let k = 0; k < 3; k++) sum[k] = (sum[k] ?? 0) + (data[i + k] ?? 0)
  }
  const pixels = new Uint8Array(data.length)
  for (let y = 0; y < SIZE; y++) {
    for (let x = 0; x < SIZE; x++) {
      const [from, to] = [(y * SIZE + x) * 4, ((SIZE - 1 - y) * SIZE + x) * 4]
      const solid = (data[from + 3] ?? 0) > 100
      for (let k = 0; k < 3; k++) pixels[to + k] = solid ? (data[from + k] ?? 0) : (sum[k] ?? 0) / Math.max(1, count)
      pixels[to + 3] = data[from + 3] ?? 0
    }
  }
  const texture = new DataTexture(pixels, SIZE, SIZE, RGBAFormat)
  texture.magFilter = LinearFilter
  texture.minFilter = LinearMipmapLinearFilter
  texture.generateMipmaps = true
  texture.anisotropy = anisotropy
  texture.colorSpace = SRGBColorSpace
  texture.needsUpdate = true
  return texture
}
