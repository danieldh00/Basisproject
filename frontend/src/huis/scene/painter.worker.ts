import type { Answer, Order } from './dressing'
import { paintSurface } from './textures'

/** Paints one surface per message; see `paintAll()` in `dressing.ts`. */
addEventListener('message', ({ data: { name, colour } }: MessageEvent<Order>) => {
  const painting = paintSurface(name, colour)
  const answer: Answer = { name, painting }
  postMessage(answer, { transfer: painting === null ? [] : [painting.colour.buffer, painting.normal.buffer] })
})
