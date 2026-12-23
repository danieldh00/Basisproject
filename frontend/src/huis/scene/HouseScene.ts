import {
  DataTexture, FrontSide, LinearFilter, RedFormat, NeutralToneMapping, BackSide, DoubleSide, Fog, Mesh, MeshDepthMaterial, MeshStandardMaterial, PCFShadowMap, PerspectiveCamera, Plane, Raycaster, Scene,
  Spherical, SRGBColorSpace, Vector2, Vector3, WebGLRenderer, type BufferGeometry, type Texture,
} from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'

import type { Sky } from '../model/air'
import { contains, mainRooms, roomSize } from '../model/rooms'
import { isOutdoors, type HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { snap } from '../model/arrange'
import { corners, routes, type Route } from '../model/routes'
import type { HouseModel, MaterialName, Point3, Room } from '../model/schema'
import { WalkMap, type Where } from '../model/walk'
import { Cars } from './cars'
import { Around3D, blocks, type Aside } from './around'
import { createBake, type Bake } from './bake'
import { Devices, isBehind, toScene } from './devices'
import { Glow } from './glow'
import { Leaves } from './leaves'
import { Handles, type Handle } from './handles'
import { HouseBuilder, type WallPart } from './house'
import { Firmament } from './firmament'
import { Rain } from './rain'
import { Spots } from './spots'
import { Daylight } from './windows'
import { Streams, type StreamNow } from './streams'
import { OUTSIDE } from './surfaces'
import type { Part, Surface } from './parts'
import { fingerprint, keep, readKept } from '@/api/houseStore'

import { Finish, LIVE } from './finish'
import { Touch } from './touch'
import { cardNames, drawCard, type CardName } from './foliage'
import { seasonOf } from './plants'
import { eyeAngle, Walker } from './walker'
import { seeded } from './random'
import type { InnerName, SurfaceName } from './surfaces'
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
  /** The whole house cut through and seen from the side: from the left (-1) or the right (1). */
  cut?: -1 | 1 | null
  /** Device the camera is at, by id. */
  device?: string | null
}
/** Everything live in the scene, worked out by the page. */
export interface HouseNow {
  devices: Map<string, DeviceNow>
  rooms: Map<string, { temperature: number | null; motion: boolean }>
  streams: Map<string, StreamNow>
  /** The people who are known to be at home at this moment. */
  home: ReadonlySet<string>
  tint: boolean
  /** Energy view: the house becomes see-through. */
  ghost: boolean
  /** Sun, moon and weather of the moment that is shown. */
  sky: Sky
  /** The curtains and blinds are drawn open. */
  open: boolean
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
  /** Someone who walks through the house comes into another room. */
  walked: (where: Where) => void
  /** The browser dropped the 3D context (true), or gave it back (false). */
  lost: (lost: boolean) => void
}

/** A walk through the house. Until the camera has come down (`landed`) the house stays open as it was. */
interface Stroll { walker: Walker; landed: boolean; where: Where; from: { eye: Vector3; target: Vector3 }; start: number; length: number }

const LOW_WALL = 0.28
const INNER_WALL = 1.15
const VIEW_ANGLE = 32
/** This much around a chosen device stays in the picture, in metres. */
const NEAR = 1.5
/** At eye level a wall is close by: then what is right in front of the camera is drawn too. */
const CLOSE = 0.05
const CLIP = 0.4
/** An arm's length and a bit: what someone can switch, and what is close enough to have its name. */
const REACH = 3.5
const NAMED = 1.6
/** How well rooms without a lamp can be read at night, compared to an open floor. */
const MOONLIT = 0.5
/** From close by, the shine of a lit room on its windows is thinner: one looks inside. */
const PANE = 0.25
/** How much window glass covers: from outside it mirrors the sky, from inside you look through it. */
const GLASS = 0.62
const CLEAR = 0.12
/** Running lights are smooth enough at this pace; it halves the work of a page that is open all day. */
/** A drawn frame that takes longer than this makes turning jerky. */
const SLOW_MS = 24
/** A swipe over the whole width turns the house this far, and one over the whole height tilts it this far (radians). */
const TURN_ACROSS = 3.4
const TILT_DOWN = 2.2
/** Shadows of moving walls on a phone: every so many frames. */
const SHADOW_FRAMES = 3
const CALM_FRAME_MS = 1000 / 31
const NEAR_DEVICE = 28
const NEAR_STREAM = 14
const roughness: Partial<Record<MaterialName, number>> = {
  brick: 0.9, plaster: 0.95, white: 0.45, dark: 0.5, trim: 0.45, glass: 0.06, frosted: 0.5, planks: 0.5, carpet: 1, fabric: 0.95, tiles: 0.4, pavers: 0.9, clinkers: 0.9, corrugated: 0.7,
  'far-glass': 0.12, 'far-brick': 0.95, 'far-roof': 0.85, asphalt: 0.95, metal: 0.35, solar: 0.22, wood: 0.6, leather: 0.45, cognac: 0.4, mahogany: 0.24, wenge: 0.42, zebrano: 0.5, rust: 0.45, slate: 0.75, marble: 0.2, stone: 0.8, pine: 0.55, brass: 0.35, lacquer: 0.35, iron: 0.42, navy: 0.85, moss: 0.85, forest: 0.85, anthracite: 0.7, sage: 0.9, taupe: 0.9, lime: 0.4, jungle: 0.85, 'tiles-wall': 0.25, 'tiles-blue': 0.35, cream: 0.95, wallpaper: 0.85, panelling: 0.6, rug: 0.95, paint: 0.8, 'paint-low': 0.8, cabinet: 0.55, worktop: 0.25, leaves: 0.75, blossom: 0.8,
}
const metalness: Partial<Record<MaterialName, number>> = { metal: 0.8, brass: 0.8, iron: 0.45, corrugated: 0.15, solar: 0 }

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
  private readonly materials = new Map<SurfaceName, MeshStandardMaterial>()
  private readonly geometries: BufferGeometry[] = []
  private readonly around: Around3D
  /** The same materials for what is around the plot, which has no baked light. */
  private readonly outer = new Map<SurfaceName, MeshStandardMaterial>()
  /** What throws the shadow of a card has the same holes. */
  private readonly holes = new Map<CardName, MeshDepthMaterial[]>()
  private readonly firmament: Firmament
  private readonly rain: Rain
  private readonly cars: Cars
  private readonly glow: Glow
  /** Points of the house that nothing around it may hide, close together: a narrow tree in front of it is in the way too. */
  private readonly walls: Point3[]
  /** Where the viewer last stood without a house in between. */
  private readonly checked = new Vector3(Infinity, 0, 0)
  private readonly atlas: number
  private readonly bakeGeometry: BufferGeometry
  private readonly cleanup: (() => void)[] = []
  private devices: Devices | null = null
  private streams: Streams | null = null
  private readonly spots: Spots
  private readonly daylight: Daylight
  private file: HouseDevices | null = null
  private routes: Route[] = []
  private readonly handles = new Handles()
  private editing: Editing = { on: false, device: null, stream: null }
  private grip: Grip | null = null
  private stroll: Stroll | null = null
  private readonly leaves: Leaves
  /** 0 outside, 1 for someone who stands in the house. */
  private indoors = 0
  private now: HouseNow | null = null
  private readonly shells: Mesh[] = []
  private ghost = { now: 0, goal: 0 }
  private bake: Bake | null = null
  /** Light worked out on an earlier visit. */
  private kept: DataTexture | null = null
  private view: HouseView = { level: null, room: null }
  /** The camera comes no farther away than this while it goes to a device. */
  private nearest = Infinity
  /** The visitor turned or moved the camera since the last flight: it stays where they put it. */
  private own = false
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
  private readonly touch: Touch
  /** How the house still turns after a swipe, in radians per second. */
  private readonly spin = { theta: 0, phi: 0 }
  /** What two fingers hold: the spot on the floor, and how the camera stood. */
  private held: { floor: Vector3 | null; at: Spherical; x: number; y: number } | null = null
  /** The camera was turned since the last frame. */
  private turned = false
  /** The kept picture is out of date. */
  private stale = true
  private readonly finish: Finish | null
  private readonly small: boolean
  private frames = 0
  private ratio: number
  private width = 1
  private height = 1

  constructor(private readonly canvas: HTMLCanvasElement, private readonly names: HTMLElement, private readonly model: HouseModel, private readonly events: HouseSceneEvents, private readonly calm: boolean, file: HouseDevices | null = null) {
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
    this.ratio = plain ? 0.5 : Math.min(window.devicePixelRatio, small ? 1.75 : 2)
    const season = seasonOf(new Date())
    this.house = new HouseBuilder(model, small ? 0.5 : 1, season)
    this.around = new Around3D(model, this.house.parts, plain ? 0.1 : small ? 0.45 : 1, season)
    const built = this.house.surfaces.build(Math.min(small ? 1024 : 2048, this.renderer.capabilities.maxTextureSize))
    this.atlas = built.atlas
    this.bakeGeometry = built.bake
    this.geometries.push(built.bake)

    for (const [name, geometry] of built.geometries) {
      this.solid(geometry, this.material(name), name)
      if (name !== 'glass') this.shell(geometry, name)
    }
    this.leaves = new Leaves(this.house.doors, model.levels.map((l) => l.floor))
    for (const [id, geometries] of built.pieces) {
      for (const [name, geometry] of geometries) {
        const meshes = [this.solid(geometry, this.material(name), name), ...(name === 'glass' ? [] : [this.shell(geometry, name)])]
        for (const mesh of meshes) {
          const group = this.leaves.hang(id, mesh)
          if (group !== null) this.scene.add(group)
        }
      }
    }
    for (const [name, geometry] of this.around.surfaces.build(64).geometries) this.solid(geometry, this.material(name, this.outer), name)
    this.scene.fog = new Fog('#ffffff', 50, 120)
    this.firmament = new Firmament(this.renderer, this.scene, this.house.parts.weather, model, plain ? 1024 : small ? 2048 : 4096)
    this.rain = new Rain(small)
    this.glow = new Glow(model)
    this.cars = new Cars(model.outside.cars, -0.03)
    this.scene.add(this.cars.group)
    this.scene.add(this.rain.drops, this.rain.flakes, this.glow.group)
    const walls = model.levels.flatMap((l) => l.walls.filter((w) => w.outer).flatMap((w) => [w.from, w.to]))
    const [xs, ys] = [walls.map((q) => q[0]), walls.map((q) => q[1])]
    const span = (list: number[], or: [number, number]): [number, number] => (list.length === 0 ? or : [Math.min(...list), Math.max(...list)])
    const [wx, wy] = [span(xs, model.outside.ground.x), span(ys, model.outside.ground.y)]
    const top = model.roof?.ridge[1] ?? 6
    this.finish = plain ? null : new Finish(this.renderer, wx, [-wy[1], -wy[0]])
    const along = ([a, b]: [number, number], steps: number): number[] => Array.from({ length: steps + 1 }, (_, i) => a + ((b - a) * i) / steps)
    this.walls = along(wx, 4).flatMap((x) => along(wy, 7).flatMap((y) => [1.2, top * 0.5].map((z): Point3 => [x, y, z])))
    this.rain.shelter(wx, [-wy[1], -wy[0]], top)
    this.spots = new Spots(model, this.house.parts.cut)
    this.daylight = new Daylight(model, this.house.parts.cut)
    this.scene.add(this.handles.group, this.spots.beams, this.spots.lamps)
    for (const mesh of [this.rain.drops, this.rain.flakes]) mesh.layers.set(LIVE)
    this.camera.layers.enable(LIVE)
    if (file !== null) this.furnish(file)

    this.controls = new OrbitControls(this.camera, canvas)
    this.controls.enableDamping = !calm
    this.controls.dampingFactor = 0.09
    this.controls.rotateSpeed = 0.75
    this.controls.zoomToCursor = false
    // Sliding goes over the floor, never up into the air: turning then keeps going around what is in the middle.
    this.controls.screenSpacePanning = false
    this.controls.minPolarAngle = 0.12
    this.controls.maxPolarAngle = 1.46
    const changed = (): void => {
      this.turned = true
      this.request()
    }
    const taken = (): void => {
      this.flight = null
      this.own = true
    }
    this.controls.addEventListener('change', changed)
    this.controls.addEventListener('start', taken)
    this.touch = new Touch(() => ({ width: this.width, height: this.height }), {
      turn: (across, down) => {
        this.steer(-across * TURN_ACROSS, -down * TILT_DOWN)
      },
      fling: (across, down) => {
        if (this.calm) return
        const limit = (v: number): number => Math.max(-4, Math.min(4, v))
        this.spin.theta = limit(-across * TURN_ACROSS)
        this.spin.phi = limit(-down * TILT_DOWN)
        this.request()
      },
      hold: (x, y) => {
        this.centre()
        this.held = { floor: this.under(x, y), at: this.spherical().at, x, y }
      },
      carry: (x, y, zoom, twist) => {
        this.carry(x, y, zoom, twist)
      },
    })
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
    if (this.cars.update(now.home)) this.shadowsDue = true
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
    this.streams.group.traverse((o) => {
      o.layers.set(LIVE)
    })
    this.streams.resize(this.width, this.height)
    this.devices.arrange(this.editing.on)
    this.reveal()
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

  /** Someone walks through the house and has landed on their feet. */
  private get walking(): Stroll | null {
    return this.stroll?.landed === true ? this.stroll : null
  }

  /** Shows the devices and lamps of what is open. */
  private reveal(): void {
    this.devices?.open(this.shownLevel(), this.walking?.where.level ?? null)
    this.spots.lamps.visible = this.walking !== null
    this.between()
  }

  /** The open level, or all of them in the cut house and for someone who walks. */
  private shownLevel(): number | 'all' | null {
    if (this.walking !== null) return 'all'
    return this.view.cut != null ? 'all' : this.view.level
  }

  private between(): void {
    const { level: at } = this.view
    this.spots.open(this.walking?.where.level ?? this.shownLevel())
    this.daylight.open(this.walking?.where.level ?? this.shownLevel())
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
    return this.rayAt(e.clientX - box.left, e.clientY - box.top)
  }

  /** The line of sight through a point of the picture, in pixels. */
  private rayAt(x: number, y: number): Raycaster['ray'] {
    const caster = new Raycaster()
    caster.setFromCamera(new Vector2((x / this.width) * 2 - 1, 1 - (y / this.height) * 2), this.camera)
    return caster.ray
  }

  /** Comes down to eye level: in the chosen room, or outside in front of the front door. */
  walk(): void {
    if (this.stroll !== null) return
    const { target } = this.spherical()
    this.view = { ...this.view, cut: null, device: null }
    this.slice(null)
    this.reveal()
    const map = new WalkMap(this.model, this.file?.devices)
    const start = map.start(this.view.level, this.view.room)
    const walker = new Walker(map, start, () => {
      this.turned = true
      this.request()
    })
    this.flight = null
    this.spin.theta = this.spin.phi = 0
    this.controls.enabled = false
    this.stroll = { walker, landed: false, where: map.where(start), from: { eye: this.camera.position.clone(), target }, start: performance.now(), length: 1700 }
    this.camera.clearViewOffset()
    walker.listen(this.canvas, this.names, (x, y) => {
      this.reach(x, y)
    })
    this.events.walked(this.stroll.where)
    this.request()
  }

  /** The joystick of someone who walks: right and ahead, from -1 to 1. */
  steerWalk(x: number, y: number): void {
    this.stroll?.walker.steer(x, y)
  }

  /** Back to the house from above, at the level where the walk ended. */
  leave(view: HouseView): void {
    if (this.stroll === null) return
    this.stroll.walker.leave()
    this.stroll = null
    this.leaves.meet(null)
    this.controls.enabled = true
    this.shadowsDue = true
    this.offset()
    if (this.now !== null) this.update(this.now)
    this.show(view)
  }

  /** One frame of a walk; true while the house itself moves. */
  private stride(stroll: Stroll, seconds: number, now: number): boolean {
    const { walker } = stroll
    if (!stroll.landed) {
      const t = this.calm ? 1 : Math.min(1, (now - stroll.start) / stroll.length)
      walker.see(this.camera, this.controls.target)
      const [eye, target] = [this.camera.position.clone(), this.controls.target.clone()]
      const k = ease(t)
      // From behind the house to the front door the way leads over the roof.
      const roof = (this.model.roof?.ridge[1] ?? 6) + 5
      const over = this.view.level === null ? stroll.from.eye.clone().add(eye).multiplyScalar(0.5).setY(Math.max(roof, stroll.from.eye.y) * 1.25) : stroll.from.eye.clone().lerp(eye, 0.5)
      this.camera.position.copy(stroll.from.eye).multiplyScalar((1 - k) * (1 - k)).addScaledVector(over, 2 * k * (1 - k)).addScaledVector(eye, k * k)
      this.controls.target.copy(stroll.from.target).lerp(target, k)
      if (t >= 1) {
        stroll.landed = true
        this.reveal()
        if (this.now !== null) this.update(this.now)
      }
      return true
    }
    if (walker.step(seconds)) this.turned = true
    const where = walker.map.where(walker.feet)
    const before = stroll.where
    if (where.level !== before.level || where.inside !== before.inside || (where.room !== before.room && (where.room !== null || !where.inside))) {
      stroll.where = where
      if (where.level !== before.level) {
        this.reveal()
        if (this.now !== null) this.update(this.now)
      }
      this.events.walked(where)
    }
    this.leaves.meet({ ...walker.feet, yaw: walker.yaw })
    walker.see(this.camera, this.controls.target)
    return false
  }

  /** Glides to the wide view of someone who walks, or back; true while it changes. */
  private focal(seconds: number): boolean {
    const goal = this.stroll === null ? VIEW_ANGLE : eyeAngle(this.width / this.height)
    const near = this.stroll === null && this.flight === null ? CLIP : CLOSE
    if (this.camera.fov === goal && this.camera.near === near) return false
    const next = this.calm ? goal : this.camera.fov + (goal - this.camera.fov) * (1 - Math.exp(-seconds * 4))
    this.camera.fov = Math.abs(goal - next) < 0.05 ? goal : next
    this.camera.near = near
    this.camera.updateProjectionMatrix()
    return true
  }

  /** What someone who walks can see and is close to. */
  private nearby(): { id: string; at: Point3; size: number }[] {
    const { walking: stroll } = this
    if (stroll === null) return []
    const { x, y, z } = this.camera.position
    const eye: Point3 = [x, -z, y]
    const { map } = stroll.walker
    const open = this.leaves.open
    const far = (at: Point3): number => Math.hypot(at[0] - eye[0], at[1] - eye[1], at[2] - eye[2])
    return (this.devices?.visible() ?? []).flatMap(({ id, at, device }) => (far(at) < (device.control === undefined ? NAMED : REACH) && !(isOutdoors(device) && isBehind(device, eye)) && map.sees(eye, at, open) ? [{ id, at, size: device.kind in appliances ? 0.5 : 0.16 }] : []))
  }

  /** A tap of someone who walks: the device there, or the one that a lamp in the ceiling listens to. */
  private reach(x: number, y: number): void {
    const { walking: stroll } = this
    if (stroll === null) return
    const { x: ex, y: ey, z: ez } = this.camera.position
    const eye: Point3 = [ex, -ez, ey]
    const lamps = this.spots.hanging(stroll.where.level).flatMap(({ entity, at }) => {
      const device = this.file?.devices.find((d) => d.entities.state === entity)
      const below: Point3 = [at[0], at[1], at[2] - 0.05]
      return device !== undefined && Math.hypot(at[0] - ex, at[1] + ez, at[2] - ey) < REACH && stroll.walker.map.sees(eye, below, this.leaves.open) ? [{ id: device.id, at: below, size: 0.12 }] : []
    })
    const pixels = this.height / (2 * Math.tan((this.camera.fov * Math.PI) / 360))
    const hits = [...this.nearby(), ...lamps].flatMap(({ id, at, size }) => {
      const q = this.onScreen(at)
      const away = q.visible ? Math.hypot(q.x - x, q.y - y) : Infinity
      const wide = Math.max(NEAR_DEVICE, (size * pixels) / Math.max(0.3, Math.hypot(at[0] - ex, at[1] + ez, at[2] - ey)))
      return away < wide ? [{ id, off: away / wide }] : []
    })
    const hit = hits.sort((a, b) => a.off - b.off)[0]
    this.events.tap(hit === undefined ? null : `device:${hit.id}`)
  }

  /** Shows another level or room; the camera flies there. */
  show(view: HouseView, from?: 'front' | 'back'): void {
    const before = this.view
    this.view = view
    // Closing the panel of a device moves nothing.
    if (before.device != null && view.device == null && before.level === view.level && before.room === view.room && (before.cut ?? null) === (view.cut ?? null) && from === undefined) {
      this.own = true
      return
    }
    this.nearest = view.device == null ? Infinity : this.spherical().at.radius
    this.own = false
    this.slice(view.cut ?? null)
    this.reveal()
    this.hold()
    // An open floor is only readable from above.
    this.controls.maxPolarAngle = view.level === null ? 1.5 : 1.12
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

  /** Takes the side of the house away, up to the inside of the outer wall. */
  private slice(side: -1 | 1 | null): void {
    const { uCut } = this.house.parts.cut
    if (uCut.value.x === (side ?? 0)) return
    const xs = this.model.levels.flatMap((l) => l.rooms.flatMap((r) => r.outline.map((p) => p[0])))
    uCut.value.set(side ?? 0, side === 1 ? Math.min(...xs.filter((x) => x > Math.max(...xs) - 0.15)) - 0.023 : Math.max(...xs.filter((x) => x < Math.min(...xs) + 0.15)) + 0.023)
    // A wall that is cut through is seen from the inside too.
    for (const [name, material] of [...this.materials, ...this.outer]) {
      if (surfaceOf(name) !== 'solid') continue
      material.side = side === null ? FrontSide : DoubleSide
      material.needsUpdate = true
    }
    // Only a little to the left and right: from behind there is nothing to see.
    const middle = ((side ?? 1) * Math.PI) / 2
    this.controls.minAzimuthAngle = side === null ? -Infinity : middle - 0.9
    this.controls.maxAzimuthAngle = side === null ? Infinity : middle + 0.9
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
    const first = this.width === 1
    const turned = this.width < this.height !== width < height
    this.width = width
    this.height = height
    this.insets = insets
    this.renderer.setPixelRatio(this.ratio)
    this.renderer.setSize(width, height, false)
    this.camera.aspect = width / height
    this.streams?.resize(width, height)
    if (this.stroll !== null) {
      this.camera.updateProjectionMatrix()
      this.request()
      return
    }
    this.offset()
    if (first || turned || (this.flight === null && !this.own)) this.jump()
    // A panel that opens during a flight changes where it ends.
    else if (this.flight !== null) {
      const goal = this.goal()
      goal.at.theta = turn(this.flight.from.at.theta, goal.at.theta)
      this.flight.to = goal
    }
    this.request()
  }

  /** The house sits in the middle of the free space, not behind a panel. */
  private offset(): void {
    const { width, height, insets } = this
    this.camera.setViewOffset(width, height, (insets.right - insets.left) / 2, (insets.bottom - insets.top) / 2, width, height)
  }

  /** Rotates or zooms by a step, for the keyboard. */
  nudge(turnBy: number, tiltBy: number, zoomBy: number): void {
    const { target, at } = this.spherical()
    at.theta += turnBy
    at.phi += tiltBy
    at.radius *= zoomBy
    this.flight = null
    this.own = true
    this.place(target, at)
    this.request()
  }

  dispose(): void {
    this.disposed = true
    this.stroll?.walker.leave()
    cancelAnimationFrame(this.frame)
    this.cleanup.forEach((run) => {
      run()
    })
    this.controls.dispose()
    this.bake?.dispose()
    this.kept?.dispose()
    this.firmament.dispose()
    this.rain.dispose()
    this.glow.dispose()
    this.spots.dispose()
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
    this.finish?.dispose()
    this.cars.dispose()
    this.renderer.dispose()
    this.renderer.forceContextLoss()
  }

  /** One mesh per material, with a shadow that follows the moving parts. */
  private solid(geometry: BufferGeometry, material: MeshStandardMaterial, name: SurfaceName): Mesh {
    const mesh = new Mesh(geometry, material)
    const foliage = isCard(name) || name === 'leaves' || name === 'blossom' || name === 'petals' || name === 'grass'
    mesh.frustumCulled = false
    mesh.receiveShadow = true
    mesh.castShadow = name !== 'glass' && name !== 'grass'
    const depth = new MeshDepthMaterial({ side: foliage ? DoubleSide : BackSide })
    this.house.parts.attach(depth, isCard(name) ? 'card-shade' : 'shade')
    if (isCard(name)) this.holes.set(name, [...(this.holes.get(name) ?? []), depth])
    mesh.customDepthMaterial = depth
    this.cleanup.push(() => {
      depth.dispose()
    })
    this.geometries.push(geometry)
    this.scene.add(mesh)
    return mesh
  }

  private colour(name: Exclude<SurfaceName, CardName>): string {
    if (name === 'bark') return '#6f6353'
    // A wall that is cut through is dark, as on a drawing: then the rooms stand out and not the walls.
    if (name === 'cap') return '#47413d'
    if (name === 'petals') return '#ffffff'
    const known = name === 'slabs' ? 'concrete' : name
    return this.model.colours[known] ?? defaultColours[known]
  }

  private material(name: SurfaceName, set = this.materials): MeshStandardMaterial {
    const known = set.get(name)
    if (known !== undefined) return known
    const colour = isCard(name) ? '#ffffff' : this.colour(name)
    const material = new MeshStandardMaterial({ color: colour, roughness: isCard(name) || isInner(name) ? 0.9 : (roughness[name] ?? 0.85), metalness: isCard(name) || isInner(name) ? 0 : (metalness[name] ?? 0) })
    if (name === 'glass') {
      material.transparent = true
      material.opacity = GLASS
      material.depthWrite = false
      material.envMapIntensity = 1.7
    }
    if (isCard(name) || name === 'leaves' || name === 'blossom' || name === 'petals' || name === 'grass') material.side = DoubleSide
    this.house.parts.attach(material, surfaceOf(name))
    set.set(name, material)
    return material
  }

  /** A copy that only fills the depth, so a see-through house shows its nearest side and not every wall behind it. */
  private shell(geometry: BufferGeometry, name: SurfaceName): Mesh {
    const material = new MeshDepthMaterial({ colorWrite: false })
    this.house.parts.attach(material, surfaceOf(name))
    const mesh = new Mesh(geometry, material)
    mesh.frustumCulled = false
    mesh.renderOrder = -1
    mesh.visible = false
    this.shells.push(mesh)
    this.scene.add(mesh)
    return mesh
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
      if (isCard(name)) {
        this.dress(name, drawCard(name, seeded(cardNames.indexOf(name) + 3), anisotropy))
        continue
      }
      const textures = drawSurface(name, this.colour(name), anisotropy)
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
    this.aim(true)
    this.firmament.step(0, true, this.view.level !== null)
    // All programs at once and in the background, instead of one by one in the first frame.
    await this.renderer.compileAsync(this.scene, this.camera)
    if (this.isGone()) return
    this.ready = true
    this.request()
  }

  /** Puts the drawing on the cards, and its holes in their shadow. */
  private dress(name: CardName, map: DataTexture | null): void {
    if (map === null) return
    for (const material of [this.materials.get(name), this.outer.get(name), ...(this.holes.get(name) ?? [])]) {
      if (material === undefined) continue
      material.map = map
      material.alphaTest = 0.3
      material.needsUpdate = true
    }
  }

  private isGone(): boolean {
    return this.disposed || this.lost
  }

  private async bakeLight(): Promise<void> {
    this.firmament.reset()
    this.bake?.dispose()
    this.bake = null
    // The name of this file changes with every version of the code, so light of an older version is never used.
    const key = await fingerprint(JSON.stringify([this.model, this.atlas, import.meta.url]))
    const kept = key === null ? null : await readKept('light', key)
    if (this.isGone()) return
    if (kept?.length === this.atlas * this.atlas) {
      this.kept?.dispose()
      const light = new DataTexture(kept, this.atlas, this.atlas, RedFormat)
      light.magFilter = light.minFilter = LinearFilter
      light.needsUpdate = true
      this.kept = light
      this.shade(light)
      return
    }
    this.bake = createBake(this.renderer, this.bakeGeometry, this.atlas, [...this.model.levels.map((_, i) => i), OUTSIDE])
    while (!this.isGone() && this.bake.step(12)) await new Promise((resolve) => setTimeout(resolve))
    if (this.isGone()) return
    this.shade(this.bake.texture)
    if (key !== null) void this.bake.read().then((light) => keep('light', key, light.buffer)).catch(() => undefined)
  }

  private shade(light: Texture): void {
    light.channel = 1
    for (const material of this.materials.values()) {
      material.aoMap = light
      material.needsUpdate = true
    }
  }

  private listen(): void {
    const { canvas, names } = this
    let down: { x: number; y: number; at: number; id: number } | null = null
    const press = (e: PointerEvent): void => {
      down = e.isPrimary && this.stroll === null ? { x: e.clientX, y: e.clientY, at: performance.now(), id: e.pointerId } : null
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
    // Fingers have their own rules (`touch.ts`); the mouse stays with the camera controls.
    const place = (e: PointerEvent): [number, number] => {
      const box = canvas.getBoundingClientRect()
      return [e.clientX - box.left, e.clientY - box.top]
    }
    const land = (e: PointerEvent): void => {
      if (e.pointerType !== 'touch' || this.grip !== null || this.stroll !== null) return
      this.controls.enabled = false
      this.spin.theta = 0
      this.spin.phi = 0
      if (e.isPrimary) this.touch.reset()
      this.touch.down(e.pointerId, ...place(e), e.timeStamp)
    }
    const slide = (e: PointerEvent): void => {
      if (e.pointerType === 'touch') this.touch.move(e.pointerId, ...place(e), e.timeStamp)
    }
    const lift = (e: PointerEvent): void => {
      if (e.pointerType !== 'touch') return
      this.touch.up(e.pointerId, e.timeStamp)
      if (!this.touch.busy) this.controls.enabled = this.stroll === null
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
    // A finger may just as well start on a name in the picture. That can disappear on the way, so the rest is heard on the window.
    for (const surface of [canvas, names]) surface.addEventListener('pointerdown', land, true)
    window.addEventListener('pointermove', slide, true)
    window.addEventListener('pointerup', lift, true)
    window.addEventListener('pointercancel', lift, true)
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
      for (const surface of [canvas, names]) surface.removeEventListener('pointerdown', land, true)
      window.removeEventListener('pointermove', slide, true)
      window.removeEventListener('pointerup', lift, true)
      window.removeEventListener('pointercancel', lift, true)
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
    const device = this.view.device == null ? undefined : this.file?.devices.find((d) => d.id === this.view.device && d.placed)
    if (device !== undefined && open !== undefined) {
      const [x, y, z] = device.at
      for (const dx of [-NEAR, NEAR]) for (const dy of [-NEAR, NEAR]) for (const dz of [-0.6, 0.6]) push(x + dx, y + dy, open.floor + z + dz)
      return points
    }
    if (room !== undefined && open !== undefined) {
      for (const [x, y] of room.outline) {
        push(x, y, open.floor - 0.2)
        push(x, y, open.floor + 1.2)
      }
      return points
    }
    if (open !== undefined) {
      for (const [x, y] of mainRooms(open, this.model.levels[(level ?? 0) + 1]).flatMap((r) => r.outline)) {
        push(x, y, open.floor)
        push(x, y, open.floor + open.ceiling * 0.6)
      }
      return points
    }
    const { ground } = this.model.outside
    if (this.view.cut != null) {
      const all = this.model.levels.flatMap((l) => l.rooms.flatMap((r) => r.outline))
      for (const [x, y] of all) push(x, y, 0)
    } else {
      for (const x of ground.x) for (const y of ground.y) push(x, y, -0.5)
    }
    const { roof } = this.model
    if (roof !== undefined) for (const x of roof.x) push(x, roof.ridge[0], roof.ridge[1] + 0.6)
    return points
  }

  /** How steep to look into the chosen room: the smaller it is, the more from above, or its own walls hide it. */
  private over(): number {
    const outline = this.room()?.outline ?? []
    const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
    return Math.min(0.72, Math.max(0.24, 0.33 * Math.min(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys))))
  }

  private goal(): { target: Vector3; at: Spherical } {
    const points = this.focus()
    const low = points.reduce((a, b) => a.clone().min(b), points[0]?.clone() ?? new Vector3())
    const high = points.reduce((a, b) => a.clone().max(b), points[0]?.clone() ?? new Vector3())
    const front = this.controls.object.userData.side === 'front'
    const outside = this.view.level === null
    const cut = this.view.cut ?? null
    const portrait = this.width < this.height
    const theta = cut !== null ? (cut * Math.PI) / 2 - cut * 0.12 : (front && outside ? Math.PI : 0) + (outside ? -0.62 : -0.42)
    const phi = cut !== null ? 1.4 : outside ? 1.08 : this.view.room !== null ? this.over() : portrait ? 0.5 : 0.62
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
    return { target, at: new Spherical(Math.min(this.nearest, Math.max(this.view.room === null || this.view.device != null ? 0 : ROOM_NEAR, radius) * (this.view.device != null ? 1 : this.view.room === null ? 1.02 : 1.04)), phi, theta) }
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

  /** Turns and tilts around the middle of the picture. */
  private steer(theta: number, phi: number): void {
    this.flight = null
    this.own = true
    this.centre()
    const { target, at } = this.spherical()
    at.theta = Math.min(this.controls.maxAzimuthAngle, Math.max(this.controls.minAzimuthAngle, at.theta + theta))
    at.phi += phi
    this.place(target, at)
    this.turned = true
    this.request()
  }

  /** Moves so that the floor between the two fingers stays between them, nearer or further and turned along. */
  private carry(x: number, y: number, zoom: number, twist: number): void {
    const { held } = this
    if (held === null) return
    this.flight = null
    this.own = true
    const { target } = this.spherical()
    const at = held.at.clone()
    at.radius = Math.min(this.controls.maxDistance, Math.max(this.controls.minDistance, at.radius / zoom))
    at.theta = Math.min(this.controls.maxAzimuthAngle, Math.max(this.controls.minAzimuthAngle, at.theta + twist))
    this.place(target, at)
    const now = held.floor === null ? null : this.under(x, y)
    if (held.floor !== null && now !== null) target.add(held.floor).sub(now)
    else {
      // Looking almost level there is no floor under the fingers: then slide as far as the fingers did.
      const size = (2 * Math.tan((VIEW_ANGLE * Math.PI) / 360) * at.radius) / this.height
      const [dx, dy] = [(x - held.x) * size, (y - held.y) * size]
      target.x -= dx * Math.cos(at.theta) + dy * Math.sin(at.theta)
      target.z -= dy * Math.cos(at.theta) - dx * Math.sin(at.theta)
    }
    held.x = x
    held.y = y
    this.place(this.overHouse(target), at)
    this.turned = true
    this.request()
  }

  /** Height of what one turns around and slides over. */
  private deck(): number {
    const open = this.view.level === null ? undefined : this.model.levels[this.view.level]
    return open === undefined ? 2.4 : open.floor + 0.5
  }

  /** The spot on the floor under a point of the screen; null when the view passes over it. */
  private under(x: number, y: number): Vector3 | null {
    this.camera.updateMatrixWorld()
    const hit = this.rayAt(x, y).intersectPlane(new Plane(new Vector3(0, 1, 0), -this.deck()), new Vector3())
    return hit === null || hit.distanceTo(this.camera.position) > this.spherical().at.radius * 2.5 ? null : hit
  }

  /** Puts the turning point on the floor in the middle of the picture. The picture itself does not change. */
  private centre(): void {
    const { target, at } = this.spherical()
    const ahead = target.clone().sub(this.camera.position).normalize()
    if (ahead.y > -0.15) return
    const far = (this.deck() - this.camera.position.y) / ahead.y
    if (far < at.radius * 0.4 || far > at.radius * 2) return
    this.controls.target.copy(this.camera.position).addScaledVector(ahead, far)
  }

  /** The middle of the picture stays over the open floor, or over the plot, so the house never gets lost. */
  private overHouse(target: Vector3): Vector3 {
    const open = this.view.level === null ? undefined : this.model.levels[this.view.level]
    const { ground } = this.model.outside
    const points = open?.rooms.flatMap((r) => r.outline) ?? []
    const [x, y] = open === undefined ? [ground.x, ground.y] : [points.map((p) => p[0]), points.map((p) => p[1])]
    target.x = Math.min(Math.max(...x), Math.max(Math.min(...x), target.x))
    target.z = Math.min(-Math.min(...y), Math.max(-Math.max(...y), target.z))
    return target
  }

  /** Keeps the visitor on the plot and out of the walls. */
  private guard(): void {
    const { target } = this.controls
    const open = this.view.level === null ? undefined : this.model.levels[this.view.level]
    const before = target.clone()
    this.overHouse(target)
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

  /** Rises above the houses across the street when they come between the viewer and the house. They stay whole. */
  private rise(): boolean {
    if (this.view.cut != null) return false
    if (this.camera.position.equals(this.checked)) return false
    const { target } = this.controls
    const at = new Spherical().setFromVector3(this.camera.position.clone().sub(target))
    // Only what lies in the direction of the viewer can come in between.
    const reach = Math.hypot(this.camera.position.x - target.x, this.camera.position.z - target.z)
    const [px, py] = [Math.sin(at.theta), -Math.cos(at.theta)]
    const houses = this.around.asides.flatMap((a) => {
      if (a.eave === null || a.attached) return []
      const walls = a.walls.filter((w, i) => {
        const spot = a.spots[i]
        if (spot === undefined) return false
        const [dx, dy] = [spot.at[0] - target.x, spot.at[1] + target.z]
        const along = dx * px + dy * py
        return along > -spot.radius && along < reach + spot.radius + 2 && Math.abs(dx * py - dy * px) < spot.radius + 12
      })
      return walls.length === 0 ? [] : [{ ...a, walls }]
    })
    const points = this.walls.filter((_, i) => i % 5 === 0)
    const eye = new Vector3()
    const start = at.phi
    const covered = (): boolean => {
      eye.setFromSpherical(at).add(target)
      const from: Point3 = [eye.x, -eye.z, eye.y]
      return houses.some((a) => this.within(a, eye) || points.filter((p) => blocks(a, from, p)).length > points.length * MAY_HIDE)
    }
    while (at.phi > this.controls.minPolarAngle + 0.02 && covered()) at.phi -= 0.02
    if (at.phi === start) {
      this.checked.copy(this.camera.position)
      return false
    }
    if (!this.calm && start - at.phi > 0.02) at.phi = start + (at.phi - start) * 0.18
    this.camera.position.setFromSpherical(at).add(target)
    return true
  }

  /** Decides per part how it stands in this view: lifted, cut open or whole. */
  private aim(jump: boolean): boolean {
    const { parts, result } = this.house
    // For someone who walks the house is whole, with its roof and ceilings.
    const { walking } = this
    const level = walking === null ? this.view.level : null
    const gone = level !== null
    const eye = this.camera.position
    const facing = (w: WallPart): boolean => {
      if (w.out === null) return false
      return (eye.x - w.middle[0]) * w.out[0] + (-eye.z - w.middle[1]) * w.out[1] > 0
    }
    const stands = (w: WallPart): Partial<Part> => {
      if (level === null || w.level < level) return {}
      if (w.level > level) return { fade: 0, lift: 2.2 }
      if (w.out === null) return { cut: Math.min(w.top, w.floor + INNER_WALL) }
      return facing(w) ? { cut: Math.min(w.top, w.floor + LOW_WALL) } : {}
    }
    for (const w of result.walls) parts.aim(w.part, stands(w), w.top)
    for (const s of result.shades) parts.aim(s.part, { ...stands(s.wall), ...(s.open === (this.now?.open ?? true) ? {} : { fade: 0 }) }, s.wall.top)
    result.levels.forEach((part, i) => {
      parts.aim(part, level !== null && i > level ? { fade: 0, lift: 2.2 } : {}, 0)
    })
    for (const c of result.covers) parts.aim(c.part, level !== null && c.level > level ? { fade: 0, lift: 3 } : {}, 0)
    parts.aim(result.ceiling, walking === null ? { fade: 0 } : {}, 0)
    parts.aim(result.neighbours, gone ? { fade: 0 } : {}, 0)
    const tall = level === null ? undefined : this.model.levels[level]
    for (const item of result.tall) parts.aim(item.part, tall === undefined || item.top < tall.floor + 1.5 ? {} : { cut: tall.floor + LOW_WALL }, item.top)
    for (const f of result.fences) parts.aim(f.part, level === 0 && facing(f) ? { cut: 0.3 } : {}, f.top)
    for (const a of this.around.asides) {
      if (this.view.cut != null) {
        // What is built against the open side would lie in front of the rooms.
        if (a.attached && a.walls.some((w) => w.ring.every(([x]) => (x - this.house.parts.cut.uCut.value.y) * (this.view.cut ?? 1) > -0.3))) {
          parts.aim(a.part, { fade: 0 }, a.eave ?? 0)
          continue
        }
        parts.aim(a.part, a.eave === null && this.within(a) ? { fade: 0, shade: true } : a.eave !== null && !a.attached && this.within(a) ? { cut: LOW_WALL } : {}, a.eave ?? 0)
        continue
      }
      if (a.eave === null) {
        const away = walking !== null ? false : a.keep && !gone ? this.within(a) : this.hides(a)
        parts.aim(a.part, { fade: away ? 0 : 1, shade: true }, 0)
        continue
      }
      // Houses always stay whole: the viewer rises above them. Only next door is cut open, at the height of the open floor.
      const open = walking === null && a.attached && (tall !== undefined || this.within(a))
      parts.aim(a.part, open ? { cut: Math.min(a.eave, (tall?.floor ?? 0) + LOW_WALL) } : {}, a.eave)
    }
    return parts.step(jump ? 1 : Math.min(0.05, (performance.now() - this.last) / 1000), jump || this.calm)
  }

  /** Whether the viewer is in or right next to something around the plot. */
  private within(aside: Aside, eye = this.camera.position): boolean {
    if (aside.walls.length > 0) return eye.y < aside.top + 1.5 && aside.walls.some((w) => contains(w.near, [eye.x, -eye.z]))
    return aside.spots.some(({ at, radius }) => Math.hypot(eye.x - at[0], -eye.z - at[1]) < radius + 2 && eye.y < aside.top + 1.5)
  }

  /** Whether a tree stands between the viewer and the house, or around the viewer. */
  private hides(aside: Aside): boolean {
    const eye = this.camera.position
    const [ex, ey] = [eye.x, -eye.z]
    if (this.within(aside)) return true
    return aside.spots.some(({ at, radius }) =>
      this.walls.some(([x, y, z]) => {
        const [dx, dy] = [x - ex, y - ey]
        const t = ((at[0] - ex) * dx + (at[1] - ey) * dy) / Math.max(0.01, dx * dx + dy * dy)
        // Looking down, a line that passes over the middle of a crown can still go through its far side.
        const far = Math.min(1, t + (radius * 0.8) / Math.max(0.1, Math.hypot(dx, dy)))
        return t > 0 && t < 0.96 && Math.hypot(ex + dx * t - at[0], ey + dy * t - at[1]) < radius * 0.92 && eye.y + (z - eye.y) * far < aside.top
      }),
    )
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
  private alive(now: number): boolean {
    const pulsing = this.devices?.advance(now / 1000) ?? false
    return !this.calm && (pulsing || (this.streams?.running ?? false) || this.firmament.moves(!this.small))
  }

  private tick(): void {
    if (!this.ready || this.lost || document.visibilityState !== 'visible') return
    const now = performance.now()
    if (this.turned) this.idle = false
    // Only the running lights ask for this frame: skip every other one.
    if (this.idle && now - this.last < CALM_FRAME_MS - 4) {
      this.again()
      return
    }
    const seconds = Math.min(0.1, (now - this.last) / 1000)
    let busy = this.haunt(seconds, this.calm)
    if (this.leaves.step(seconds, this.calm)) busy = true
    if (this.stroll !== null) {
      if (this.stride(this.stroll, seconds, now)) busy = true
      this.camera.lookAt(this.controls.target)
    } else if (this.flight !== null) {
      const { from, to, start, length } = this.flight
      const t = Math.min(1, (now - start) / length)
      const k = ease(t)
      const mixed = new Spherical(from.at.radius + (to.at.radius - from.at.radius) * k, from.at.phi + (to.at.phi - from.at.phi) * k, from.at.theta + (to.at.theta - from.at.theta) * k)
      this.place(from.target.clone().lerp(to.target, k), mixed)
      if (t >= 1) this.flight = null
      busy = true
    } else {
      if (Math.abs(this.spin.theta) + Math.abs(this.spin.phi) > 0.02) {
        this.steer(this.spin.theta * seconds, this.spin.phi * seconds)
        const slower = Math.exp(-5.5 * seconds)
        this.spin.theta *= slower
        this.spin.phi *= slower
      }
      this.controls.update()
      this.guard()
      if (this.rise()) busy = true
      this.camera.lookAt(this.controls.target)
    }
    if (this.focal(seconds)) this.turned = true
    if (this.aim(false)) busy = true
    const inside = this.walking?.where.inside === true
    if (this.indoors !== Number(inside)) {
      const next = this.indoors + (Number(inside) - this.indoors) * (1 - Math.exp(-seconds * 5))
      this.indoors = this.calm || Math.abs(Number(inside) - next) < 0.01 ? Number(inside) : next
      this.material('glass').opacity = GLASS + (CLEAR - GLASS) * this.indoors
      this.turned = true
    }
    const { turned } = this
    this.turned = false
    const sky = this.firmament.step(seconds, this.calm || !this.shown, this.opened())
    if (this.firmament.haze !== this.haze) {
      this.haze = this.firmament.haze
      this.events.haze(this.haze)
    }
    this.firmament.follow(this.camera, this.controls.target)
    // Around an open floor the evening stays dark, so the floor itself stands out.
    this.house.parts.cut.uOpen.value = this.firmament.night * (this.walking !== null ? MOONLIT * this.indoors : this.opened() ? 1 : 0)
    this.spots.night(this.firmament.night)
    this.daylight.shine(this.firmament.skylight, 1 - this.firmament.night, this.opened())
    this.glow.night(this.opened() ? 0 : this.firmament.night * (this.walking === null ? 1 : PANE))
    this.rain.update(this.firmament.air, this.firmament.wind, 1 - 0.72 * this.firmament.night, this.house.parts.weather.uTime.value, this.calm ? 0 : seconds, this.controls.target, this.camera, this.renderer.domElement.height)
    // Shadows only change when the light, a wall or a roof moves, or once after that.
    this.frames++
    const often = !this.small || this.frames % SHADOW_FRAMES === 0
    const moves = busy || sky
    if (moves ? often : this.shadowsDue) this.renderer.shadowMap.needsUpdate = true
    this.shadowsDue = moves
    if (!this.calm) this.streams?.advance(seconds)
    const alive = this.alive(now)
    if (this.editing.on) this.handles.fit(this.camera)
    // The streams come once the house itself is drawn, never on their own.
    if (this.streams !== null) this.streams.group.visible = this.shown && this.walking === null
    // Nobody turns the house and no leaf moves: it is drawn once, and then only the running lights.
    const rests = this.finish !== null && !busy && !sky && !turned && (this.small || !this.firmament.moves(true))
    if (!rests || this.stale) {
      this.draw(!rests)
      this.labels()
    } else this.finish.show(this.scene, this.camera)
    this.stale = !rests
    if (!this.shown) {
      if (this.streams !== null) this.streams.group.visible = true
      this.request()
      this.events.ready()
    }
    this.pace(now, busy || turned)
    this.moving = busy || turned
    this.shown = true
    this.last = now
    // A turn of the camera comes in as an event and draws at full pace.
    this.idle = !busy && !sky && !turned && alive
    if (busy || sky || turned || alive) this.again()
  }

  /** The viewer looks into the rooms: on an open floor, in the cut house, or standing in one. */
  private opened(): boolean {
    return this.walking === null ? this.shownLevel() !== null : this.walking.where.inside
  }

  /** The whole picture. */
  private draw(quick: boolean): void {
    if (this.finish === null) {
      this.renderer.render(this.scene, this.camera)
      return
    }
    this.finish.take(this.scene, this.camera, { night: this.firmament.night, open: this.walking === null && this.opened(), indoors: this.indoors, solid: 1 - this.ghost.now }, quick)
    this.finish.show(this.scene, this.camera)
  }

  /** Lowers the resolution when the device cannot keep up. */
  private pace(now: number, busy: boolean): void {
    const took = now - this.last
    if (!busy || !this.moving || took > 250) return
    this.slow = took > SLOW_MS ? this.slow + 1 : Math.max(0, this.slow - 1)
    // Never below this: a coarse picture is worse than a slightly slower one.
    const least = Math.min(window.devicePixelRatio, 1.25)
    if (this.slow < 12 || this.ratio <= least) return
    this.slow = 0
    this.ratio = Math.max(least, this.ratio * 0.85)
    this.renderer.setPixelRatio(this.ratio)
    this.renderer.setSize(this.width, this.height, false)
  }

  private labels(): void {
    if (this.stroll !== null) {
      this.events.labels(this.nearby().map(({ id, at }) => ({ id: `device:${id}`, ...this.onScreen(at) })))
      return
    }
    const level = this.view.level === null ? undefined : this.model.levels[this.view.level]
    const labels: Label[] = []
    for (const room of level?.rooms ?? []) {
      const { centre } = roomSize(room)
      labels.push({ id: `room:${room.id}`, ...this.onScreen([centre[0], centre[1], (level?.floor ?? 0) + 0.1]) })
    }
    const { x: side, y: at } = this.house.parts.cut.uCut.value
    // Of the cut house only the rooms at the cut have their name.
    if (side !== 0) for (const l of this.model.levels) {
      for (const room of l.rooms) {
        if (!room.outline.some(([x]) => Math.abs(x - at) < 0.4)) continue
        labels.push({ id: `room:${room.id}`, ...this.onScreen([at, roomSize(room).centre[1], l.floor + 1.9]) })
      }
    }
    const { x, y, z } = this.camera.position
    for (const d of this.devices?.visible() ?? []) {
      const spot = this.onScreen(d.at)
      labels.push({ id: `device:${d.id}`, ...spot, visible: spot.visible && !(isOutdoors(d.device) && isBehind(d.device, [x, -z, y])) })
    }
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

const isInner = (name: SurfaceName): name is InnerName => name === 'bark' || name === 'slabs' || name === 'cap' || name === 'petals'
/** Closer than this a small room no longer shows where it is. */
const ROOM_NEAR = 4.2
/** How much of the house the houses across the street may cover before the viewer rises above them. */
const MAY_HIDE = 0.2
/** Large enough to be tapped anywhere. */
const appliances = { fridge: 0, freezer: 0, washer: 0, dishwasher: 0, oven: 0, boiler: 0 }
const isCard = (name: SurfaceName): name is CardName => (cardNames as readonly string[]).includes(name)

function surfaceOf(name: SurfaceName): Surface {
  return isCard(name) ? 'card' : name === 'leaves' || name === 'blossom' || name === 'petals' ? 'leaf' : name === 'grass' ? 'blade' : name === 'glass' ? 'glass' : 'solid'
}
