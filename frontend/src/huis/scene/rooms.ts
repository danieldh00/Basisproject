import type { Camera, Scene, WebGLRenderer } from 'three'

import type { Device } from '../model/devices'
import type { RoomSource } from '../model/lifelike'
import type { DeviceNow } from '../model/live'
import type { HouseModel, Point2 } from '../model/schema'
import { Lifelike, type Above } from './lifelike'
import { takeOver, type TakenUniforms } from './taken'

interface Known {
  source: RoomSource
  room: Lifelike | null
  /** Something is wrong with it: the house keeps showing that room. */
  failed: boolean
}

/**
 * The lifelike rooms of the house (ADR 0095). They come one after the other, those of the open floor first. A small screen
 * only keeps the floor that is open, because each room takes tens of megabytes on the graphics card.
 */
export class Rooms {
  private known: Known[] | null = null
  private level: number | 'all' | null = null
  private devices: Device[] = []
  private now = new Map<string, DeviceNow>()
  private busy = false
  /** Rises when everything has to be built again. */
  private round = 0

  constructor(private readonly renderer: WebGLRenderer, private readonly scene: Scene, private readonly camera: Camera, private readonly model: HouseModel, private readonly taken: TakenUniforms, private readonly small: boolean, private readonly list: (small: boolean) => Promise<RoomSource[]>, private readonly changed: () => void) {}

  private get built(): Lifelike[] {
    return (this.known ?? []).flatMap(({ room }) => (room === null ? [] : [room]))
  }

  /** Fetches and builds what is wanted now. Called once the house itself is there, so it never holds up the first picture. */
  async load(): Promise<void> {
    if (this.busy) return
    this.busy = true
    const { round } = this
    try {
      this.known ??= (await this.list(this.small)).map((source) => ({ source, room: null, failed: false }))
      for (let next = this.next(); next !== undefined && this.round === round; next = this.next()) await this.build(next, round)
    } catch (e) {
      console.warn('Lifelike rooms left out:', e)
    } finally {
      this.busy = false
    }
    // Everything went while a room was being built: start again for what is asked now.
    if (this.round !== round && this.wanted) void this.load()
  }

  private wanted = true

  private next(): Known | undefined {
    const open = (k: Known): boolean => k.source.level === (typeof this.level === 'number' ? this.level : 0)
    const waiting = (this.known ?? []).filter((k) => k.room === null && !k.failed)
    return waiting.find(open) ?? (this.small ? undefined : waiting[0])
  }

  private async build(known: Known, round: number): Promise<void> {
    const gone = (): boolean => this.round !== round
    let room: Lifelike | null = null
    try {
      const files = await known.source.load()
      if (gone()) return
      room = await Lifelike.build(this.renderer, files, this.model, this.small, this.changed, gone)
      if (gone()) return
      if (room === null) {
        known.failed = true
        return
      }
      this.scene.add(room.group)
      await room.prepare(this.scene, this.camera)
      if (gone()) {
        room.dispose()
        return
      }
      known.room = room
      room.open(this.level)
      room.update(this.devices, this.now)
      this.changed()
    } catch (e) {
      room?.dispose()
      known.failed = true
      console.warn('Lifelike room left out:', e)
    }
  }

  open(level: number | 'all' | null): void {
    this.level = level
    for (const room of this.built) room.open(level)
    if (this.known !== null) void this.load()
  }

  update(devices: Device[], now: Map<string, DeviceNow>): void {
    this.devices = devices
    this.now = now
    for (const room of this.built) room.update(devices, now)
  }

  draws(device: Device): boolean {
    return this.built.some((room) => room.draws(device))
  }

  stands(level: number, middle: Point2): boolean {
    return this.built.some((room) => room.stands(level, middle))
  }

  /** Follows the viewer, the sky and the curtains; true while something moves. */
  step(seconds: number, jump: boolean, eye: { x: number; y: number; z: number }, above: Above, curtainsOpen: boolean): boolean {
    const moving = this.built.filter((room) => room.step(seconds, jump, eye, above, curtainsOpen)).length > 0
    if (moving) this.takeOver()
    if (this.small && typeof this.level === 'number') this.shed(this.level)
    return moving
  }

  private takeOver(): void {
    takeOver(this.taken, this.built.map((room) => ({ boxes: room.room.boxes, floor: room.floor, share: room.share })))
  }

  /** Makes room on a small screen: another floor is open now. */
  private shed(level: number): void {
    for (const known of this.known ?? []) {
      if (known.room === null || known.source.level === level || known.room.share > 0) continue
      known.room.dispose()
      known.room = null
    }
  }

  /** The memory of the graphics card is gone, and with it every picture; `load` builds them again. */
  drop(): void {
    this.round++
    for (const known of this.known ?? []) {
      known.room?.dispose()
      known.room = null
    }
    this.takeOver()
  }

  dispose(): void {
    this.wanted = false
    this.drop()
  }
}
