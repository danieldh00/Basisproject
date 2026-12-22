import {
  NeutralToneMapping, BackSide, DoubleSide, Fog, Mesh, MeshDepthMaterial, MeshStandardMaterial, PCFShadowMap, PerspectiveCamera, Plane, Raycaster, Scene,
  Spherical, SRGBColorSpace, Vector2, Vector3, WebGLRenderer, type BufferGeometry,
} from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'

import type { Sky } from '../model/air'
import { contains, roomSize } from '../model/rooms'
import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { snap } from '../model/arrange'
import { corners, routes, type Route } from '../model/routes'
import type { HouseModel, MaterialName, Point3, Room } from '../model/schema'
import { Around3D, type Aside } from './around'
import { createBake, type Bake } from './bake'
import { Devices, toScene } from './devices'
import { Glow } from './glow'
import { Handles, type Handle } from './handles'
import { HouseBuilder, type WallPart } from './house'
import { Firmament } from './firmament'
import { Rain } from './rain'
import { Spots } from './spots'
import { Streams, type StreamNow } from './streams'
import { OUTSIDE } from './surfaces'
import type { Surface } from './parts'
import { defaultColours, drawSurface } from './textures'

/**
 * The live 3D house (ADR 0078). Plain Three.js, owned by one Vue component that only tells it what to show. It draws
 * a frame when something changed and is silent otherwise.
 */
export interface HouseView {
  /** Index of the open level, or null for the whole house from outside. */
  level: number | null
  /** Room the camera is at, by id. */
  room: string | null
}
/** Everything live in the scene, worked out by the page. */
export interface HouseNow {
  devices: Map<string, DeviceNow>
  rooms: Map<string, { temperature: number | null; motion: boolean }>
  streams: Map<string, StreamNow>
  tint: boolean
  /** Energy view: the house becomes see-through. */
  ghost: boolean
  /** Sun, moon and weather of the moment that is shown. */
  sky: Sky
}
export interface Label {
  id: string
  x: number
  y: number
  visible: boolean
}
/** Space the page needs for its own panels, in CSS pixels. */
export interface Insets {
  top: number
  right: number
  bottom: number
  left: number
}
export type Move =
  | { kind: 'device'; id: string; at: Point3; turn: number }
  | { kind: 'route'; id: string; points: Point3[] }
  /** Where "Niet gemeten" ends. */
  | { kind: 'end'; at: Point3 }
/** The edit mode: which device or stream can be dragged now. */
export interface Editing { on: boolean; device: string | null; stream: string | null }
interface Grip { plane: Plane; offset: Vector3; pointer: number; move: (at: Point3) => void; drop: () => void }
export interface HouseSceneEvents {
  ready: () => void
  /** The colour of the horizon, whenever it changes. */
  haze: (colour: string) => void
  /** Where rooms, devices and streams are on the screen; ids look like `room:hal`, `device:lamp` or `stream:solar`. */
  labels: (labels: Label[]) => void
  /** What was tapped, with the same kind of id; null for nothing. */
  tap: (id: string | null) => void
  /** A device or a corner of a stream was dropped somewhere else in the edit mode. */
  moved: (move: Move) => void
  /** The browser dropped the 3D context (true), or gave it back (false). */
  lost: (lost: boolean) => void
}

const LOW_WALL = 0.28
const INNER_WALL = 1.15
const VIEW_ANGLE = 32
/** Running lights are smooth enough at this pace; it halves the work of a page that is open all day. */
const CALM_FRAME_MS = 1000 / 31
const NEAR_DEVICE = 28
const NEAR_STREAM = 14
const roughness: Partial<Record<MaterialName, number>> = {
  brick: 0.9, plaster: 0.95, white: 0.45, dark: 0.5, trim: 0.45, glass: 0.06, frosted: 0.5, planks: 0.5, carpet: 1, fabric: 0.95, tiles: 0.4, pavers: 0.9, corrugated: 0.7,
  'far-glass': 0.12, 'far-brick': 0.95, 'far-roof': 0.85, asphalt: 0.95, metal: 0.35, solar: 0.22, wood: 0.6, leather: 0.45, rug: 0.95, paint: 0.8, 'paint-low': 0.8, cabinet: 0.55, worktop: 0.25, leaves: 0.75, blossom: 0.8,
}
const metalness: Partial<Record<MaterialName, number>> = { metal: 0.8, corrugated: 0.15, solar: 0 }

const ease = (t: number): number => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2)
/** Shortest way round. */
const turn = (from: number, to: number): number => from + (((((to - from) % (Math.PI * 2)) + Math.PI * 3) % (Math.PI * 2)) - Math.PI)

/** WebGL that runs on the processor, as in a virtual machine or a browser without hardware acceleration. */
function isSoftware(gl: WebGLRenderingContext | WebGL2RenderingContext): boolean {
  const info = gl.getExtension('WEBGL_debug_renderer_info')
  const name: unknown = info === null ? '' : gl.getParameter(info.UNMASKED_RENDERER_WEBGL)
  return typeof name === 'string' && /swiftshader|llvmpipe|software|basic render/i.test(name)
}

export class HouseScene {
  private readonly renderer: WebGLRenderer
  private readonly scene = new Scene()
  private readonly camera = new PerspectiveCamera(VIEW_ANGLE, 1, 0.4, 420)
  private readonly controls: OrbitControls
  private readonly house: HouseBuilder
  private readonly materials = new Map<MaterialName, MeshStandardMaterial>()
  private readonly geometries: BufferGeometry[] = []
  private readonly around: Around3D
  /** The same materials for what is around the plot, which has no baked light. */
  private readonly outer = new Map<MaterialName, MeshStandardMaterial>()
  private readonly firmament: Firmament
  private readonly rain: Rain
  private readonly glow: Glow
  /** Corners of the house that nothing around it may hide. */
  private readonly outline: Point3[]
  /** The same, but closer together: a narrow tree in front of the house is in the way too. */
  private readonly walls: Point3[]
  private readonly atlas: number
  private readonly bakeGeometry: BufferGeometry
  private readonly cleanup: (() => void)[] = []
  private devices: Devices | null = null
  private streams: Streams | null = null
  private readonly spots: Spots
  private file: HouseDevices | null = null
  private routes: Route[] = []
  private readonly handles = new Handles()
  private editing: Editing = { on: false, device: null, stream: null }
  private grip: Grip | null = null
  private now: HouseNow | null = null
  private readonly shells: Mesh[] = []
  private ghost = { now: 0, goal: 0 }
  private bake: Bake | null = null
  private view: HouseView = { level: null, room: null }
  private insets: Insets = { top: 0, right: 0, bottom: 0, left: 0 }
  private flight: { from: { target: Vector3; at: Spherical }; to: { target: Vector3; at: Spherical }; start: number; length: number } | null = null
  private frame = 0
  private last = 0
  private ready = false
  private haze = ''
  private disposed = false
  private lost = false
  private moving = false
  private shown = false
  private idle = false
  private shadowsDue = true
  private slow = 0
  private ratio: number
  private width = 1
  private height = 1

  constructor(private readonly canvas: HTMLCanvasElement, private readonly model: HouseModel, private readonly events: HouseSceneEvents, private readonly calm: boolean, file: HouseDevices | null = null) {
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
    this.ratio = plain ? 0.5 : Math.min(window.devicePixelRatio, 2)
    this.house = new HouseBuilder(model, small ? 0.5 : 1)
    this.around = new Around3D(model, this.house.parts, plain ? 0.1 : small ? 0.45 : 1)
    const built = this.house.surfaces.build(Math.min(small ? 1024 : 2048, this.renderer.capabilities.maxTextureSize))
    this.atlas = built.atlas
    this.bakeGeometry = built.bake
    this.geometries.push(built.bake)

    for (const [name, geometry] of built.geometries) {
      this.solid(geometry, this.material(name), name)
      if (name !== 'glass') this.shell(geometry, name)
    }
    for (const [name, geometry] of this.around.surfaces.build(64).geometries) this.solid(geometry, this.material(name, this.outer), name)
    this.scene.fog = new Fog('#ffffff', 50, 120)
    this.firmament = new Firmament(this.renderer, this.scene, this.house.parts.weather, model, plain ? 1024 : small ? 2048 : 4096)
    this.rain = new Rain(small)
    this.glow = new Glow(model)
    this.scene.add(this.rain.drops, this.rain.flakes, this.glow.group)
    const walls = model.levels.flatMap((l) => l.walls.filter((w) => w.outer).flatMap((w) => [w.from, w.to]))
    const [xs, ys] = [walls.map((q) => q[0]), walls.map((q) => q[1])]
    const span = (list: number[], or: [number, number]): [number, number] => (list.length === 0 ? or : [Math.min(...list), Math.max(...list)])
    const [wx, wy] = [span(xs, model.outside.ground.x), span(ys, model.outside.ground.y)]
    const top = model.roof?.ridge[1] ?? 6
    this.outline = [...wx.flatMap((x) => wy.map((y): Point3 => [x, y, 1.2])), [(wx[0] + wx[1]) / 2, (wy[0] + wy[1]) / 2, top * 0.7]]
    const along = ([a, b]: [number, number], steps: number): number[] => Array.from({ length: steps + 1 }, (_, i) => a + ((b - a) * i) / steps)
    this.walls = along(wx, 4).flatMap((x) => along(wy, 7).flatMap((y) => [1.2, top * 0.5].map((z): Point3 => [x, y, z])))
    this.rain.shelter(wx, [-wy[1], -wy[0]], top)
    this.spots = new Spots(model)
    this.scene.add(this.handles.group, this.spots.group)
    if (file !== null) this.furnish(file)

    this.controls = new OrbitControls(this.camera, canvas)
    this.controls.enableDamping = !calm
    this.controls.dampingFactor = 0.09
    this.controls.rotateSpeed = 0.75
    this.controls.zoomToCursor = false
    this.controls.minPolarAngle = 0.12
    this.controls.maxPolarAngle = 1.46
    const changed = (): void => {
      this.idle = false
      this.request()
    }
    const taken = (): void => {
      this.flight = null
    }
    this.controls.addEventListener('change', changed)
    this.controls.addEventListener('start', taken)
    this.listen()
    this.jump()
    void this.prepare()
  }

  /** New live values. Draws once, and keeps drawing only while something runs or pulses. */
  update(now: HouseNow): void {
    this.now = now
    this.devices?.update(now.devices, now.rooms, now.tint)
    this.spots.update(this.file, now.devices)
    this.glow.update(this.file, now.devices)
    this.firmament.aim(now.sky)
    this.streams?.update(now.streams)
    this.streams?.through(now.ghost)
    this.ghost.goal = now.ghost ? 1 : 0
    this.request()
  }

  /** Another list of devices, or other places for them. The house itself stays as it is. */
  furnish(file: HouseDevices): void {
    // A drop makes a new list; one from another screen waits until this finger lets go.
    this.grip = null
    this.file = file
    for (const part of [this.devices, this.streams]) {
      if (part === null) continue
      this.scene.remove(part.group)
      part.dispose()
    }
    this.routes = routes(this.model, file)
    this.devices = new Devices(this.model, file, this.calm)
    this.streams = new Streams(this.routes)
    this.scene.add(this.devices.group, this.streams.group)
    this.streams.resize(this.width, this.height)
    this.devices.arrange(this.editing.on)
    this.devices.open(this.view.level)
    this.between()
    this.hold()
    this.shadowsDue = true
    if (this.now !== null) this.update(this.now)
  }

  edit(editing: Editing): void {
    this.editing = editing
    this.devices?.arrange(editing.on)
    this.hold()
    this.shadowsDue = true
    this.request()
  }

  private between(): void {
    const { level: at } = this.view
    this.spots.open(at)
    const level = at === null ? undefined : this.model.levels[at]
    // The ground floor also shows what lies in the crawl space.
    this.streams?.between(level === undefined ? null : [at === 0 ? -100 : level.floor - 0.1, level.floor + level.ceiling + 0.2])
  }

  /** The direction in the house that lies nearest to right (`x`) and away (`y`) on the screen. */
  toward(x: number, y: number): [number, number] {
    const quarter = Math.round(this.spherical().at.theta / (Math.PI / 2))
    const [cos, sin] = [[1, 0], [0, 1], [-1, 0], [0, -1]][((quarter % 4) + 4) % 4] as [number, number]
    return [x * cos - y * sin, x * sin + y * cos].map((v) => Math.round(v) + 0) as [number, number]
  }

  /** Puts the ring and the dots on what is chosen in the edit mode. */
  private hold(): void {
    const { on, device: id, stream } = this.editing
    const device = on ? this.file?.devices.find((d) => d.id === id && d.placed) : undefined
    const floor = this.model.levels.find((l) => l.id === device?.level)?.floor ?? 0
    const seen = device !== undefined && (this.devices?.visible().some((d) => d.id === device.id) ?? false)
    const route = on ? this.routes.find((r) => r.id === stream) : undefined
    this.streams?.hold(route?.id ?? null)
    const list: Handle[] = []
    if (route !== undefined) {
      const all = corners(route)
      all.forEach((at, index) => {
        const next = all[index + 1]
        list.push({ kind: 'corner', index, at })
        if (next !== undefined && Math.hypot(next[0] - at[0], next[1] - at[1]) > 0.6 && Math.abs(next[2] - at[2]) < 0.2) {
          list.push({ kind: 'between', index, at: [(at[0] + next[0]) / 2, (at[1] + next[1]) / 2, (at[2] + next[2]) / 2] })
        }
      })
      const end = route.points[route.points.length - 1]
      if (route.kind === 'unmeasured' && end !== undefined) list.push({ kind: 'end', index: 0, at: end })
    }
    const level = this.view.level === null ? undefined : this.model.levels[this.view.level]
    const here = (z: number): boolean => level === undefined || (z >= (this.view.level === 0 ? -100 : level.floor - 0.1) && z <= level.floor + level.ceiling + 0.2)
    this.handles.show(seen ? [device.at[0], device.at[1], floor + Math.min(0, device.at[2])] : null, list.filter((h) => here(h.at[2])))
  }

  /** Takes hold of what is under the finger in the edit mode; only what is chosen, so turning the house moves nothing. */
  private grab(e: PointerEvent): Grip | null {
    const { file, editing } = this
    if (!editing.on || file === null) return null
    const box = this.canvas.getBoundingClientRect()
    const away = (p: Point3): number => {
      const q = this.onScreen(p)
      return q.visible ? Math.hypot(q.x - e.clientX + box.left, q.y - e.clientY + box.top) : Infinity
    }
    const reach = e.pointerType === 'mouse' ? 14 : 24
    const hold = (at: Point3, move: Grip['move'], drop: Grip['drop']): Grip => {
      const middle = toScene(at)
      const plane = new Plane(new Vector3(0, 1, 0), -middle.y)
      const hit = this.ray(e).intersectPlane(plane, new Vector3()) ?? middle
      return { plane, offset: middle.sub(hit), pointer: e.pointerId, move, drop }
    }
    const handle = [...this.handles.list].sort((a, b) => away(a.at) - away(b.at) + (a.kind === 'between' ? 4 : 0) - (b.kind === 'between' ? 4 : 0))[0]
    const route = this.routes.find((r) => r.id === editing.stream)
    if (handle !== undefined && route !== undefined && away(handle.at) < reach) {
      const points = corners(route)
      const { kind } = handle
      if (kind === 'between') points.splice(handle.index + 1, 0, handle.at)
      const index = kind === 'between' ? handle.index + 1 : handle.index
      let end = handle.at
      const draw = (): void => {
        const [first, last] = [route.points[0], route.points[route.points.length - 1]]
        if (first !== undefined && last !== undefined) this.streams?.redraw({ ...route, points: [first, ...points, kind === 'end' ? end : last] })
      }
      return hold(handle.at, ([x, y]) => {
        end = [x, y, handle.at[2]]
        if (kind !== 'end') points[index] = end
        handle.at = end
        this.handles.show(null, [{ kind: 'corner', index: 0, at: end }])
        draw()
      }, () => {
        this.events.moved(kind === 'end' ? { kind: 'end', at: end } : { kind: 'route', id: route.id, points })
      })
    }
    const device = file.devices.find((d) => d.id === editing.device)
    const seen = this.devices?.visible().find((d) => d.id === device?.id)
    if (device === undefined || seen === undefined || away(seen.at) > reach * 1.6) return null
    let last = { at: device.at, turn: device.turn }
    return hold(seen.at, ([x, y]) => {
      last = snap(this.model, device, [x, y, device.at[2]])
      this.devices?.move(device.id, last.at, last.turn)
      const floor = seen.at[2] - device.at[2]
      this.handles.show([last.at[0], last.at[1], Math.min(floor, seen.at[2])], [])
      this.shadowsDue = true
    }, () => {
      this.events.moved({ kind: 'device', id: device.id, ...last })
    })
  }

  private ray(e: PointerEvent): Raycaster['ray'] {
    const box = this.canvas.getBoundingClientRect()
    const caster = new Raycaster()
    caster.setFromCamera(new Vector2(((e.clientX - box.left) / box.width) * 2 - 1, 1 - ((e.clientY - box.top) / box.height) * 2), this.camera)
    return caster.ray
  }

  /** Shows another level or room; the camera flies there. */
  show(view: HouseView, from?: 'front' | 'back'): void {
    this.view = view
    this.devices?.open(view.level)
    this.between()
    this.hold()
    // An open floor is only readable from above.
    this.controls.maxPolarAngle = view.level === null ? 1.46 : 1.2
    if (from !== undefined) this.controls.object.userData.side = from
    const goal = this.goal()
    if (this.calm || !this.ready) {
      this.place(goal.target, goal.at)
    } else {
      const now = this.spherical()
      goal.at.theta = turn(now.at.theta, goal.at.theta)
      this.flight = { from: now, to: goal, start: performance.now(), length: 1100 }
    }
    this.request()
  }

  resize(width: number, height: number, insets: Insets): void {
    if (width < 1 || height < 1) return
    const first = this.width === 1
    this.width = width
    this.height = height
    this.insets = insets
    this.renderer.setPixelRatio(this.ratio)
    this.renderer.setSize(width, height, false)
    this.camera.aspect = width / height
    this.streams?.resize(width, height)
    // The house sits in the middle of the free space, not behind a panel.
    this.camera.setViewOffset(width, height, (insets.right - insets.left) / 2, (insets.bottom - insets.top) / 2, width, height)
    if (first || this.flight === null) this.jump()
    this.request()
  }

  /** Rotates or zooms by a step, for the keyboard. */
  nudge(turnBy: number, tiltBy: number, zoomBy: number): void {
    const { target, at } = this.spherical()
    at.theta += turnBy
    at.phi += tiltBy
    at.radius *= zoomBy
    this.flight = null
    this.place(target, at)
    this.request()
  }

  dispose(): void {
    this.disposed = true
    cancelAnimationFrame(this.frame)
    this.cleanup.forEach((run) => {
      run()
    })
    this.controls.dispose()
    this.bake?.dispose()
    this.firmament.dispose()
    this.rain.dispose()
    this.glow.dispose()
    this.handles.dispose()
    this.devices?.dispose()
    this.streams?.dispose()
    this.shells.forEach((m) => {
      if (m.material instanceof MeshDepthMaterial) m.material.dispose()
    })
    this.geometries.forEach((g) => {
      g.dispose()
    })
    for (const m of [...this.materials.values(), ...this.outer.values()]) {
      m.map?.dispose()
      m.normalMap?.dispose()
      m.dispose()
    }
    this.spots.dispose()
    this.renderer.dispose()
    this.renderer.forceContextLoss()
  }

  /** One mesh per material, with a shadow that follows the moving parts. */
  private solid(geometry: BufferGeometry, material: MeshStandardMaterial, name: MaterialName): void {
    const mesh = new Mesh(geometry, material)
    const foliage = name === 'leaves' || name === 'blossom' || name === 'grass'
    mesh.frustumCulled = false
    mesh.receiveShadow = true
    mesh.castShadow = name !== 'glass' && name !== 'grass'
    const depth = new MeshDepthMaterial({ side: foliage ? DoubleSide : BackSide })
    this.house.parts.attach(depth)
    mesh.customDepthMaterial = depth
    this.cleanup.push(() => {
      depth.dispose()
    })
    this.geometries.push(geometry)
    this.scene.add(mesh)
  }

  private material(name: MaterialName, set = this.materials): MeshStandardMaterial {
    const known = set.get(name)
    if (known !== undefined) return known
    const colour = this.model.colours[name] ?? defaultColours[name]
    const material = new MeshStandardMaterial({ color: colour, roughness: roughness[name] ?? 0.85, metalness: metalness[name] ?? 0 })
    if (name === 'glass') {
      material.transparent = true
      material.opacity = 0.62
      material.depthWrite = false
      material.envMapIntensity = 1.7
    }
    if (name === 'leaves' || name === 'blossom' || name === 'grass') material.side = DoubleSide
    this.house.parts.attach(material, surfaceOf(name))
    set.set(name, material)
    return material
  }

  /** A copy that only fills the depth, so a see-through house shows its nearest side and not every wall behind it. */
  private shell(geometry: BufferGeometry, name: MaterialName): void {
    const material = new MeshDepthMaterial({ colorWrite: false })
    this.house.parts.attach(material, surfaceOf(name))
    const mesh = new Mesh(geometry, material)
    mesh.frustumCulled = false
    mesh.renderOrder = -1
    mesh.visible = false
    this.shells.push(mesh)
    this.scene.add(mesh)
  }

  /** Moves between a solid and a see-through house; false once it stands still. */
  private haunt(seconds: number, jump: boolean): boolean {
    const { now, goal } = this.ghost
    if (now === goal) return false
    const next = jump || Math.abs(goal - now) < 0.01 ? goal : now + (goal - now) * (1 - Math.exp(-seconds * 7))
    this.ghost.now = next
    for (const [name, material] of this.materials) {
      if (name === 'glass') continue
      const clear = next > 0
      if (material.transparent !== clear) {
        material.transparent = clear
        material.needsUpdate = true
      }
      material.opacity = 1 - 0.68 * next
    }
    for (const shell of this.shells) shell.visible = next > 0
    return true
  }

  /** Draws the materials and works out the soft light, in small pieces so the page keeps responding. */
  private async prepare(): Promise<void> {
    const pause = (): Promise<void> => new Promise((resolve) => setTimeout(resolve))
    const anisotropy = Math.min(8, this.renderer.capabilities.getMaxAnisotropy())
    for (const name of new Set([...this.materials.keys(), ...this.outer.keys()])) {
      await pause()
      if (this.disposed) return
      const textures = drawSurface(name, this.model.colours[name] ?? defaultColours[name], anisotropy)
      if (textures === null) continue
      for (const material of [this.materials.get(name), this.outer.get(name)]) {
        if (material === undefined) continue
        material.map = textures.map
        material.normalMap = textures.normalMap
        // The colour is in the texture now.
        material.color.set('#ffffff')
        material.needsUpdate = true
      }
    }
    await this.bakeLight()
    if (this.isGone()) return
    this.ready = true
    this.aim(true)
    this.request()
    this.events.ready()
  }

  private isGone(): boolean {
    return this.disposed || this.lost
  }

  private async bakeLight(): Promise<void> {
    this.firmament.reset()
    this.bake?.dispose()
    this.bake = createBake(this.renderer, this.bakeGeometry, this.atlas, [...this.model.levels.map((_, i) => i), OUTSIDE])
    while (!this.isGone() && this.bake.step(12)) await new Promise((resolve) => setTimeout(resolve))
    if (this.isGone()) return
    this.bake.texture.channel = 1
    for (const material of this.materials.values()) {
      material.aoMap = this.bake.texture
      material.needsUpdate = true
    }
  }

  private listen(): void {
    const { canvas } = this
    let down: { x: number; y: number; at: number; id: number } | null = null
    const press = (e: PointerEvent): void => {
      down = e.isPrimary ? { x: e.clientX, y: e.clientY, at: performance.now(), id: e.pointerId } : null
    }
    const release = (e: PointerEvent): void => {
      if (down?.id !== e.pointerId) return
      const still = Math.hypot(e.clientX - down.x, e.clientY - down.y) < 8 && performance.now() - down.at < 450
      down = null
      if (still && e.button === 0) this.tap(e)
    }
    // Before the camera controls see it: a drag of a device must not turn the house.
    const grab = (e: PointerEvent): void => {
      if (this.grip !== null || !e.isPrimary || e.button !== 0) return
      const grip = this.grab(e)
      if (grip === null) return
      this.grip = grip
      e.stopImmediatePropagation()
      canvas.setPointerCapture(e.pointerId)
      from = { x: e.clientX, y: e.clientY }
      dragging = false
    }
    let from = { x: 0, y: 0 }
    let dragging = false
    const drag = (e: PointerEvent): void => {
      const { grip } = this
      if (grip?.pointer !== e.pointerId) return
      e.stopImmediatePropagation()
      dragging ||= Math.hypot(e.clientX - from.x, e.clientY - from.y) > 5
      const hit = this.ray(e).intersectPlane(grip.plane, new Vector3())
      if (!dragging || hit === null) return
      const { x: gx, y: gy } = this.model.outside.ground
      hit.add(grip.offset)
      grip.move([Math.min(gx[1], Math.max(gx[0], hit.x)), Math.min(gy[1], Math.max(gy[0], -hit.z)), hit.y])
      this.request()
    }
    const drop = (e: PointerEvent): void => {
      const { grip } = this
      if (grip?.pointer !== e.pointerId) return
      e.stopImmediatePropagation()
      this.grip = null
      if (dragging && e.type === 'pointerup') grip.drop()
      else if (this.file !== null) this.furnish(this.file)
    }
    const lost = (e: Event): void => {
      e.preventDefault()
      this.lost = true
      this.ready = false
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
      })
    }
    const visible = (): void => {
      if (document.visibilityState === 'visible') this.request()
    }
    canvas.addEventListener('pointerdown', grab, true)
    canvas.addEventListener('pointermove', drag, true)
    canvas.addEventListener('pointerup', drop, true)
    canvas.addEventListener('pointercancel', drop, true)
    canvas.addEventListener('pointerdown', press)
    canvas.addEventListener('pointerup', release)
    canvas.addEventListener('webglcontextlost', lost)
    canvas.addEventListener('webglcontextrestored', restored)
    document.addEventListener('visibilitychange', visible)
    this.cleanup.push(() => {
      canvas.removeEventListener('pointerdown', grab, true)
      canvas.removeEventListener('pointermove', drag, true)
      canvas.removeEventListener('pointerup', drop, true)
      canvas.removeEventListener('pointercancel', drop, true)
      canvas.removeEventListener('pointerdown', press)
      canvas.removeEventListener('pointerup', release)
      canvas.removeEventListener('webglcontextlost', lost)
      canvas.removeEventListener('webglcontextrestored', restored)
      document.removeEventListener('visibilitychange', visible)
    })
  }

  /** What was tapped: a device, else a stream, else the room under the finger. */
  private tap(e: PointerEvent): void {
    const box = this.canvas.getBoundingClientRect()
    const [x, y] = [e.clientX - box.left, e.clientY - box.top]
    const away = (p: Point3): number => {
      const q = this.onScreen(p)
      return q.visible ? Math.hypot(q.x - x, q.y - y) : Infinity
    }
    const closest = (list: { id: string; distance: number }[]): { id: string; distance: number } | undefined => list.sort((a, b) => a.distance - b.distance)[0]
    const device = closest((this.devices?.visible() ?? []).map((d) => ({ id: d.id, distance: away(d.at) })))
    if (device !== undefined && device.distance < NEAR_DEVICE) {
      this.events.tap(`device:${device.id}`)
      return
    }
    const stream = closest((this.streams?.visible() ?? []).map((s) => ({ id: s.id, distance: Math.min(...s.points.map(away)) })))
    if (stream !== undefined && stream.distance < NEAR_STREAM) {
      this.events.tap(`stream:${stream.id}`)
      return
    }
    const level = this.view.level === null ? undefined : this.model.levels[this.view.level]
    if (level === undefined) {
      this.events.tap(null)
      return
    }
    const hit = this.ray(e).intersectPlane(new Plane(new Vector3(0, 1, 0), -level.floor), new Vector3())
    const room = hit === null ? undefined : level.rooms.find((r) => contains(r.outline, [hit.x, -hit.z]))
    this.events.tap(room === undefined ? null : `room:${room.id}`)
  }

  private onScreen(at: Point3): { x: number; y: number; visible: boolean } {
    const p = toScene(at).project(this.camera)
    return { x: ((p.x + 1) / 2) * this.width, y: ((1 - p.y) / 2) * this.height, visible: p.z < 1 && Math.abs(p.x) < 1.02 && Math.abs(p.y) < 1.02 }
  }

  private room(): Room | undefined {
    return this.view.level === null ? undefined : this.model.levels[this.view.level]?.rooms.find((r) => r.id === this.view.room)
  }

  /** Corners of what should be in the picture. */
  private focus(): Vector3[] {
    const { level } = this.view
    const points: Vector3[] = []
    const push = (x: number, y: number, z: number): void => {
      points.push(new Vector3(x, z, -y))
    }
    const room = this.room()
    const open = level === null ? undefined : this.model.levels[level]
    if (room !== undefined && open !== undefined) {
      for (const [x, y] of room.outline) {
        push(x, y, open.floor - 0.2)
        push(x, y, open.floor + 1.6)
      }
      return points
    }
    if (open !== undefined) {
      for (const [x, y] of open.rooms.flatMap((r) => r.outline)) {
        push(x, y, open.floor)
        push(x, y, open.floor + open.ceiling * 0.6)
      }
      return points
    }
    const { ground } = this.model.outside
    for (const x of ground.x) for (const y of ground.y) push(x, y, -0.5)
    const { roof } = this.model
    if (roof !== undefined) for (const x of roof.x) push(x, roof.ridge[0], roof.ridge[1] + 0.6)
    return points
  }

  private goal(): { target: Vector3; at: Spherical } {
    const points = this.focus()
    const low = points.reduce((a, b) => a.clone().min(b), points[0]?.clone() ?? new Vector3())
    const high = points.reduce((a, b) => a.clone().max(b), points[0]?.clone() ?? new Vector3())
    const front = this.controls.object.userData.side === 'front'
    const outside = this.view.level === null
    const portrait = this.width < this.height
    const theta = (front && outside ? Math.PI : 0) + (outside ? -0.46 : -0.42)
    const phi = outside ? 1.08 : this.view.room !== null ? 0.72 : portrait ? 0.5 : 0.62
    const target = low.clone().add(high).multiplyScalar(0.5)
    const toCamera = new Vector3().setFromSpherical(new Spherical(1, phi, theta))
    const right = new Vector3(0, 1, 0).cross(toCamera).normalize()
    const upward = toCamera.clone().cross(right)
    const free = { w: Math.max(120, this.width - this.insets.left - this.insets.right), h: Math.max(120, this.height - this.insets.top - this.insets.bottom) }
    const tall = Math.tan((VIEW_ANGLE * Math.PI) / 360)
    const tanV = (tall * free.h) / this.height
    const tanH = (tall * free.w) / this.height
    // Twice: first how far, then shifted so the picture is centred.
    let radius = 1
    for (let round = 0; round < 3; round++) {
      let box = { l: Infinity, r: -Infinity, b: Infinity, t: -Infinity }
      radius = 0
      for (const p of points) {
        const v = p.clone().sub(target)
        const near = v.dot(toCamera)
        radius = Math.max(radius, near + Math.abs(v.dot(right)) / tanH, near + Math.abs(v.dot(upward)) / tanV)
      }
      for (const p of points) {
        const v = p.clone().sub(target)
        const d = radius - v.dot(toCamera)
        const px = v.dot(right) / d
        const py = v.dot(upward) / d
        box = { l: Math.min(box.l, px), r: Math.max(box.r, px), b: Math.min(box.b, py), t: Math.max(box.t, py) }
      }
      target.addScaledVector(right, ((box.l + box.r) / 2) * radius).addScaledVector(upward, ((box.b + box.t) / 2) * radius)
    }
    return { target, at: new Spherical(radius * (this.view.room === null ? 1.05 : 1.3), phi, theta) }
  }

  private spherical(): { target: Vector3; at: Spherical } {
    const target = this.controls.target.clone()
    return { target, at: new Spherical().setFromVector3(this.camera.position.clone().sub(target)) }
  }

  private place(target: Vector3, at: Spherical): void {
    at.phi = Math.min(this.controls.maxPolarAngle, Math.max(this.controls.minPolarAngle, at.phi))
    this.controls.target.copy(target)
    this.camera.position.setFromSpherical(at).add(target)
    this.camera.lookAt(target)
  }

  private jump(): void {
    const goal = this.goal()
    this.place(goal.target, goal.at)
    const far = goal.at.radius
    this.controls.minDistance = 2
    this.controls.maxDistance = Math.max(30, far * 1.7)
  }

  /** Keeps the visitor on the plot and out of the walls. */
  private guard(): void {
    const { target } = this.controls
    const { x, y } = this.model.outside.ground
    const open = this.view.level === null ? undefined : this.model.levels[this.view.level]
    const before = target.clone()
    target.x = Math.min(x[1], Math.max(x[0], target.x))
    target.z = Math.min(-y[0], Math.max(-y[1], target.z))
    const floor = open?.floor ?? 0
    target.y = Math.min(floor + (open === undefined ? 8 : 2.5), Math.max(floor - 0.5, target.y))
    this.camera.position.add(target.clone().sub(before))

    const roof = this.model.roof?.ridge[1] ?? 6
    const walls = open?.walls ?? this.model.levels.flatMap((l) => l.walls)
    const xs = walls.flatMap((w) => [w.from[0], w.to[0]])
    const ys = walls.flatMap((w) => [w.from[1], w.to[1]])
    const top = open === undefined ? roof + 0.6 : open.floor + open.ceiling + 0.4
    const away = this.camera.position.clone().sub(target).normalize()
    for (let i = 0; i < 60; i++) {
      const p = this.camera.position
      const inside = p.x > Math.min(...xs) - 0.8 && p.x < Math.max(...xs) + 0.8 && -p.z > Math.min(...ys) - 0.8 && -p.z < Math.max(...ys) + 0.8 && p.y < top
      if (!inside && p.y > 0.4) break
      p.addScaledVector(away, 0.25)
      p.y = Math.max(p.y, 0.41)
    }
  }

  /** Decides per part how it stands in this view: lifted, cut open or whole. */
  private aim(jump: boolean): boolean {
    const { parts, result } = this.house
    const { level } = this.view
    const gone = level !== null
    const eye = this.camera.position
    const facing = (w: WallPart): boolean => {
      if (w.out === null) return false
      return (eye.x - w.middle[0]) * w.out[0] + (-eye.z - w.middle[1]) * w.out[1] > 0
    }
    for (const w of result.walls) {
      if (level === null || w.level < level) parts.aim(w.part, {}, w.top)
      else if (w.level > level) parts.aim(w.part, { fade: 0, lift: 2.2 }, w.top)
      else if (w.out === null) parts.aim(w.part, { cut: Math.min(w.top, w.floor + INNER_WALL) }, w.top)
      else parts.aim(w.part, facing(w) ? { cut: Math.min(w.top, w.floor + LOW_WALL) } : {}, w.top)
    }
    result.levels.forEach((part, i) => {
      parts.aim(part, level !== null && i > level ? { fade: 0, lift: 2.2 } : {}, 0)
    })
    for (const c of result.covers) parts.aim(c.part, level !== null && c.level > level ? { fade: 0, lift: 3 } : {}, 0)
    parts.aim(result.neighbours, gone ? { fade: 0 } : {}, 0)
    const tall = level === null ? undefined : this.model.levels[level]
    for (const item of result.tall) parts.aim(item.part, tall === undefined || item.top < tall.floor + 1.5 ? {} : { cut: tall.floor + LOW_WALL }, item.top)
    for (const f of result.fences) parts.aim(f.part, level === 0 && facing(f) ? { cut: 0.3 } : {}, f.top)
    for (const a of this.around.asides) {
      if (a.eave === null) {
        parts.aim(a.part, this.hides(a) ? { fade: 0 } : {}, 0)
        continue
      }
      // Houses always stay, so there is never an empty lawn where one stands: in the way they are cut open, next door at the height of the open floor.
      const open = a.attached ? tall !== undefined || this.within(a) : this.hides(a)
      parts.aim(a.part, open ? { cut: Math.min(a.eave, (a.attached ? (tall?.floor ?? 0) : 0) + LOW_WALL) } : {}, a.eave)
    }
    return parts.step(jump ? 1 : Math.min(0.05, (performance.now() - this.last) / 1000), jump || this.calm)
  }

  /** Whether the viewer is in or right next to something around the plot. */
  private within(aside: Aside): boolean {
    const eye = this.camera.position
    return aside.spots.some(({ at, radius }) => Math.hypot(eye.x - at[0], -eye.z - at[1]) < radius + 2 && eye.y < aside.top + 1.5)
  }

  /** Whether something around the plot stands between the viewer and the house, or around the viewer. */
  private hides(aside: Aside): boolean {
    const eye = this.camera.position
    const [ex, ey] = [eye.x, -eye.z]
    if (this.within(aside)) return true
    return aside.spots.some(({ at, radius }) =>
      (aside.eave === null ? this.walls : this.outline).some(([x, y, z]) => {
        const [dx, dy] = [x - ex, y - ey]
        const t = ((at[0] - ex) * dx + (at[1] - ey) * dy) / Math.max(0.01, dx * dx + dy * dy)
        // Looking down, a line that passes over the middle of a crown can still go through its far side.
        const far = aside.eave === null ? Math.min(1, t + (radius * 0.8) / Math.max(0.1, Math.hypot(dx, dy))) : t
        return t > 0 && t < 0.96 && Math.hypot(ex + dx * t - at[0], ey + dy * t - at[1]) < radius * 0.92 && eye.y + (z - eye.y) * far < aside.top
      }),
    )
  }

  private request(): void {
    if (this.frame !== 0 || this.disposed) return
    this.frame = requestAnimationFrame(() => {
      this.frame = 0
      this.tick()
    })
  }

  /** Whether something in the picture runs by itself, while the camera and the house stand still. */
  private alive(now: number): boolean {
    const pulsing = this.devices?.advance(now / 1000) ?? false
    return !this.calm && (pulsing || (this.streams?.running ?? false) || this.firmament.moving)
  }

  private tick(): void {
    if (!this.ready || this.lost || document.visibilityState !== 'visible') return
    const now = performance.now()
    // Only the running lights ask for this frame: skip every other one.
    if (this.idle && now - this.last < CALM_FRAME_MS - 4) {
      this.request()
      return
    }
    const seconds = Math.min(0.1, (now - this.last) / 1000)
    let busy = this.haunt(seconds, this.calm)
    if (this.flight !== null) {
      const { from, to, start, length } = this.flight
      const t = Math.min(1, (now - start) / length)
      const k = ease(t)
      const mixed = new Spherical(from.at.radius + (to.at.radius - from.at.radius) * k, from.at.phi + (to.at.phi - from.at.phi) * k, from.at.theta + (to.at.theta - from.at.theta) * k)
      this.place(from.target.clone().lerp(to.target, k), mixed)
      if (t >= 1) this.flight = null
      busy = true
    } else {
      this.controls.update()
      this.guard()
      this.camera.lookAt(this.controls.target)
    }
    if (this.aim(false)) busy = true
    const sky = this.firmament.step(seconds, this.calm || !this.shown, this.view.level !== null)
    if (this.firmament.haze !== this.haze) {
      this.haze = this.firmament.haze
      this.events.haze(this.haze)
    }
    this.firmament.follow(this.camera, this.controls.target)
    this.glow.night(this.view.level === null ? this.firmament.night : 0)
    this.rain.update(this.firmament.air, this.firmament.wind, 1 - 0.72 * this.firmament.night, this.house.parts.weather.uTime.value, this.calm ? 0 : seconds, this.controls.target, this.camera, this.renderer.domElement.height)
    // Shadows only change when the light, a wall or a roof moves, or once after that.
    if (busy || sky || this.shadowsDue) this.renderer.shadowMap.needsUpdate = true
    this.shadowsDue = busy
    if (!this.calm) this.streams?.advance(seconds)
    const alive = this.alive(now)
    if (this.editing.on) this.handles.fit(this.camera)
    this.renderer.render(this.scene, this.camera)
    this.labels()
    this.pace(now, busy)
    this.moving = busy
    this.shown = true
    this.last = now
    // A turn of the camera comes in as an event and draws at full pace.
    this.idle = !busy && !sky && alive
    if (busy || sky || alive) this.request()
  }

  /** Lowers the resolution when the device cannot keep up. */
  private pace(now: number, busy: boolean): void {
    const took = now - this.last
    if (!busy || !this.moving || took > 250) return
    this.slow = took > 30 ? this.slow + 1 : Math.max(0, this.slow - 1)
    if (this.slow < 12 || this.ratio <= 1) return
    this.slow = 0
    this.ratio = Math.max(1, this.ratio * 0.8)
    this.renderer.setPixelRatio(this.ratio)
    this.renderer.setSize(this.width, this.height, false)
  }

  private labels(): void {
    const level = this.view.level === null ? undefined : this.model.levels[this.view.level]
    const labels: Label[] = []
    for (const room of level?.rooms ?? []) {
      const { centre } = roomSize(room)
      labels.push({ id: `room:${room.id}`, ...this.onScreen([centre[0], centre[1], (level?.floor ?? 0) + 0.1]) })
    }
    for (const d of this.devices?.visible() ?? []) labels.push({ id: `device:${d.id}`, ...this.onScreen(d.at) })
    for (const s of this.streams?.visible() ?? []) {
      // Somewhere along the line where it can be seen, first at the end that is far from the crowded meter cupboard.
      const first = s.id === 'unmeasured' ? 1 : s.id === 'solar' || s.id === 'grid' ? 0.12 : 0.5
      const spots = [first, 0.5, 0.35, 0.65, 0.2, 0.8].map((k) => this.onScreen(s.points[Math.floor(k * (s.points.length - 1))] ?? [0, 0, 0]))
      const spot = spots.find((q) => q.visible) ?? spots[0]
      if (spot !== undefined) labels.push({ id: `stream:${s.id}`, ...spot })
    }
    this.events.labels(labels)
  }
}

function surfaceOf(name: MaterialName): Surface {
  return name === 'leaves' || name === 'blossom' ? 'leaf' : name === 'grass' ? 'blade' : name === 'glass' ? 'glass' : 'solid'
}
