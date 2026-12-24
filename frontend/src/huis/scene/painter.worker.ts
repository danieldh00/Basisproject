import { keep, readKept } from '@/api/houseStore'

import type { Answer, Order } from './dressing'
import { packPainting, unpackPainting } from './packing'
import { paintSurface, type Painting } from './textures'

/** The name of this file changes with every change of what it paints, and only then: a new version of the page keeps the surfaces. */
const version = location.href

/** From this device when it was painted here before, which is many times faster. */
async function painted({ name, colour }: Order): Promise<Painting | null> {
  if (import.meta.env.DEV) return paintSurface(name, colour)
  const key = `${colour} ${version}`
  const kept = await readKept(`paint-${name}`, key)
  const known = kept === null ? null : unpackPainting(kept)
  if (known !== null) return known
  const painting = paintSurface(name, colour)
  if (painting !== null) void keep(`paint-${name}`, key, packPainting(painting).buffer).catch(() => undefined)
  return painting
}

/** Paints one surface per message; see `paintAll()` in `dressing.ts`. */
addEventListener('message', ({ data }: MessageEvent<Order>) => {
  void painted(data).then((painting) => {
    const answer: Answer = { name: data.name, painting }
    postMessage(answer, { transfer: painting === null ? [] : [painting.colour.buffer, painting.normal.buffer] })
  })
})
