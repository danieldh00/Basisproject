import {
  DataTexture, Fog, LinearFilter, NeutralToneMapping, PCFShadowMap, RedFormat, Scene, SRGBColorSpace, WebGLRenderer, type BufferGeometry,
} from 'three'

import { keep, readKept } from '@/api/houseStore'

import { isOutdoors, type HouseDevices } from '../model/devices'
import { roomSize } from '../model/rooms'
import type { FurnishedRoom } from '../model/furniture'
import type { Layout } from '../model/layout'
import type { RoomSource } from '../model/lifelike'
import type { HouseModel, Point3 } from '../model/schema'
import { Around3D } from './around'
import { createBake, lightKey, type Bake } from './bake'
import { Cars } from './cars'
import { Clearing } from './clearing'
import { Contents } from './contents'
import { isBehind } from './devices'
import { Finish, LIVE } from './finish'
import { Firmament } from './firmament'
import { Glow } from './glow'
import { Hands } from './hands'
import { HouseBuilder } from './house'
import { Moving } from './moving'
import { seasonOf } from './plants'
import { Rain } from './rain'
import { REST_MS, seen, type Seen } from './rest'
import { Rooms } from './rooms'
import { Skin } from './skin'
import { Spots } from './spots'
import { nextGrain } from './taken'
import { OUTSIDE } from './surfaces'
import type { Editing, HouseNow, HouseSceneEvents, HouseView, Insets, Label } from './view'
import { Viewer } from './viewer'
import { Daylight } from './windows'

/** A drawn frame that takes longer than this makes turning jerky. */
const SLOW_MS = 24
/** While the house turns its picture may get this much smaller than the screen before that shows. */
const LEAST_SCALE = 0.5
/** How fast lit windows come back when the house closes, per second. */
const GLOW_PACE = 3.5
/** Shadows of moving walls on a phone: every so many frames. */
const SHADOW_FRAMES = 3
/** A floor waits at most this long for its lifelike rooms before it opens, in milliseconds. */
const ROOMS_WAIT = 4000
/** The programs of the see-through house are made this long after the first picture. */
const WARM_AFTER_MS = 1500
/** Running lights are smooth enough at this pace; it halves the work of a page that is open all day. */
const CALM_FRAME_MS = 1000 / 31
/** The first frame after a pause counts for this long, so nothing jumps ahead. */
const FIRST_FRAME = 1 / 60

/** WebGL that runs on the processor, as in a virtual machine or a browser without hardware acceleration. */
function isSoftware(gl: WebGLRenderingContext | WebGL2RenderingContext): boolean {
  const info = gl.getExtension('WEBGL_debug_renderer_info')
  const name: unknown = info === null ? '' : gl.getParameter(info.UNMASKED_RENDERER_WEBGL)
  return typeof name === 'string' && /swiftshader|llvmpipe|software|basic render/i.test(name)
}

/**
 * The live 3D house (ADR 0078). Plain Three.js, owned by one Vue component that only tells it what to show. It draws
 * a frame when something changed and is silent otherwise. Leaves, rain and running lights move only while the visitor is
 * busy with the house, and a moment after that (`rest.ts`).
 *
 * This class builds the scene and draws it. The camera is in `viewer.ts`, fingers and the mouse in `hands.ts`, the devices
 * and power streams in `contents.ts`, the materials in `skin.ts`, and what makes way for the view in `clearing.ts`.
 */
export class HouseScene {
  private readonly renderer: WebGLRenderer
  private readonly scene = new Scene()
  private readonly viewer: Viewer
  private readonly hands: Hands
  private readonly contents: Contents
  private readonly clearing: Clearing
  private readonly skin: Skin
  private readonly house: HouseBuilder
  private readonly firmament: Firmament
  private readonly rain: Rain
  private readonly cars: Cars
  private readonly glow: Glow
  private readonly spots: Spots
  private readonly daylight: Daylight
  private readonly finish: Finish | null
  private readonly atlas: number
  private readonly bakeGeometry: BufferGeometry
  private readonly stop = new AbortController()
  private now: HouseNow | null = null
  private ghost = { now: 0, goal: 0 }
  private bake: Bake | null = null
  /** Light worked out on an earlier visit. */
  private kept: DataTexture | null = null
  private frame = 0
  private last = 0
  private ready = false
  private haze = ''
  private disposed = false
  private lost = false
  private moving = false
  private shown = false
  private idle = false
  /** When the visitor last did something, and whether the drawing stopped since. */
  private touched = performance.now()
  private paused = true
  /** What of the live values is in the picture. */
  private seen: Seen = { house: '', lights: '' }
  private shadowsDue = true
  private slow = 0
  /** The kept picture is out of date. */
  private stale = true
  private readonly small: boolean
  /** Not on a computer that draws with its processor. */
  private readonly rooms: Rooms | null
  private readonly furniture: Moving
  private furnished: FurnishedRoom[] = []
  private layout: Layout = {}
  private frames = 0
  /** Counts what was asked to be shown; only the last one counts. */
  private asked = 0
  /** Pixels of the picture per pixel of the page, and the part of that while something moves. */
  private readonly ratio: number
  private scale = 1
  private glowing = 0

  constructor(private readonly canvas: HTMLCanvasElement, names: HTMLElement, private readonly model: HouseModel, private readonly events: HouseSceneEvents, private readonly calm: boolean, file: HouseDevices | null = null, lifelike: ((small: boolean) => Promise<RoomSource[]>) | null = null) {
    this.renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' })
    this.renderer.outputColorSpace = SRGBColorSpace
    this.renderer.toneMapping = NeutralToneMapping
    this.renderer.toneMappingExposure = 0.84
    this.renderer.shadowMap.enabled = true
    this.renderer.shadowMap.type = PCFShadowMap
    this.renderer.shadowMap.autoUpdate = false
    // A computer without a graphics card draws everything with its processor: then the plainest picture there is.
    const plain = isSoftware(this.renderer.getContext())
    const small = plain || Math.min(window.screen.width, window.screen.height) < 700
    this.small = small
    this.ratio = plain ? 0.5 : Math.min(window.devicePixelRatio, 2)
    this.scale = small && !plain ? 0.8 : 1
    this.renderer.setPixelRatio(this.ratio)
    const season = seasonOf(new Date())
    this.house = new HouseBuilder(model, small ? 0.5 : 1, season)
    const around = new Around3D(model, this.house.parts, plain ? 0.1 : small ? 0.45 : 1, season)
    const built = this.house.surfaces.build(Math.min(small ? 1024 : 2048, this.renderer.capabilities.maxTextureSize))
    this.atlas = built.atlas
    this.bakeGeometry = built.bake
    this.skin = new Skin(this.scene, this.house.parts, model.colours)
    this.skin.house(built.geometries)
    this.skin.around(around.surfaces.build(64).geometries)
    this.scene.fog = new Fog('#ffffff', 50, 120)
    this.firmament = new Firmament(this.renderer, this.scene, this.house.parts.weather, model, plain ? 1024 : small ? 2048 : 4096)
    this.rain = new Rain(small)
    this.glow = new Glow(model, this.house.parts.cut)
    this.cars = new Cars(model.outside.cars, -0.03)
    this.scene.add(this.cars.group)
    this.scene.add(this.rain.drops, this.rain.flakes, this.glow.group)
    const walls = model.levels.flatMap((l) => l.walls.filter((w) => w.outer).flatMap((w) => [w.from, w.to]))
    const [xs, ys] = [walls.map((q) => q[0]), walls.map((q) => q[1])]
    const span = (list: number[], or: [number, number]): [number, number] => (list.length === 0 ? or : [Math.min(...list), Math.max(...list)])
    const [wx, wy] = [span(xs, model.outside.ground.x), span(ys, model.outside.ground.y)]
    const top = model.roof?.ridge[1] ?? 6
    this.finish = plain ? null : new Finish(this.renderer, model.outside.ground.x, [-model.outside.ground.y[1], -model.outside.ground.y[0]], this.house.parts.cut)
    const along = ([a, b]: [number, number], steps: number): number[] => Array.from({ length: steps + 1 }, (_, i) => a + ((b - a) * i) / steps)
    const points = along(wx, 4).flatMap((x) => along(wy, 7).flatMap((y) => [1.2, top * 0.5].map((z): Point3 => [x, y, z])))
    this.rain.shelter(wx, [-wy[1], -wy[0]], top)
    this.spots = new Spots(model, this.house.parts.cut)
    this.daylight = new Daylight(model, this.house.parts.cut)
    this.viewer = new Viewer(canvas, model, {
      placed: (id) => this.contents.file?.devices.find((d) => d.id === id && d.placed)?.at,
      shown: (id) => this.contents.devices?.visible().find((d) => d.id === id)?.at,
    }, calm, () => {
      this.request()
    })
    this.rooms = lifelike === null || plain ? null : new Rooms(this.renderer, this.scene, this.viewer.camera, model, this.house.parts.cut, small, lifelike, () => {
      this.shadowsDue = true
      if (this.rooms !== null && this.rooms.furnished !== this.furnished) {
        this.furnished = this.rooms.furnished
        events.furnished(this.furnished)
        this.furniture.mark()
      }
      this.request()
    }, (object) => this.finish?.rehearse(object, this.scene, this.viewer.camera))
    this.contents = new Contents(this.scene, model, this.viewer, calm, this.house.parts.cut.uIndoors.value)
    this.furniture = new Moving(model, this.viewer, this.contents.handles, () => this.rooms)
    this.clearing = new Clearing(model, this.house, around, points, this.viewer, calm, (wall) => this.rooms?.stands(wall.level, wall.middle) ?? false)
    this.scene.add(this.spots.beams)
    for (const mesh of [this.rain.drops, this.rain.flakes]) mesh.layers.set(LIVE)
    this.viewer.camera.layers.enable(LIVE)
    this.hands = new Hands(canvas, names, model, this.viewer, this.contents, this.furniture, {
      tap: events.tap,
      moved: events.moved,
      drawn: () => {
        this.request()
      },
      shadows: () => {
        this.shadowsDue = true
      },
      undone: () => {
        this.arrange(this.layout)
        if (this.contents.file !== null) this.furnish(this.contents.file)
      },
    })
    if (file !== null) this.furnish(file)
    this.listen()
    this.viewer.jump()
    void this.prepare()
    this.rooms?.fetch()
  }

  /** New live values. Draws only when they change something that can be seen. */
  update(now: HouseNow): void {
    this.now = now
    this.contents.update(now)
    this.spots.update(this.contents.file, now.devices)
    this.glow.update(this.contents.file, now.devices)
    this.rooms?.update(this.contents.file?.devices ?? [], now.devices)
    const sky = this.firmament.aim(now.sky, performance.now() - this.touched > REST_MS)
    const cars = this.cars.update(now.home)
    if (cars) this.shadowsDue = true
    this.ghost.goal = now.ghost ? 1 : 0
    const before = this.seen
    this.seen = seen(now)
    if (sky || cars || this.seen.house !== before.house) this.request()
    else if (this.seen.lights !== before.lights) this.again()
  }

  /** Another list of devices, or other places for them. The house itself stays as it is. */
  furnish(file: HouseDevices): void {
    // A drop makes a new list; one from another screen waits until this finger lets go.
    this.hands.release()
    this.contents.furnish(file)
    this.open()
    this.shadowsDue = true
    if (this.now !== null) this.update(this.now)
    this.request()
  }

  /** Other places for the furniture of the lifelike rooms (ADR 0102). */
  arrange(layout: Layout): void {
    this.hands.release()
    this.layout = layout
    this.furniture.arrange(layout)
    this.shadowsDue = true
    this.request()
  }

  edit(editing: Editing): void {
    this.contents.edit(editing)
    this.furniture.edit(editing)
    this.shadowsDue = true
    this.request()
  }

  /** The direction in the house that lies nearest to right (`x`) and away (`y`) on the screen. */
  toward(x: number, y: number): [number, number] {
    return this.viewer.toward(x, y)
  }

  /** A device was tapped in the picture: from now on nothing moves until the visitor does. */
  stay(id: string): void {
    this.viewer.stay(id)
  }

  /** Rotates or zooms by a step, for the keyboard. */
  nudge(turnBy: number, tiltBy: number, zoomBy: number): void {
    this.viewer.nudge(turnBy, tiltBy, zoomBy)
  }

  /** Shows another level or room; the camera flies there. */
  show(view: HouseView, from?: 'front' | 'back'): void {
    const asked = ++this.asked
    const { shown } = this.viewer
    const next = view.cut == null ? view.level : 'all'
    const waits = this.ready && next !== null && next !== shown ? (this.rooms?.expect(next, ROOMS_WAIT) ?? null) : null
    if (waits === null) {
      this.events.waiting(false)
      this.turnTo(view, from)
      return
    }
    // The camera answers the tap at once; the house opens when its rooms are there.
    if (!this.calm) this.viewer.approach(view)
    this.events.waiting(true)
    void waits.then(() => {
      if (asked === this.asked) this.events.waiting(false)
      // Something else was asked for in the meantime.
      if (asked === this.asked && !this.disposed) this.turnTo(view, from)
    })
  }

  private turnTo(view: HouseView, from?: 'front' | 'back'): void {
    if (!this.viewer.show(view, from, this.calm || !this.ready)) return
    this.slice(view.cut ?? null)
    this.open()
  }

  /** The lights and what stands in the house follow the level that is open. */
  private open(): void {
    this.shadowsDue = true
    this.contents.open()
    this.spots.open(this.viewer.shown)
    this.daylight.open(this.viewer.shown)
    this.rooms?.open(this.viewer.shown)
    this.furniture.mark()
  }

  /** Takes the side of the house away, up to the inside of the outer wall. */
  private slice(side: -1 | 1 | null): void {
    const { uCut } = this.house.parts.cut
    if (uCut.value.x === (side ?? 0)) return
    const xs = this.model.levels.flatMap((l) => l.rooms.flatMap((r) => r.outline.map((p) => p[0])))
    uCut.value.set(side ?? 0, side === 1 ? Math.min(...xs.filter((x) => x > Math.max(...xs) - 0.15)) - 0.023 : Math.max(...xs.filter((x) => x < Math.min(...xs) + 0.15)) + 0.023)
    this.shadowsDue = true
  }

  /** The house as it is now, to show at once the next time. */
  picture(): Promise<Blob | null> {
    if (!this.shown || this.lost || this.disposed) return Promise.resolve(null)
    this.draw(false)
    this.stale = true
    this.request()
    return new Promise((resolve) => {
      this.canvas.toBlob(resolve, 'image/jpeg', 0.84)
    })
  }

  resize(width: number, height: number, insets: Insets): void {
    if (width < 1 || height < 1) return
    // Another size empties the canvas, so that only happens when it is needed, and with a new picture right after it.
    const other = width !== this.viewer.width || height !== this.viewer.height
    if (other) this.renderer.setSize(width, height, false)
    this.viewer.resize(width, height, insets)
    this.contents.resize()
    if (other && this.shown && !this.lost) this.draw(false)
  }

  dispose(): void {
    this.disposed = true
    cancelAnimationFrame(this.frame)
    this.stop.abort()
    this.hands.dispose()
    this.viewer.controls.dispose()
    this.bake?.dispose()
    this.kept?.dispose()
    this.firmament.dispose()
    this.rain.dispose()
    this.glow.dispose()
    this.spots.dispose()
    this.contents.dispose()
    this.bakeGeometry.dispose()
    this.skin.dispose()
    this.finish?.dispose()
    this.rooms?.dispose()
    this.cars.dispose()
    this.renderer.dispose()
    this.renderer.forceContextLoss()
  }

  /** The windows light up again while the house closes; when it opens they are out at once. True while that changes. */
  private kindle(seconds: number, goal: number): boolean {
    const now = this.glowing
    this.glowing = goal <= now || this.calm || !this.shown || goal - now < 0.01 ? goal : now + (goal - now) * (1 - Math.exp(-seconds * GLOW_PACE))
    this.glow.night(this.glowing, this.now?.open ?? true)
    return this.glowing !== goal
  }

  /** Moves between a solid and a see-through house; false once it stands still. */
  private haunt(seconds: number, jump: boolean): boolean {
    const { now, goal } = this.ghost
    if (now === goal) return false
    this.ghost.now = jump || Math.abs(goal - now) < 0.01 ? goal : now + (goal - now) * (1 - Math.exp(-seconds * 7))
    this.skin.fade(this.ghost.now)
    return true
  }

  /** Draws the materials and works out the soft light, in small pieces so the page keeps responding. */
  private async prepare(): Promise<void> {
    // The three long jobs wait for nothing of each other: workers paint, the graphics card builds its programs in the
    // background, and the light is read back or worked out here.
    const painted = this.skin.draw(Math.min(8, this.renderer.capabilities.getMaxAnisotropy()), () => this.disposed, (texture) => {
      if (!this.isGone()) this.renderer.initTexture(texture)
    })
    const lit = this.bakeLight()
    this.clearing.aim(true, this.last, this.now?.open ?? true)
    this.firmament.step(0, true, this.viewer.view.level !== null)
    const [{ rest }] = await Promise.all([painted, lit, this.renderer.compileAsync(this.scene, this.viewer.camera)])
    if (this.isGone()) return
    this.ready = true
    this.request()
    await rest
    if (!this.isGone()) this.request()
  }

  private isGone(): boolean {
    return this.disposed || this.lost
  }

  private async bakeLight(): Promise<void> {
    this.firmament.reset()
    this.bake?.dispose()
    this.bake = null
    // Of the shapes themselves: a new version of the page keeps the light as long as it builds the same house.
    const key = await lightKey(this.bakeGeometry, this.atlas)
    const kept = key === null ? null : await readKept('light', key)
    if (this.isGone()) return
    if (kept?.length === this.atlas * this.atlas) {
      this.kept?.dispose()
      const light = new DataTexture(kept, this.atlas, this.atlas, RedFormat)
      light.magFilter = light.minFilter = LinearFilter
      light.needsUpdate = true
      this.kept = light
      this.skin.shade(light)
      return
    }
    this.bake = createBake(this.renderer, this.bakeGeometry, this.atlas, [...this.model.levels.map((_, i) => i), OUTSIDE])
    while (!this.isGone() && this.bake.step(12)) await new Promise((resolve) => setTimeout(resolve))
    if (this.isGone()) return
    this.skin.shade(this.bake.texture)
    if (key !== null) void this.bake.read().then((light) => keep('light', key, light.buffer)).catch(() => undefined)
  }

  private listen(): void {
    const { canvas } = this
    const { signal } = this.stop
    const lost = (e: Event): void => {
      e.preventDefault()
      this.lost = true
      this.ready = false
      // The pictures of the rooms are gone with the graphics card's memory: they are built again from their files.
      this.rooms?.drop()
      this.events.lost(true)
    }
    const restored = (): void => {
      this.lost = false
      this.events.lost(false)
      void this.bakeLight().then(() => {
        if (this.isGone()) return
        this.ready = true
        this.renderer.shadowMap.needsUpdate = true
        this.request()
        this.events.ready()
        void this.rooms?.load()
      })
    }
    const visible = (): void => {
      if (document.visibilityState !== 'visible') return
      this.touched = performance.now()
      this.request()
    }
    // Anywhere on the page: who uses a panel looks at the house too. The kept picture is still good.
    const wake = (): void => {
      this.touched = performance.now()
      if (this.paused) this.again()
    }
    for (const type of ['pointerdown', 'wheel', 'keydown']) window.addEventListener(type, wake, { signal, passive: true, capture: true })
    canvas.addEventListener('webglcontextlost', lost, { signal })
    canvas.addEventListener('webglcontextrestored', restored, { signal })
    document.addEventListener('visibilitychange', visible, { signal })
  }

  /** Something changed: draw again. */
  private request(): void {
    this.stale = true
    this.again()
  }

  private again(): void {
    if (this.frame !== 0 || this.disposed) return
    this.frame = requestAnimationFrame(() => {
      this.frame = 0
      this.tick()
    })
  }

  /** Whether something in the picture runs by itself, while the camera and the house stand still. */
  private alive(now: number, resting: boolean): boolean {
    const pulsing = this.contents.devices?.advance(now / 1000, resting) ?? false
    return !this.calm && !resting && (pulsing || (this.contents.streams?.running ?? false) || this.firmament.moves(!this.small))
  }

  private tick(): void {
    if (!this.ready || this.lost || document.visibilityState !== 'visible') return
    const now = performance.now()
    const { camera, controls, shown } = this.viewer
    const { streams } = this.contents
    if (this.viewer.turned) this.idle = false
    // Only the running lights ask for this frame: skip every other one.
    if (this.idle && now - this.last < CALM_FRAME_MS - 4) {
      this.again()
      return
    }
    const seconds = this.paused ? FIRST_FRAME : Math.min(0.1, (now - this.last) / 1000)
    let busy = this.haunt(seconds, this.calm)
    if (this.viewer.fly(now)) {
      busy = true
      this.touched = now
    } else {
      this.viewer.roam(seconds)
      if (this.clearing.rise()) busy = true
      camera.lookAt(controls.target)
    }
    if (this.rooms?.step(seconds, this.calm, camera.position, { ...this.firmament.sun, clouds: Math.max(this.firmament.air.clouds, this.firmament.air.fog), sunlight: this.firmament.sunlight }, this.now?.open ?? true) === true) {
      busy = true
      this.contents.devices?.leave((device) => this.rooms?.draws(device) ?? false)
    }
    if (this.clearing.aim(false, this.last, this.now?.open ?? true)) busy = true
    const { turned } = this.viewer
    this.viewer.turned = false
    if (turned || !this.shown) this.touched = now
    const resting = now - this.touched > REST_MS
    const sky = this.firmament.step(seconds, this.calm || !this.shown, shown !== null)
    if (this.firmament.haze !== this.haze) {
      this.haze = this.firmament.haze
      this.events.haze(this.haze)
    }
    this.firmament.follow(camera, controls.target)
    // Around an open floor the evening stays dark, so the floor itself stands out.
    this.house.parts.cut.uOpen.value = shown === null ? 0 : this.firmament.night
    this.spots.night(this.firmament.night)
    this.skin.night(this.firmament.night)
    this.daylight.shine(this.firmament.skylight, 1 - this.firmament.night, shown !== null)
    if (this.kindle(seconds, shown === null ? this.firmament.night : 0)) busy = true
    this.rain.update(this.firmament.air, this.firmament.wind, 1 - 0.72 * this.firmament.night, this.house.parts.weather.uTime.value, this.calm ? 0 : seconds, controls.target, camera, this.renderer.domElement.height)
    // The shadows draw the whole house again from the sun, and cost more than the picture itself. So only when something
    // that throws one changed, and not because the camera flies.
    this.frames++
    if (this.firmament.shifted || this.house.parts.cast || this.rooms?.thrown === true) this.shadowsDue = true
    if (this.shadowsDue && (!(busy || sky) || !this.small || this.frames % SHADOW_FRAMES === 0)) {
      this.renderer.shadowMap.needsUpdate = true
      this.shadowsDue = false
    }
    if (!this.calm && !resting) streams?.advance(seconds)
    const alive = this.alive(now, resting)
    this.contents.fit(camera)
    // The streams come once the house itself is drawn, never on their own.
    if (streams !== null) streams.group.visible = this.shown
    // Nobody turns the house and no leaf moves: it is drawn once, and then only the running lights.
    const rests = this.finish !== null && !busy && !sky && !turned && (this.small || resting || !this.firmament.moves(true))
    const still = !busy && !sky && !turned
    if (!rests || this.stale) {
      this.draw(!still, !rests)
      this.labels()
    } else this.finish.show(this.scene, camera)
    this.stale = !rests
    if (!this.shown) {
      if (streams !== null) streams.group.visible = true
      this.request()
      this.events.ready()
      void this.rooms?.load()
      void this.warm()
    }
    this.pace(now, busy || turned)
    this.moving = busy || turned
    this.shown = true
    this.last = now
    // A turn of the camera comes in as an event and draws at full pace.
    this.idle = !busy && !sky && !turned && alive
    this.paused = !(busy || sky || turned || alive)
    if (!this.paused) this.again()
  }

  /** What a first tap on another view needs, made ready while nobody waits for it. */
  private async warm(): Promise<void> {
    const { finish } = this
    if (finish === null) return
    await new Promise((resolve) => setTimeout(resolve, WARM_AFTER_MS))
    await this.skin.warm((mesh) => { finish.rehearse(mesh, this.scene, this.viewer.camera) }, () => this.isGone() || this.ghost.now !== this.ghost.goal || this.ghost.now > 0)
  }

  /** The whole picture. `quick`: it is gone again in the next frame; `once`: something in it keeps moving. */
  private draw(quick: boolean, once = quick): void {
    if (quick) nextGrain()
    if (this.finish === null) {
      this.renderer.render(this.scene, this.viewer.camera)
      return
    }
    this.finish.take(this.scene, this.viewer.camera, { night: this.firmament.night, open: this.viewer.shown !== null, solid: 1 - this.ghost.now }, quick, quick ? this.scale : 1, once)
    this.finish.show(this.scene, this.viewer.camera, true)
  }

  /** Lowers the resolution while something moves when the device cannot keep up; a picture that stands still is always sharp. */
  private pace(now: number, busy: boolean): void {
    const took = now - this.last
    if (!busy || !this.moving || took > 250) return
    this.slow = took > SLOW_MS ? this.slow + 1 : Math.max(0, this.slow - 1)
    if (this.slow < 8 || this.scale <= LEAST_SCALE) return
    this.slow = 0
    this.scale = Math.max(LEAST_SCALE, this.scale * 0.85)
  }

  private labels(): void {
    const level = this.viewer.level
    const labels: Label[] = []
    for (const room of level?.rooms ?? []) {
      const { centre } = roomSize(room)
      labels.push({ id: `room:${room.id}`, ...this.viewer.onScreen([centre[0], centre[1], (level?.floor ?? 0) + 0.1]) })
    }
    const { x: side, y: at } = this.house.parts.cut.uCut.value
    // Of the cut house only the rooms at the cut have their name.
    if (side !== 0) for (const l of this.model.levels) {
      for (const room of l.rooms) {
        if (!room.outline.some(([x]) => Math.abs(x - at) < 0.4)) continue
        labels.push({ id: `room:${room.id}`, ...this.viewer.onScreen([at, roomSize(room).centre[1], l.floor + 1.9]) })
      }
    }
    const { x, y, z } = this.viewer.camera.position
    for (const d of this.contents.devices?.visible() ?? []) {
      const spot = this.viewer.onScreen(d.at)
      labels.push({ id: `device:${d.id}`, ...spot, visible: spot.visible && !(isOutdoors(d.device) && isBehind(d.device, [x, -z, y])) })
    }
    for (const s of this.contents.streams?.visible() ?? []) {
      // Somewhere along the line where it can be seen, first at the end that is far from the crowded meter cupboard.
      const first = s.id === 'unmeasured' ? 1 : s.id === 'solar' || s.id === 'grid' ? 0.12 : 0.5
      const spots = [first, 0.5, 0.35, 0.65, 0.2, 0.8].map((k) => this.viewer.onScreen(s.points[Math.floor(k * (s.points.length - 1))] ?? [0, 0, 0]))
      const spot = spots.find((q) => q.visible) ?? spots[0]
      if (spot !== undefined) labels.push({ id: `stream:${s.id}`, ...spot })
    }
    this.events.labels(labels)
  }
}
