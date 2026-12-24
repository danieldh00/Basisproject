import { gzipSync } from 'node:zlib'

import type { LifelikeRoom } from '../model/lifelike'

/** An invented room of four by three metres, packed like a real one: the floor and one wall, a lamp and two places of the sun. */
const zigzag = (v: number): number => (v << 1) ^ (v >> 31)

/** Differences between neighbours, high bytes first. */
export function packWords(list: number[], width: number): Uint8Array {
  const packed = new Uint8Array(list.length * 2)
  let w = 0
  for (let c = 0; c < width; c++) {
    let was = 0
    for (let i = c; i < list.length; i += width, w++) {
      const value = list[i] ?? 0
      const step = zigzag(((value - was) << 16) >> 16)
      was = value
      packed[w] = (step >> 8) & 255
      packed[list.length + w] = step & 255
    }
  }
  return packed
}

export function packDirections(list: number[]): Uint8Array {
  const packed = new Uint8Array(list.length)
  let w = 0
  for (let c = 0; c < 3; c++) {
    let was = 0
    for (let i = c; i < list.length; i += 3, w++) {
      packed[w] = ((list[i] ?? 0) - was) & 255
      was = list[i] ?? 0
    }
  }
  return packed
}

export function packCorners(list: number[]): Uint8Array {
  const packed: number[] = []
  let was = 0
  for (const i of list) {
    let step = zigzag(i - was)
    was = i
    while (step > 127) {
      packed.push((step & 127) | 128)
      step >>>= 7
    }
    packed.push(step)
  }
  return new Uint8Array(packed)
}

export function container(files: Record<string, Uint8Array>): Uint8Array<ArrayBuffer> {
  let at = 0
  const list = Object.fromEntries(Object.entries(files).map(([name, bytes]) => {
    const piece: [number, number] = [at, bytes.length]
    at += bytes.length
    return [name, piece]
  }))
  const head = new TextEncoder().encode(JSON.stringify(list))
  const all = new Uint8Array(12 + head.length + at)
  all.set(new TextEncoder().encode('KAMER001'))
  new DataView(all.buffer).setUint32(8, head.length, true)
  all.set(head, 12)
  let to = 12 + head.length
  for (const bytes of Object.values(files)) {
    all.set(bytes, to)
    to += bytes.length
  }
  return all
}

/** Floor and back wall as two squares. */
export const shapes = {
  at: [0, 0, 0, 65535, 0, 0, 65535, 0, 65535, 0, 0, 65535, 0, 0, 0, 65535, 0, 0, 65535, 65535, 0, 0, 65535, 0],
  normal: [0, 127, 0, 0, 127, 0, 0, 127, 0, 0, 127, 0, 0, 0, 127, 0, 0, 127, 0, 0, 127, 0, 0, 127],
  uv: [0, 0, 65535, 0, 65535, 65535, 0, 65535, 0, 0, 65535, 0, 65535, 65535, 0, 65535],
  index: [0, 2, 1, 0, 3, 2, 4, 5, 6, 4, 6, 7],
}

export function sampleRoom(change: Partial<LifelikeRoom> = {}): { room: LifelikeRoom; geometry: Uint8Array } {
  const pieces = [packWords(shapes.at, 3), packDirections(shapes.normal), packWords(shapes.uv, 2), packWords(shapes.uv, 2), packCorners(shapes.index)]
  let from = 0
  const [at, normal, uv, light, index] = pieces.map((bytes): [number, number] => {
    const piece: [number, number] = [from, bytes.length]
    from += bytes.length
    return piece
  }) as [[number, number], [number, number], [number, number], [number, number], [number, number]]
  const box = { x: [0, 4], y: [0, 3], z: [0, 2.6] } satisfies LifelikeRoom['boxes'][number]
  const room: LifelikeRoom = {
    pieces: [],
    version: 1,
    name: 'Voorbeeldkamer',
    level: 0,
    boxes: [box],
    mirrors: [{ ...box, centre: [2, 1.5, 1.4] }],
    groups: [
      { id: 'floor', away: [] },
      { id: 'wall', away: [{ axis: 'y', side: 1, at: 3 }] },
      { id: 'corner', away: [{ axis: 'x', side: -1, at: 0 }, { axis: 'y', side: 1, at: 3 }] },
      { id: 'up', away: [], curtains: 'open' },
      { id: 'down', away: [], curtains: 'closed' },
    ],
    stands: [],
    devices: ['light.voorbeeld'],
    meshes: [{ material: 'plain', count: 8, triangles: 4, box: [[0, 4], [0, 2.6], [-3, 3]], tile: [[0, 1], [0, 1]], groups: [[0, 4], [1, 4]], at, normal, uv, light, index }],
    materials: { plain: { colour: '#888888', roughness: 0.8, metalness: 0, bump: 1, both: false, pane: false } },
    lights: [{ id: 'lamp', entity: 'light.voorbeeld', map: 'lm_lamp', env: 'env_lamp', scale: 2, shine: 4, mean: 0.05, at: [[2, 1.5, 2]], reach: 2, halo: 0.5 }],
    sky: { map: 'lm_sky', env: 'env_sky', scale: 3, shine: 5, mean: 0.1, windows: [{ at: [2, 0, 1.5], sun: [90, 270] }] },
    top: { map: 'lm_top', scale: 1, mean: 0.2 },
    sun: [{ azimuth: 150, elevation: 20, map: 'sun_a', scale: 1, mean: 0.1 }, { azimuth: 210, elevation: 20, map: 'sun_b', scale: 1, mean: 0.1 }],
    ...change,
  }
  const all = new Uint8Array(from)
  let to = 0
  for (const bytes of pieces) {
    all.set(bytes, to)
    to += bytes.length
  }
  return { room, geometry: new Uint8Array(gzipSync(all)) }
}

/** The whole file as it is chosen in the settings. */
export function roomFile(change: Partial<LifelikeRoom> = {}): Uint8Array<ArrayBuffer> {
  const { room, geometry } = sampleRoom(change)
  return container({
    shared: container({ manifest: new TextEncoder().encode(JSON.stringify(room)), geometry }),
    phone: container({ lm_lamp: new Uint8Array([1]) }),
    desktop: container({ lm_lamp: new Uint8Array([1, 2]) }),
  })
}
