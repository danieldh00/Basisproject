import { PerspectiveCamera, Plane, Raycaster, Spherical, Vector2, Vector3 } from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'

import { slideFree } from '../model/placing'
import { mainRooms } from '../model/rooms'
import type { HouseModel, Level, Point3, Room } from '../model/schema'
import { toScene } from './devices'
import type { HouseView, Insets } from './view'

const VIEW_ANGLE = 32
/** This much around a chosen device stays in the picture, in metres. */
const NEAR = 1.5
/** Closer than this a small room no longer shows where it is. */
const ROOM_NEAR = 4.2
/** A swipe over the whole width turns the house this far, and one over the whole height tilts it this far (radians). */
const TURN_ACROSS = 3.4
const TILT_DOWN = 2.2

const ease = (t: number): number => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2)
/** Shortest way round. */
const turn = (from: number, to: number): number => from + (((((to - from) % (Math.PI * 2)) + Math.PI * 3) % (Math.PI * 2)) - Math.PI)

interface Stand { target: Vector3; at: Spherical }
/** Where devices are, for a camera that goes to one or keeps one in the picture. */
export interface Whereabouts {
  /** The place of a device on its own floor, from the list. */
  placed: (id: string) => Point3 | undefined
  /** Where a device that is in the picture now stands in the house. */
  shown: (id: string) => Point3 | undefined
}

/** The camera: where it goes for a view, how it follows a hand, and what keeps it on the plot. */
export class Viewer {
  readonly camera = new PerspectiveCamera(VIEW_ANGLE, 1, 0.4, 420)
  readonly controls: OrbitControls
  view: HouseView = { level: null, room: null }
  width = 1
  height = 1
  /** The camera was turned since the last frame. */
  turned = false
  /** The camera comes no farther away than this while it goes to a device. */
  private nearest = Infinity
  private farthest = 30
  /** The visitor turned or moved the camera since the last flight: it stays where they put it. */
  private own = false
  private insets: Insets = { top: 0, right: 0, bottom: 0, left: 0 }
  /** How far the picture is moved aside for the panels. */
  private aside = { x: 0, y: 0 }
  /** After a tap on a device the picture stays as it was, also when its panel opens. */
  private standing: { id: string; aside: { x: number; y: number } } | null = null
  /** Where the camera already goes while the rooms there are made ready; the house opens a moment later. */
  private ahead: HouseView | null = null
  private flight: { from: Stand; to: Stand; start: number; length: number } | null = null
  /** How the house still turns after a swipe, in radians per second. */
  private readonly spin = { theta: 0, phi: 0 }
  /** What two fingers hold: the spot on the floor, and how the camera stood. */
  private held: { floor: Vector3 | null; at: Spherical; x: number; y: number } | null = null

  constructor(canvas: HTMLCanvasElement, private readonly model: HouseModel, private readonly where: Whereabouts, private readonly calm: boolean, private readonly request: () => void) {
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
  }

  /** The level that is open, if one is. */
  get level(): Level | undefined {
    return this.view.level === null ? undefined : this.model.levels[this.view.level]
  }

  /** The open level, or all of them in the cut house. */
  get shown(): number | 'all' | null {
    return this.view.cut != null ? 'all' : this.view.level
  }

  /** The direction in the house that lies nearest to right (`x`) and away (`y`) on the screen. */
  toward(x: number, y: number): [number, number] {
    const quarter = Math.round(this.spherical().at.theta / (Math.PI / 2))
    const [cos, sin] = [[1, 0], [0, 1], [-1, 0], [0, -1]][((quarter % 4) + 4) % 4] as [number, number]
    return [x * cos - y * sin, x * sin + y * cos].map((v) => Math.round(v) + 0) as [number, number]
  }

  /** Starts for a view that is not open yet, so a tap is answered at once. */
  approach(view: HouseView): void {
    this.ahead = view
    this.own = false
    if (this.standing !== null) {
      this.standing = null
      this.makeWay()
    }
    this.controls.minAzimuthAngle = -Infinity
    this.controls.maxAzimuthAngle = Infinity
    this.controls.maxPolarAngle = 1.5
    this.head(this.aim())
  }

  /** What the picture should become, also when the house does not open for it yet. */
  private aim(): Stand {
    const { view } = this
    this.view = this.ahead ?? view
    const goal = this.goal()
    this.view = view
    this.allow(goal)
    return goal
  }

  /** Flies there, unless it is there or on its way. */
  private head(goal: Stand): void {
    const now = this.spherical()
    const same = ({ target, at }: Stand): boolean => target.distanceTo(goal.target) < 0.02 && Math.abs(at.radius - goal.at.radius) < 0.05 && Math.abs(at.phi - goal.at.phi) < 0.004 && Math.abs(turn(goal.at.theta, at.theta) - goal.at.theta) < 0.004
    if (this.flight === null ? !same(now) : !same(this.flight.to)) {
      goal.at.theta = turn(now.at.theta, goal.at.theta)
      this.flight = { from: now, to: goal, start: performance.now(), length: 1100 }
    }
    this.request()
  }

  /** Goes to another level or room, in a flight unless `jump`; false when the camera stays because only a panel closed. */
  show(view: HouseView, from: 'front' | 'back' | undefined, jump: boolean): boolean {
    const before = this.view
    this.view = view
    this.ahead = null
    // Closing the panel of a device moves nothing.
    if (before.device != null && view.device == null && before.level === view.level && before.room === view.room && (before.cut ?? null) === (view.cut ?? null) && from === undefined) {
      this.own = true
      return false
    }
    this.nearest = view.device == null ? Infinity : this.spherical().at.radius
    this.own = false
    if (this.standing !== null) {
      this.standing = null
      this.makeWay()
    }
    // Of a cut house only a little to the left and right: from behind there is nothing to see.
    const middle = ((view.cut ?? 1) * Math.PI) / 2
    this.controls.minAzimuthAngle = view.cut == null ? -Infinity : middle - 0.9
    this.controls.maxAzimuthAngle = view.cut == null ? Infinity : middle + 0.9
    // An open floor is only readable from above.
    this.controls.maxPolarAngle = view.level === null ? 1.5 : 1.12
    if (from !== undefined) this.controls.object.userData.side = from
    const goal = this.aim()
    if (jump) this.place(goal.target, goal.at)
    else this.head(goal)
    this.request()
    return true
  }

  /** Another size of the picture, or other panels in front of it. */
  resize(width: number, height: number, insets: Insets): void {
    const first = this.width === 1
    const turned = this.width < this.height !== width < height
    this.width = width
    this.height = height
    this.insets = insets
    this.camera.aspect = width / height
    if (first || turned) this.standing = null
    this.makeWay()
    if (first || turned || (this.flight === null && !this.own)) this.jump()
    // A panel that opens during a flight changes where it ends.
    else if (this.flight !== null && this.standing === null) {
      const goal = this.aim()
      goal.at.theta = turn(this.flight.from.at.theta, goal.at.theta)
      this.flight.to = goal
    }
    this.request()
  }

  /** A device was tapped in the picture: from now on nothing moves until the visitor does. */
  stay(id: string): void {
    this.own = true
    this.standing = { id, aside: this.standing?.aside ?? { ...this.aside } }
  }

  /** The house sits in the middle of the free space, not behind a panel. */
  private makeWay(): void {
    const { width, height, insets } = this
    const move = ({ x, y }: { x: number; y: number }): void => {
      this.aside = { x, y }
      this.camera.setViewOffset(width, height, x, y, width, height)
    }
    if (this.standing === null) {
      move({ x: (insets.right - insets.left) / 2, y: (insets.bottom - insets.top) / 2 })
      return
    }
    move(this.standing.aside)
    this.camera.updateMatrixWorld()
    const { id } = this.standing
    const at = this.where.shown(id)
    // Only when the panel would cover what was tapped, the picture slides as little as needed.
    if (at !== undefined) move(slideFree(this.standing.aside, this.onScreen(at), { width, height }, insets))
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

  /** One frame of a flight; false when there is none. */
  fly(now: number): boolean {
    if (this.flight === null) return false
    const { from, to, start, length } = this.flight
    const t = Math.min(1, (now - start) / length)
    const k = ease(t)
    const mixed = new Spherical(from.at.radius + (to.at.radius - from.at.radius) * k, from.at.phi + (to.at.phi - from.at.phi) * k, from.at.theta + (to.at.theta - from.at.theta) * k)
    this.place(from.target.clone().lerp(to.target, k), mixed)
    if (t >= 1) this.flight = null
    return true
  }

  /** One frame without a flight: turns on after a swipe, and stays on the plot. */
  roam(seconds: number): void {
    if (Math.abs(this.spin.theta) + Math.abs(this.spin.phi) > 0.02) {
      this.steer(this.spin.theta * seconds, this.spin.phi * seconds)
      const slower = Math.exp(-5.5 * seconds)
      this.spin.theta *= slower
      this.spin.phi *= slower
    }
    this.controls.update()
    this.guard()
  }

  /** Turns along with one finger; both as a share of the screen. */
  swipe(across: number, down: number): void {
    this.steer(-across * TURN_ACROSS, -down * TILT_DOWN)
  }

  /** The finger let go while it moved: the house turns on for a moment. */
  fling(across: number, down: number): void {
    if (this.calm) return
    const limit = (v: number): number => Math.max(-4, Math.min(4, v))
    this.spin.theta = limit(-across * TURN_ACROSS)
    this.spin.phi = limit(-down * TILT_DOWN)
    this.request()
  }

  /** A finger landed: the house stands still. */
  halt(): void {
    this.spin.theta = 0
    this.spin.phi = 0
  }

  /** Two fingers take hold of the floor between them. */
  hold(x: number, y: number): void {
    this.centre()
    this.held = { floor: this.under(x, y), at: this.spherical().at, x, y }
  }

  /** Moves so that the floor between the two fingers stays between them, nearer or further and turned along. */
  carry(x: number, y: number, zoom: number, twist: number): void {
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

  /** Where a place in the house is in the picture, in pixels. */
  onScreen(at: Point3): { x: number; y: number; visible: boolean } {
    const p = toScene(at).project(this.camera)
    return { x: ((p.x + 1) / 2) * this.width, y: ((1 - p.y) / 2) * this.height, visible: p.z < 1 && Math.abs(p.x) < 1.02 && Math.abs(p.y) < 1.02 }
  }

  /** The line of sight through a point of the picture, in pixels. */
  rayAt(x: number, y: number): Raycaster['ray'] {
    const caster = new Raycaster()
    caster.setFromCamera(new Vector2((x / this.width) * 2 - 1, 1 - (y / this.height) * 2), this.camera)
    return caster.ray
  }

  /** How far a place in the house is from a point of the picture, in pixels; infinite outside the picture. */
  distance(at: Point3, x: number, y: number): number {
    const q = this.onScreen(at)
    return q.visible ? Math.hypot(q.x - x, q.y - y) : Infinity
  }

  private room(): Room | undefined {
    return this.level?.rooms.find((r) => r.id === this.view.room)
  }

  /** Corners of what should be in the picture. */
  private focus(): Vector3[] {
    const { level } = this.view
    const points: Vector3[] = []
    const push = (x: number, y: number, z: number): void => {
      points.push(new Vector3(x, z, -y))
    }
    const room = this.room()
    const open = this.level
    const device = this.view.device == null ? undefined : this.where.placed(this.view.device)
    if (device !== undefined && open !== undefined) {
      const [x, y, z] = device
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
      // On an upright screen the house with its shed would be a thin strip: only the part with floors above it fills that.
      const [ground, upper] = this.model.levels
      const rooms = this.width < this.height && ground !== undefined ? mainRooms(ground, upper) : this.model.levels.flatMap((l) => l.rooms)
      for (const [x, y] of rooms.flatMap((r) => r.outline)) push(x, y, 0)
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

  private goal(): Stand {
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

  private spherical(): Stand {
    const target = this.controls.target.clone()
    return { target, at: new Spherical().setFromVector3(this.camera.position.clone().sub(target)) }
  }

  private place(target: Vector3, at: Spherical): void {
    at.phi = Math.min(this.controls.maxPolarAngle, Math.max(this.controls.minPolarAngle, at.phi))
    this.controls.target.copy(target)
    this.camera.position.setFromSpherical(at).add(target)
    this.camera.lookAt(target)
  }

  /** Goes to where the view asks for at once. */
  jump(): void {
    const goal = this.goal()
    this.allow(goal)
    this.place(goal.target, goal.at)
  }

  /**
   * How far away the visitor may go. Never less than before: a limit that came from an open floor pulled the camera in as
   * soon as it arrived at the whole house.
   */
  private allow(goal: Stand): void {
    this.farthest = Math.max(this.farthest, goal.at.radius * 1.7)
    this.controls.minDistance = 2
    this.controls.maxDistance = this.farthest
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

  /** Height of what one turns around and slides over. */
  private deck(): number {
    const open = this.level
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
    const open = this.level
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
    const open = this.level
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
}
