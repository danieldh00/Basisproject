import type { PointLight } from 'three'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { exampleDevices, exampleHouse } from '../demo/example'
import type { DeviceNow } from '../model/live'
import { Devices } from '../scene/devices'
import { paintAll, type Answer, type Order } from '../scene/dressing'
import type { Painting } from '../scene/textures'

// Who paints is tested here, not what: a real surface takes seconds on a slow machine.
vi.mock('../scene/textures', async (original) => ({ ...await original<object>(), paintSurface: () => null }))

afterEach(() => { vi.unstubAllGlobals() })

describe('lights', () => {
  it('are always the same number, because three builds every material again for another one', () => {
    // jsdom draws nothing, and the halo is only a picture.
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
    const file = exampleDevices()
    const devices = new Devices(exampleHouse(), file, true)
    const lights = (): PointLight[] => {
      const found: PointLight[] = []
      devices.group.traverseVisible((o) => { if ('isPointLight' in o) found.push(o as PointLight) })
      return found
    }
    const count = lights().length
    expect(count).toBeGreaterThan(0)
    const glow = (level: number): Map<string, DeviceNow> => new Map(file.devices.map((d) => [d.id, { warnings: [], glow: { level, colour: [255, 220, 180] } } as unknown as DeviceNow]))
    for (const open of [null, 0, 1, 'all', null] as const) {
      devices.open(open)
      devices.update(glow(1), new Map(), false)
      expect(lights()).toHaveLength(count)
    }
    devices.open('all')
    devices.update(glow(1), new Map(), false)
    expect(lights().some((l) => l.intensity > 0)).toBe(true)
    devices.update(new Map(), new Map(), false)
    expect(lights()).toHaveLength(count)
    expect(lights().every((l) => l.intensity === 0)).toBe(true)
  })
})

describe('painting', () => {
  const orders: Order[] = [{ name: 'wood', colour: '#aa8855' }, { name: 'brick', colour: '#884433' }, { name: 'carpet', colour: '#777777' }]
  const collect = async (gone = (): boolean => false): Promise<string[]> => {
    const names: string[] = []
    await paintAll(orders, (name) => { names.push(name) }, gone)
    return names.sort()
  }
  /** Answers every order, except those it fails on. */
  const workers = (fails: string[]): void => {
    vi.stubGlobal('Worker', class {
      onmessage: ((e: { data: Answer }) => void) | null = null
      onerror: (() => void) | null = null
      postMessage({ name }: Order): void {
        queueMicrotask(() => {
          if (fails.includes(name)) this.onerror?.()
          else this.onmessage?.({ data: { name, painting: null as Painting | null } })
        })
      }

      terminate(): void { this.onmessage = null }
    })
  }

  it('gives every surface once, with workers', async () => {
    workers([])
    expect(await collect()).toEqual(['brick', 'carpet', 'wood'])
  })

  it('paints on the page what a broken worker leaves, and everything without workers', async () => {
    workers(['brick'])
    expect(await collect()).toEqual(['brick', 'carpet', 'wood'])
    vi.stubGlobal('Worker', undefined)
    expect(await collect()).toEqual(['brick', 'carpet', 'wood'])
  })

  it('stops when the page is gone', async () => {
    workers([])
    expect(await collect(() => true)).toEqual([])
  })
})
