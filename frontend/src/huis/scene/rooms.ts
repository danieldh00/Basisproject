import type { Camera, IUniform, Object3D, Scene, Vector2, WebGLRenderer } from 'three'

import type { Device } from '../model/devices'
import type { FurnishedRoom, Pose } from '../model/furniture'
import type { Layout } from '../model/layout'
import type { Files, RoomSource } from '../model/lifelike'
import type { DeviceNow } from '../model/live'
import type { HouseModel, Point2 } from '../model/schema'
import { Lifelike, type Above } from './lifelike'
import { takeOver, type TakenUniforms } from './taken'

interface Known {
  source: RoomSource
  /** Its files, once they are on their way. */
  files: Promise<Files> | null
  room: Lifelike | null
  /** Something is wrong with it: the house keeps showing that room. */
  failed: boolean
}

/**
 * The lifelike rooms of the house (ADR 0095). They come one after the other, those of the open floor first. Each takes
 * tens of megabytes on the graphics card: a small screen that ran out of it once only keeps the floor that is open.
 */
export class Rooms {
  private known: Known[] | null = null
  private asked: Promise<Known[]> | null = null
  private level: number | 'all' | null = null
  private devices: Device[] = []
  private now = new Map<string, DeviceNow>()
  private layout: Layout = {}
  private busy = false
  /** Rises when everything has to be built again. */
  private round = 0
  /** The graphics card of this phone could not hold every floor. */
  private lean = false
  /** The floor that opens as soon as its rooms are there. */
  private awaited: { level: number | 'all'; done: () => void } | null = null

  constructor(private readonly renderer: WebGLRenderer, private readonly scene: Scene, private readonly camera: Camera, private readonly model: HouseModel, private readonly taken: TakenUniforms & { uCut: IUniform<Vector2> }, private readonly small: boolean, private readonly list: (small: boolean) => Promise<RoomSource[]>, private readonly changed: () => void, private readonly rehearse: (object: Object3D) => void = () => undefined) {}

  private get built(): Lifelike[] {
    return (this.known ?? []).flatMap(({ room }) => (room === null ? [] : [room]))
  }

  /** Asks for the files while the house itself is still being made, those of the open floor first, so the rooms are there sooner. */
  fetch(): void {
    void this.sources().then(async (known) => {
      const open = (k: Known): boolean => k.source.level === this.first
      await Promise.allSettled(known.filter(open).map((k) => this.filesOf(k)))
      for (const k of known) if (k.room === null && !k.failed && this.wanted && !this.lean) await this.filesOf(k).catch(() => undefined)
    }, () => undefined)
  }

  private sources(): Promise<Known[]> {
    this.asked ??= this.list(this.small).then((list) => (this.known = list.map((source) => ({ source, files: null, room: null, failed: false }))))
    // Without contact it is asked again the next time.
    this.asked.catch(() => { this.asked = null })
    return this.asked
  }

  private filesOf(known: Known): Promise<Files> {
    known.files ??= known.source.load()
    return known.files
  }

  /** Fetches and builds what is wanted now. Called once the house itself is there, so it never holds up the first picture. */
  async load(): Promise<void> {
    if (this.busy) return
    this.busy = true
    const { round } = this
    try {
      await this.sources()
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

  /** The floor whose rooms come first. */
  private get first(): number {
    const level = this.awaited?.level ?? this.level
    return typeof level === 'number' ? level : 0
  }

  private next(besides?: Known): Known | undefined {
    const { first } = this
    const open = (k: Known): boolean => k.source.level === first
    const waiting = (this.known ?? []).filter((k) => k.room === null && !k.failed && k !== besides)
    return waiting.find(open) ?? (this.lean ? undefined : waiting[0])
  }

  private async build(known: Known, round: number): Promise<void> {
    const gone = (): boolean => this.round !== round
    let room: Lifelike | null = null
    try {
      const files = await this.filesOf(known)
      // Built once: the memory is needed for something else.
      known.files = null
      // The next one comes in while this one is being built.
      const after = this.next(known)
      if (after !== undefined) void this.filesOf(after).catch(() => undefined)
      if (gone()) return
      room = await Lifelike.build(this.renderer, files, this.model, this.small, this.changed, gone, this.taken.uCut)
      if (gone()) return
      if (room === null) {
        known.failed = true
        return
      }
      this.scene.add(room.group)
      await room.prepare(this.scene, this.camera, this.rehearse)
      if (gone()) {
        room.dispose()
        return
      }
      known.room = room
      room.open(this.level)
      room.awaited = this.awaits(room.room.level)
      room.update(this.devices, this.now)
      room.arrange(this.layout)
      const furnished = room.furnished(this.model.levels[room.room.level]?.id ?? '')
      // A room that went to make place on a small screen keeps its furniture in the list.
      if (furnished !== null) this.furnished = [...this.furnished.filter((f) => f.level !== furnished.level || f.name !== furnished.name), furnished]
      this.changed()
    } catch (e) {
      room?.dispose()
      known.failed = true
      console.warn('Lifelike room left out:', e)
    }
  }

  /**
   * Makes the rooms of a floor ready before it opens, so the house does not show its own version first. Done at once when
   * there are none, and after `most` milliseconds in any case.
   */
  expect(level: number | 'all', most: number): Promise<void> | null {
    this.settle()
    if (this.known?.some((k) => (level === 'all' || k.source.level === level) && !k.failed) !== true) return null
    return new Promise((resolve) => {
      const timer = setTimeout(() => { this.settle() }, most)
      this.awaited = { level, done: () => { clearTimeout(timer); resolve() } }
      for (const room of this.built) room.awaited = this.awaits(room.room.level)
      void this.load()
      this.changed()
    })
  }

  private awaits(level: number): boolean {
    return this.awaited !== null && (this.awaited.level === 'all' || this.awaited.level === level)
  }

  /** Whether `expect` still waits. */
  get waiting(): boolean {
    return this.awaited !== null
  }

  /** Nobody waits any more. */
  private settle(): void {
    const { awaited } = this
    this.awaited = null
    for (const room of this.built) room.awaited = false
    awaited?.done()
  }

  private get complete(): boolean {
    return (this.known ?? []).every(({ source, room, failed }) => !this.awaits(source.level) || failed || room?.fresh === true)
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

  /** The rooms with furniture that can be moved, as far as they were built. Another list each time that changes. */
  furnished: FurnishedRoom[] = []

  /** Other places for the furniture (ADR 0102). */
  arrange(layout: Layout): void {
    this.layout = layout
    for (const room of this.built) room.arrange(layout)
  }

  /** Furniture under a finger, by the id of the piece. */
  hold(level: string, poses: Map<string, Pose>): void {
    for (const room of this.built) if (this.model.levels[room.room.level]?.id === level) room.hold(poses)
  }

  draws(device: Device): boolean {
    return this.built.some((room) => room.draws(device))
  }

  stands(level: number, middle: Point2): boolean {
    return this.built.some((room) => room.stands(level, middle))
  }

  /** Whether the last `step` changed a shadow. */
  get thrown(): boolean {
    return this.built.some((room) => room.thrown)
  }

  /** Follows the viewer, the sky and the curtains; true while something moves. */
  step(seconds: number, jump: boolean, eye: { x: number; y: number; z: number }, above: Above, curtainsOpen: boolean): boolean {
    const moving = this.built.filter((room) => room.step(seconds, jump, eye, above, curtainsOpen)).length > 0
    if (moving) this.takeOver()
    if (this.awaited !== null && this.complete) this.settle()
    if (this.lean && typeof this.level === 'number') this.shed(this.level)
    return moving
  }

  private takeOver(): void {
    takeOver(this.taken, this.built.map((room) => ({ boxes: room.boxes, floor: room.floor, share: room.taken })))
  }

  /** Makes room on a small screen: another floor is open now. */
  private shed(level: number): void {
    for (const known of this.known ?? []) {
      if (known.room === null || known.source.level === level || this.awaits(known.source.level) || known.room.share > 0) continue
      known.room.dispose()
      known.room = null
    }
  }

  /** The memory of the graphics card is gone, and with it every picture; `load` builds them again. */
  drop(): void {
    this.round++
    this.lean = this.small
    this.settle()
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
