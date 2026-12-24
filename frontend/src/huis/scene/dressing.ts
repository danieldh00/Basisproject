import { DataTexture, LinearFilter, LinearMipmapLinearFilter, RepeatWrapping, RGBAFormat, SRGBColorSpace } from 'three'

import type { MaterialName } from '../model/schema'
import type { InnerName } from './surfaces'
import { paintSurface, type Painting } from './textures'

export interface SurfaceTextures {
  map: DataTexture
  normalMap: DataTexture
}

/** Makes the pictures for the graphics card out of a painted surface. */
export function texturesOf({ colour, normal, size: [w, h], period: [pw, ph] }: Painting, anisotropy: number): SurfaceTextures {
  const make = (data: Uint8Array): DataTexture => {
    const texture = new DataTexture(data, w, h, RGBAFormat)
    texture.wrapS = texture.wrapT = RepeatWrapping
    texture.repeat.set(1 / pw, 1 / ph)
    texture.magFilter = LinearFilter
    texture.minFilter = LinearMipmapLinearFilter
    texture.generateMipmaps = true
    texture.anisotropy = anisotropy
    texture.needsUpdate = true
    return texture
  }
  const map = make(colour)
  map.colorSpace = SRGBColorSpace
  return { map, normalMap: make(normal) }
}

/** One pixel that stands in until a surface is painted: its programs are the same, so they can be built meanwhile. */
export function plainTexture(pixel: [number, number, number, number], coloured = false): DataTexture {
  const texture = new DataTexture(new Uint8Array(pixel), 1, 1, RGBAFormat)
  if (coloured) texture.colorSpace = SRGBColorSpace
  texture.needsUpdate = true
  return texture
}

export interface Order<N extends MaterialName | InnerName = MaterialName | InnerName> {
  name: N
  colour: string
}
export type Answer = { name: string; painting: Painting | null }

/** More at the same time does not help: a phone has two to four fast cores. */
const WORKERS = 4

/**
 * Paints surfaces in workers, several at the same time and in this order, and hands each over as soon as it is there. This is by far the
 * most work when the page opens, and the page keeps responding meanwhile. Where there are no workers, or one fails, the
 * page paints what is left itself.
 */
export async function paintAll<N extends MaterialName | InnerName>(orders: Order<N>[], done: (name: N, painting: Painting | null) => void, gone: () => boolean): Promise<void> {
  const waiting = [...orders]
  const left = new Set(orders)
  const work = (): Promise<void> => new Promise((resolve) => {
    let worker: Worker
    try {
      worker = new Worker(new URL('./painter.worker.ts', import.meta.url), { type: 'module' })
    } catch {
      resolve()
      return
    }
    const stop = (): void => {
      worker.terminate()
      resolve()
    }
    let order: Order<N> | undefined
    const next = (): void => {
      order = gone() ? undefined : waiting.shift()
      if (order === undefined) stop()
      else worker.postMessage(order)
    }
    worker.onmessage = ({ data }: MessageEvent<Answer>) => {
      if (order !== undefined && !gone()) {
        left.delete(order)
        done(order.name, data.painting)
      }
      next()
    }
    worker.onerror = worker.onmessageerror = stop
    next()
  })
  if (typeof Worker !== 'undefined') await Promise.all(Array.from({ length: Math.min(WORKERS, Math.max(1, navigator.hardwareConcurrency - 1), orders.length) }, work))
  for (const { name, colour } of left) {
    await new Promise((resolve) => setTimeout(resolve))
    if (gone()) return
    done(name, paintSurface(name, colour))
  }
}
