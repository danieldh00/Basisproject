import type { Painting } from './textures'

/** Width, height, and the size in metres of one repeat. */
const HEAD = 4
const HEAD_BYTES = HEAD * Float32Array.BYTES_PER_ELEMENT
/** The colour, and two of the three sides of the direction: the third follows from those. */
const PER_PIXEL = 5

/** A painted surface as it is kept on the device: no more bytes than needed, because there are some fifty of them. */
export function packPainting({ colour, normal, size, period }: Painting): Uint8Array<ArrayBuffer> {
  const count = size[0] * size[1]
  const packed = new Uint8Array(HEAD_BYTES + count * PER_PIXEL)
  new Float32Array(packed.buffer, 0, HEAD).set([...size, ...period])
  for (let i = 0, from = 0, to = HEAD_BYTES; i < count; i++, from += 4, to += PER_PIXEL) {
    packed[to] = colour[from] ?? 0
    packed[to + 1] = colour[from + 1] ?? 0
    packed[to + 2] = colour[from + 2] ?? 0
    packed[to + 3] = normal[from] ?? 0
    packed[to + 4] = normal[from + 1] ?? 0
  }
  return packed
}

/** The surface again; null when these are not the bytes of one. */
export function unpackPainting(packed: Uint8Array<ArrayBuffer>): Painting | null {
  if (packed.byteLength < HEAD_BYTES) return null
  const [w = 0, h = 0, pw = 0, ph = 0] = new Float32Array(packed.slice(0, HEAD_BYTES).buffer)
  const count = w * h
  if (packed.byteLength !== HEAD_BYTES + count * PER_PIXEL || !(pw > 0 && ph > 0)) return null
  const colour = new Uint8Array(count * 4)
  const normal = new Uint8Array(count * 4)
  for (let i = 0, from = HEAD_BYTES, to = 0; i < count; i++, from += PER_PIXEL, to += 4) {
    colour[to] = packed[from] ?? 0
    colour[to + 1] = packed[from + 1] ?? 0
    colour[to + 2] = packed[from + 2] ?? 0
    const [x, y] = [packed[from + 3] ?? 0, packed[from + 4] ?? 0]
    const [nx, ny] = [x / 127.5 - 1, y / 127.5 - 1]
    normal[to] = x
    normal[to + 1] = y
    normal[to + 2] = Math.sqrt(Math.max(0, 1 - nx * nx - ny * ny)) * 127.5 + 127.5
    colour[to + 3] = normal[to + 3] = 255
  }
  return { colour, normal, size: [w, h], period: [pw, ph] }
}
