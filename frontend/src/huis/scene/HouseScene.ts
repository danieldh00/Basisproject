import {
  NeutralToneMapping, BackSide, Color, DirectionalLight, DoubleSide, Mesh, MeshDepthMaterial, MeshStandardMaterial, PCFShadowMap, PerspectiveCamera, Plane, PlaneGeometry,
  PMREMGenerator, Raycaster, Scene, ShaderMaterial, ShadowMaterial, SphereGeometry, Spherical, SRGBColorSpace, Vector2, Vector3, WebGLRenderer,
  type BufferGeometry, type WebGLRenderTarget,
} from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'

import { contains, roomSize } from '../model/rooms'
import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { routes } from '../model/routes'
import type { HouseModel, MaterialName, Point3, Room } from '../model/schema'
import { createBake, type Bake } from './bake'
import { Devices, toScene } from './devices'
import { HouseBuilder, type WallPart } from './house'
import { Streams, type StreamNow } from './streams'
import { OUTSIDE } from './surfaces'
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
export interface HouseSceneEvents {
  ready: () => void
  /** Where rooms, devices and streams are on the screen; ids look like `room:hal`, `device:lamp` or `stream:solar`. */
  labels: (labels: Label[]) => void
  /** What was tapped, with the same kind of id; null for nothing. */
  tap: (id: string | null) => void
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
  metal: 0.35, solar: 0.22, wood: 0.6, cabinet: 0.55, worktop: 0.25, leaves: 0.75, blossom: 0.8,
}
const metalness: Partial<Record<MaterialName, number>> = { metal: 0.8, corrugated: 0.15, solar: 0 }

const ease = (t: number): number => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2)
/** Shortest way round. */
const turn = (from: number, to: number): number => from + (((((to - from) % (Math.PI * 2)) + Math.PI * 3) % (Math.PI * 2)) - Math.PI)

export class HouseScene {
  private readonly renderer: WebGLRenderer
  private readonly scene = new Scene()
  private readonly camera = new PerspectiveCamera(VIEW_ANGLE, 1, 0.3, 400)
  private readonly controls: OrbitControls
  private readonly house: HouseBuilder
  private readonly materials = new Map<MaterialName, MeshStandardMaterial>()
  private readonly geometries: BufferGeometry[] = []
  private readonly sun = new DirectionalLight('#fff2e0', 2.75)
  private readonly atlas: number
  private readonly bakeGeometry: BufferGeometry
  private readonly cleanup: (() => void)[] = []
  private readonly devices: Devices | null
  private readonly streams: Streams | null
  private readonly shells: Mesh[] = []
  private ghost = { now: 0, goal: 0 }
  private bake: Bake | null = null
  private sky: WebGLRenderTarget | null = null
  private view: HouseView = { level: null, room: null }
  private insets: Insets = { top: 0, right: 0, bottom: 0, left: 0 }
  private flight: { from: { target: Vector3; at: Spherical }; to: { target: Vector3; at: Spherical }; start: number; length: number } | null = null
  private frame = 0
  private last = 0
  private ready = false
  private disposed = false
  private lost = false
  private moving = false
  private idle = false
  private shadowsDue = true
  private slow = 0
  private ratio: number
  private width = 1
  private height = 1

  constructor(private readonly canvas: HTMLCanvasElement, private readonly model: HouseModel, private readonly events: HouseSceneEvents, private readonly calm: boolean, file: HouseDevices | null = null) {
    const small = Math.min(window.screen.width, window.screen.height) < 700
    this.renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' })
    this.renderer.outputColorSpace = SRGBColorSpace
    this.renderer.toneMapping = NeutralToneMapping
    this.renderer.toneMappingExposure = 0.84
    this.renderer.shadowMap.enabled = true
    this.renderer.shadowMap.type = PCFShadowMap
    this.renderer.shadowMap.autoUpdate = false
    this.ratio = Math.min(window.devicePixelRatio, 2)
    this.house = new HouseBuilder(model, small ? 0.5 : 1)
    const built = this.house.surfaces.build(Math.min(small ? 1024 : 2048, this.renderer.capabilities.maxTextureSize))
    this.atlas = built.atlas
    this.bakeGeometry = built.bake
    this.geometries.push(built.bake)

    for (const [name, geometry] of built.geometries) {
      const mesh = new Mesh(geometry, this.material(name))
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
      if (name !== 'glass') this.shell(geometry)
    }
    this.devices = file === null ? null : new Devices(model, file, calm)
    this.streams = file === null ? null : new Streams(routes(model, file))
    if (this.devices !== null) this.scene.add(this.devices.group)
    if (this.streams !== null) this.scene.add(this.streams.group)
    this.devices?.open(null)
    this.light(small ? 2048 : 4096)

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
    this.devices?.update(now.devices, now.rooms, now.tint)
    this.streams?.update(now.streams)
    this.streams?.through(now.ghost)
    this.ghost.goal = now.ghost ? 1 : 0
    this.request()
  }

  /** Shows another level or room; the camera flies there. */
  show(view: HouseView, from?: 'front' | 'back'): void {
    this.view = view
    this.devices?.open(view.level)
    const level = view.level === null ? undefined : this.model.levels[view.level]
    // The ground floor also shows what lies in the crawl space.
    if (level === undefined) this.streams?.between(null)
    else this.streams?.between([view.level === 0 ? -100 : level.floor - 0.1, level.floor + level.ceiling + 0.2])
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
    this.sky?.dispose()
    this.sun.dispose()
    this.devices?.dispose()
    this.streams?.dispose()
    this.shells.forEach((m) => {
      if (m.material instanceof MeshDepthMaterial) m.material.dispose()
    })
    this.geometries.forEach((g) => {
      g.dispose()
    })
    for (const m of this.materials.values()) {
      m.map?.dispose()
      m.normalMap?.dispose()
      m.dispose()
    }
    this.renderer.dispose()
    this.renderer.forceContextLoss()
  }

  private material(name: MaterialName): MeshStandardMaterial {
    const known = this.materials.get(name)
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
    this.house.parts.attach(material)
    this.materials.set(name, material)
    return material
  }

  /** A copy that only fills the depth, so a see-through house shows its nearest side and not every wall behind it. */
  private shell(geometry: BufferGeometry): void {
    const material = new MeshDepthMaterial({ colorWrite: false })
    this.house.parts.attach(material)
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

  private light(size: number): void {
    const { x, y } = this.model.outside.ground
    const reach = Math.hypot(x[1] - x[0], y[1] - y[0]) / 2 + 3
    const middle = new Vector3((x[0] + x[1]) / 2, 2, -(y[0] + y[1]) / 2)
    this.sun.position.copy(middle).add(new Vector3(-0.52, 0.78, 0.6).normalize().multiplyScalar(reach * 2))
    this.sun.target.position.copy(middle)
    this.sun.castShadow = true
    this.sun.shadow.mapSize.set(size, size)
    this.sun.shadow.normalBias = 0.025
    this.sun.shadow.bias = -0.0004
    this.sun.shadow.radius = 2.4
    Object.assign(this.sun.shadow.camera, { left: -reach, right: reach, top: reach, bottom: -reach, near: 1, far: reach * 4 })
    this.scene.add(this.sun, this.sun.target)

    // Catches the shadow of the base, so the model stands on the page instead of floating in it.
    const table = new Mesh(new PlaneGeometry(160, 160), new ShadowMaterial({ opacity: 0.2, color: new Color('#3b2f22') }))
    table.rotation.x = -Math.PI / 2
    table.position.y = -0.56
    table.receiveShadow = true
    this.scene.add(table)
    this.cleanup.push(() => {
      table.geometry.dispose()
      table.material.dispose()
    })
  }

  /** The sky as light source and reflection, drawn from a gradient. */
  private makeSky(): void {
    const dome = new Mesh(
      new SphereGeometry(50, 32, 16),
      new ShaderMaterial({
        side: BackSide,
        vertexShader: 'varying vec3 vDir; void main() { vDir = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
        fragmentShader: /* glsl */ `
          varying vec3 vDir;
          void main() {
            vec3 d = normalize(vDir);
            vec3 sky = mix(vec3(1.0, 0.95, 0.88), vec3(0.54, 0.67, 0.88), pow(max(d.y, 0.0), 0.55));
            float glow = pow(max(dot(d, normalize(vec3(-0.52, 0.78, 0.6))), 0.0), 24.0);
            vec3 ground = vec3(0.5, 0.45, 0.39);
            gl_FragColor = vec4(mix(ground, sky, smoothstep(-0.08, 0.06, d.y)) + glow * vec3(1.6, 1.3, 0.9), 1.0);
          }`,
      }),
    )
    const scene = new Scene()
    scene.add(dome)
    const generator = new PMREMGenerator(this.renderer)
    this.sky?.dispose()
    this.sky = generator.fromScene(scene, 0.02)
    this.scene.environment = this.sky.texture
    this.scene.environmentIntensity = 1.6
    generator.dispose()
    dome.geometry.dispose()
    dome.material.dispose()
  }

  /** Draws the materials and works out the soft light, in small pieces so the page keeps responding. */
  private async prepare(): Promise<void> {
    const pause = (): Promise<void> => new Promise((resolve) => setTimeout(resolve))
    const anisotropy = Math.min(8, this.renderer.capabilities.getMaxAnisotropy())
    for (const [name, material] of this.materials) {
      await pause()
      if (this.disposed) return
      const textures = drawSurface(name, this.model.colours[name] ?? defaultColours[name], anisotropy)
      if (textures === null) continue
      material.map = textures.map
      material.normalMap = textures.normalMap
      // The colour is in the texture now.
      material.color.set('#ffffff')
      material.needsUpdate = true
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
    this.makeSky()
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
    canvas.addEventListener('pointerdown', press)
    canvas.addEventListener('pointerup', release)
    canvas.addEventListener('webglcontextlost', lost)
    canvas.addEventListener('webglcontextrestored', restored)
    document.addEventListener('visibilitychange', visible)
    this.cleanup.push(() => {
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
    const ray = new Raycaster()
    ray.setFromCamera(new Vector2((x / box.width) * 2 - 1, 1 - (y / box.height) * 2), this.camera)
    const hit = ray.ray.intersectPlane(new Plane(new Vector3(0, 1, 0), -level.floor), new Vector3())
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
    return parts.step(jump ? 1 : Math.min(0.05, (performance.now() - this.last) / 1000), jump || this.calm)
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
    return !this.calm && (pulsing || (this.streams?.running ?? false))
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
    // Shadows only change when a wall or roof moves, or once after that.
    if (busy || this.shadowsDue) this.renderer.shadowMap.needsUpdate = true
    this.shadowsDue = busy
    if (!this.calm) this.streams?.advance(seconds)
    const alive = this.alive(now)
    this.renderer.render(this.scene, this.camera)
    this.labels()
    this.pace(now, busy)
    this.moving = busy
    this.last = now
    // A turn of the camera comes in as an event and draws at full pace.
    this.idle = !busy && alive
    if (busy || alive) this.request()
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
