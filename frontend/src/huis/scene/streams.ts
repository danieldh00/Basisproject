import { Group, Vector2 } from 'three'

import { smoothPath, strength, type Route } from '../model/routes'
import type { Point3 } from '../model/schema'
import { Ribbon, type RibbonClock } from './ribbon'

/** What one stream should show now; the page works this out from the live values. */
export interface StreamNow {
  /** Watts. For the grid negative when feeding back: then the lights run to the street. */
  power: number
  /** 1 in the energy view, less in the normal view. */
  opacity: number
}

const colours: Record<Route['kind'], string> = { grid: '#2f86ee', solar: '#f0a010', device: '#54483c', unmeasured: '#948b80' }

/** All power streams. A stream without power is not drawn at all. */
export class Streams {
  readonly group = new Group()
  private readonly clock: RibbonClock = { uTime: { value: 0 }, uScreen: { value: new Vector2(1, 1) }, uBetween: { value: new Vector2(-100, 100) } }
  private readonly ribbons = new Map<string, Ribbon>()
  private readonly now = new Map<string, StreamNow>()
  /** With an open floor the roof is gone, and so is the line over it. */
  private roof = true

  constructor(routes: Route[]) {
    for (const route of routes) {
      const ribbon = new Ribbon(smoothPath(route.points), colours[route.kind], this.clock)
      ribbon.set(1, 0, 0)
      this.ribbons.set(route.id, ribbon)
      this.group.add(ribbon.mesh)
    }
  }

  update(streams: Map<string, StreamNow>): void {
    this.now.clear()
    for (const [id, ribbon] of this.ribbons) {
      const stream = streams.get(id === 'roof' ? 'solar' : id)
      if (stream === undefined || (id === 'roof' && !this.roof) || Math.abs(stream.power) < 1) {
        ribbon.set(1, 0, 0)
        continue
      }
      if (id !== 'roof') this.now.set(id, stream)
      const t = strength(stream.power)
      ribbon.set(1.1 + 2.5 * t, Math.sign(stream.power) * (0.12 + 1.15 * t * t), stream.opacity)
    }
  }

  /** Whether any light is running, so the picture has to keep moving. */
  get running(): boolean {
    return this.now.size > 0
  }

  advance(seconds: number): void {
    // Back to zero now and then: a large number makes the lights stutter on a phone.
    this.clock.uTime.value = (this.clock.uTime.value + seconds) % 6200
  }

  resize(width: number, height: number): void {
    this.clock.uScreen.value.set(width, height)
  }

  /** In the energy view the lines shine through everything; otherwise the house hides them. */
  through(on: boolean): void {
    for (const ribbon of this.ribbons.values()) ribbon.mesh.material.depthTest = !on
  }

  /** Null for the closed house. */
  between(range: [number, number] | null): void {
    this.roof = range === null
    const [low, high] = range ?? [-100, 100]
    this.clock.uBetween.value.set(low, high)
  }

  /** Points of the visible streams, for labels and taps. */
  visible(): { id: string; points: Point3[] }[] {
    const { x: low, y: high } = this.clock.uBetween.value
    return [...this.now.keys()]
      .map((id) => ({ id, points: [...(id === 'solar' && this.roof ? (this.ribbons.get('roof')?.points ?? []) : []), ...(this.ribbons.get(id)?.points ?? [])].filter((p) => p[2] >= low && p[2] <= high) }))
      .filter((s) => s.points.length > 0)
  }

  dispose(): void {
    for (const ribbon of this.ribbons.values()) ribbon.dispose()
  }
}
