import {
  CanvasTexture, Color, Group, Mesh, MeshBasicMaterial, MeshStandardMaterial, PointLight, RingGeometry, Shape, ShapeGeometry, Sprite, SpriteMaterial, Vector3,
  type BufferGeometry, type Material,
} from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'

import { isOutdoors, type Device, type HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import type { HouseModel, Point3 } from '../model/schema'
import { deviceModel, HALF_SWITCH, type Finish } from './models'
import { ALONE, LIVE } from './finish'
import { MAX_LIGHTS } from './parts'

const finishes: Record<Exclude<Finish, 'shine' | 'sign'>, { color: string; roughness: number; metalness: number }> = {
  white: { color: '#f1efea', roughness: 0.42, metalness: 0 },
  dark: { color: '#24272a', roughness: 0.4, metalness: 0.1 },
  steel: { color: '#a9adae', roughness: 0.34, metalness: 0.65 },
  glass: { color: '#11161a', roughness: 0.08, metalness: 0.1 },
  brass: { color: '#b08d50', roughness: 0.35, metalness: 0.7 },
  grey: { color: '#c3c4c1', roughness: 0.6, metalness: 0 },
}

interface Shown {
  device: Device
  level: number
  group: Group
  meshes: { mesh: Mesh<BufferGeometry, Material>; own: Material }[]
  shine: MeshStandardMaterial | null
  sign: MeshBasicMaterial | null
  halo: Sprite | null
  /** How it shines now; null when it is off or gives no light. */
  glow: { colour: Color; strength: number } | null
  /** Where its light comes from, seen from the device. */
  bulb: Vector3
  /** Middle of the device, for its label and for a tap. */
  middle: Point3
}
interface RoomPulse {
  level: number
  room: string
  ring: Mesh<RingGeometry, MeshBasicMaterial>
}
interface Tint {
  level: number
  room: string
  mesh: Mesh<ShapeGeometry, MeshBasicMaterial>
}

/** From cool to warm through a calm middle; the colours stay soft because the whole floor gets them. */
export function warmth(degrees: number): string {
  const stops: [number, string][] = [[14, '#4f86c6'], [18, '#8fb0b8'], [20.5, '#d9b877'], [23, '#dd8a4c'], [27, '#c9503a']]
  const last = stops.length - 1
  for (let i = 0; i < last; i++) {
    const [a, from] = stops[i] ?? [0, '#ffffff']
    const [b, to] = stops[i + 1] ?? [0, '#ffffff']
    if (degrees <= b) return `#${new Color(from).lerp(new Color(to), Math.max(0, (degrees - a) / (b - a))).getHexString()}`
  }
  return stops[last]?.[1] ?? '#ffffff'
}

/** Hangs on the ceiling. */
const overhead = new Set(['ceiling-lamp', 'smoke-alarm'])

/** Which rocker of a double switch this is: the other one hangs right beside it. 0 = a switch by itself. */
export function half(device: Device, all: Device[]): -1 | 0 | 1 {
  if (device.kind !== 'wall-switch') return 0
  const [x, y, z] = device.at
  const angle = (device.turn * Math.PI) / 180
  for (const other of all) {
    if (other.id === device.id || !other.placed || other.kind !== 'wall-switch' || other.level !== device.level || other.turn !== device.turn || Math.abs(other.at[2] - z) > 0.01) continue
    const across = (other.at[0] - x) * Math.cos(angle) + (other.at[1] - y) * Math.sin(angle)
    if (Math.abs(across) > 0.01 && Math.hypot(other.at[0] - x, other.at[1] - y) < HALF_SWITCH * 1.4) return across > 0 ? -1 : 1
  }
  return 0
}

/** Something on an outside wall that is looked at from the other side of that wall. */
export function isBehind({ at, turn }: Pick<Device, 'at' | 'turn'>, from: Point3): boolean {
  const angle = (turn * Math.PI) / 180
  return (from[0] - at[0]) * Math.sin(angle) - (from[1] - at[1]) * Math.cos(angle) < 0
}

/** The devices as objects in the house, with their light, and the tint and pulse of a room. */
export class Devices {
  readonly group = new Group()
  private readonly shown: Shown[] = []
  private readonly pulses: RoomPulse[] = []
  private readonly tints: Tint[] = []
  private readonly shared = new Map<Finish, MeshStandardMaterial>()
  private readonly gone = new MeshStandardMaterial({ color: '#a7a39c', roughness: 1, transparent: true, opacity: 0.5 })
  private readonly haloMap: CanvasTexture
  /**
   * Always all of them, whatever is open. Three builds every material again for another number of lights, which holds up
   * a phone for seconds; so a light that is not needed stays and gives nothing.
   */
  private readonly lights: PointLight[]
  private level: number | 'all' | null = null
  private editing = false
  /** Drawn by something else, such as a lifelike room. */
  private elsewhere: (device: Device) => boolean = () => false

  constructor(private readonly house: HouseModel, file: HouseDevices, private readonly calm: boolean, private readonly indoors: number[] = []) {
    this.haloMap = halo()
    this.lights = Array.from({ length: MAX_LIGHTS }, () => new PointLight('#ffd9a0', 0, 5, 1.6))
    // On every layer: Three.js prepares every material again when a drawing sees other lights than the one before it.
    for (const light of this.lights) {
      light.layers.enable(ALONE)
      light.layers.enable(LIVE)
    }
    this.group.add(...this.lights)
    for (const device of file.devices.filter((d) => d.placed)) {
      const level = Math.max(0, house.levels.findIndex((l) => l.id === device.level))
      const floor = house.levels[level]?.floor ?? 0
      const { pieces, height } = deviceModel(device.kind, half(device, file.devices))
      const group = new Group()
      group.position.set(device.at[0], floor + device.at[2], -device.at[1])
      group.rotation.y = (device.turn * Math.PI) / 180
      const item: Shown = { device, level, group, meshes: [], shine: null, sign: null, halo: null, glow: null, bulb: new Vector3(), middle: [device.at[0], device.at[1], floor + device.at[2] + (height > 0 ? height * 0.6 : -0.1)] }
      for (const finish of new Set(pieces.map((p) => p.finish))) {
        const parts = pieces.filter((p) => p.finish === finish).map((p) => p.geometry)
        const geometry = mergeGeometries(parts)
        parts.forEach((g) => { g.dispose() })
        const own = this.material(finish, item)
        const mesh = new Mesh<BufferGeometry, Material>(geometry, own)
        mesh.castShadow = finish !== 'shine' && finish !== 'sign'
        mesh.receiveShadow = true
        item.meshes.push({ mesh, own })
        group.add(mesh)
      }
      if (item.shine !== null) {
        item.halo = new Sprite(new SpriteMaterial({ map: this.haloMap, transparent: true, depthWrite: false, opacity: 0, fog: false }))
        const at = device.kind === 'ceiling-lamp' ? -0.5 : device.kind === 'lamp' ? 0.27 : 0.12
        item.halo.position.y = at
        item.halo.scale.setScalar(1.7)
        item.halo.visible = false
        group.add(item.halo)
        item.bulb.set(0, at, device.kind === 'outdoor-lamp' ? 0.2 : 0)
      }
      this.shown.push(item)
      this.group.add(group)
    }
    house.levels.forEach((level, i) => {
      for (const room of level.rooms) {
        const inside = file.devices.filter((d) => d.room === room.id && d.level === level.id)
        const sensor = inside.find((d) => d.kind === 'motion')
        if (sensor !== undefined) {
          const ring = new Mesh(new RingGeometry(0.86, 1, 64), new MeshBasicMaterial({ color: '#c2410c', transparent: true, opacity: 0, depthWrite: false }))
          ring.rotation.x = -Math.PI / 2
          ring.position.set(sensor.at[0], level.floor + 0.03, -sensor.at[1])
          ring.visible = false
          ring.layers.set(LIVE)
          this.pulses.push({ level: i, room: room.id, ring })
          this.group.add(ring)
        }
        if (inside.some((d) => d.kind === 'thermostat' || d.kind === 'motion')) {
          const shape = new Shape()
          room.outline.forEach(([x, y], k) => (k === 0 ? shape.moveTo(x, y) : shape.lineTo(x, y)))
          const mesh = new Mesh(new ShapeGeometry(shape), new MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false }))
          mesh.rotation.x = -Math.PI / 2
          mesh.position.y = level.floor + 0.014
          mesh.visible = false
          this.tints.push({ level: i, room: room.id, mesh })
          this.group.add(mesh)
        }
      }
    })
  }

  /** Which level is open. From outside only the lamps on the walls can be seen. */
  open(level: number | 'all' | null): void {
    this.level = level
    for (const s of this.shown) s.group.visible = (level === 'all' || (isOutdoors(s.device) ? level === null : level === s.level)) && (this.editing || !s.device.hidden)
    this.leave(this.elsewhere)
    this.rooms()
    this.shine()
  }

  /** Gives the lights to the strongest lamps that are in the picture. */
  private shine(): void {
    const on = this.shown.filter((s) => s.group.visible && s.glow !== null).sort((a, b) => (b.glow?.strength ?? 0) - (a.glow?.strength ?? 0))
    this.lights.forEach((light, i) => {
      const lamp = on[i]
      light.intensity = lamp?.glow?.strength ?? 0
      if (lamp?.glow == null) return
      this.indoors[i] = isOutdoors(lamp.device) ? 0 : 1
      light.color.copy(lamp.glow.colour)
      lamp.group.updateMatrix()
      light.position.copy(lamp.bulb).applyMatrix4(lamp.group.matrix)
    })
  }

  /** These devices are drawn elsewhere: only their name and place stay, except in the edit mode. */
  leave(elsewhere: (device: Device) => boolean): void {
    this.elsewhere = elsewhere
    for (const s of this.shown) {
      const drawn = elsewhere(s.device)
      // Without a ceiling a lamp on it would float: then only its light is seen.
      for (const { mesh } of s.meshes) mesh.visible = this.editing || (!overhead.has(s.device.kind) && !drawn)
      if (s.halo !== null) s.halo.visible = s.halo.userData.on === true && (this.editing || !drawn)
    }
  }

  update(now: Map<string, DeviceNow>, rooms: Map<string, { temperature: number | null; motion: boolean }>, tint: boolean): void {
    for (const s of this.shown) {
      const state = now.get(s.device.id)
      const missing = state === undefined || state.condition === 'unknown'
      for (const { mesh, own } of s.meshes) mesh.material = missing || s.device.hidden ? this.gone : own
      const glow = missing ? null : state.glow
      if (s.shine !== null) {
        const colour = glow === null ? new Color('#e8e0d2') : rgb(glow.colour)
        s.shine.color.copy(glow === null ? colour : colour.clone().lerp(new Color('#ffffff'), 0.4))
        s.shine.emissive.copy(colour)
        s.shine.emissiveIntensity = glow === null ? 0 : 0.35 + 1.1 * glow.level
        if (s.halo !== null) {
          s.halo.userData.on = glow !== null && !overhead.has(s.device.kind)
          s.halo.material.color.copy(colour)
          s.halo.material.opacity = glow === null ? 0 : 0.3 + 0.5 * glow.level
        }
        s.glow = glow === null ? null : { colour, strength: 1.2 + 6.5 * glow.level }
      }
      if (s.sign !== null) {
        const warning = (state?.warnings.length ?? 0) > 0
        s.sign.color.set(warning ? '#d9822b' : state?.condition === 'on' ? '#7fd3f2' : '#4b5054')
      }
    }
    this.leave(this.elsewhere)
    for (const p of this.pulses) p.ring.userData.on = rooms.get(p.room)?.motion ?? false
    for (const t of this.tints) {
      const temperature = rooms.get(t.room)?.temperature ?? null
      t.mesh.userData.on = tint && temperature !== null
      if (temperature !== null) t.mesh.material.color.set(warmth(temperature))
      t.mesh.material.opacity = 0.42
    }
    this.rooms()
    this.shine()
  }

  /** Soft rings on the floor where someone moves; false when there is nothing to animate. `still`: they stay as they are, well visible. */
  advance(seconds: number, still = false): boolean {
    let moving = false
    for (const p of this.pulses) {
      if (!p.ring.visible) continue
      const t = this.calm || still ? 0.55 : (seconds / 2.8) % 1
      p.ring.scale.setScalar(0.15 + 0.95 * t)
      p.ring.material.opacity = 0.5 * (1 - t)
      moving ||= !this.calm && !still
    }
    return moving
  }

  /** In the edit mode a device that was put away is shown pale, so it can be brought back. */
  arrange(on: boolean): void {
    this.editing = on
    this.open(this.level)
  }

  /** Moves one device while it is dragged; the page hands over a new list when it is dropped. */
  move(id: string, at: Point3, turn: number): void {
    const item = this.shown.find((s) => s.device.id === id)
    if (item === undefined) return
    const lift = item.middle[2] - item.group.position.y
    const floor = this.house.levels[item.level]?.floor ?? 0
    item.group.position.set(at[0], floor + at[2], -at[1])
    item.group.rotation.y = (turn * Math.PI) / 180
    item.middle = [at[0], at[1], floor + at[2] + lift]
    this.shine()
  }

  /** Middle of every visible device, for labels and taps. */
  visible(): { id: string; at: Point3; device: Device }[] {
    return this.shown.filter((s) => s.group.visible && s.device.kind !== 'solar-panels').map((s) => ({ id: s.device.id, at: s.middle, device: s.device }))
  }

  dispose(): void {
    for (const s of this.shown) {
      for (const { mesh } of s.meshes) mesh.geometry.dispose()
      s.shine?.dispose()
      s.sign?.dispose()
      s.halo?.material.dispose()
    }
    for (const mesh of [...this.tints.map((t) => t.mesh), ...this.pulses.map((p) => p.ring)]) {
      mesh.geometry.dispose()
      mesh.material.dispose()
    }
    for (const m of this.shared.values()) m.dispose()
    for (const light of this.lights) light.dispose()
    this.gone.dispose()
    this.haloMap.dispose()
  }

  private rooms(): void {
    for (const p of this.pulses) p.ring.visible = p.level === this.level && p.ring.userData.on === true
    for (const t of this.tints) t.mesh.visible = t.level === this.level && t.mesh.userData.on === true
  }

  private material(finish: Finish, item: Shown): Material {
    if (finish === 'shine') return (item.shine ??= new MeshStandardMaterial({ color: '#e8e0d2', roughness: 0.6 }))
    if (finish === 'sign') return (item.sign ??= new MeshBasicMaterial({ color: '#4b5054' }))
    let material = this.shared.get(finish)
    if (material === undefined) {
      material = new MeshStandardMaterial(finishes[finish])
      this.shared.set(finish, material)
    }
    return material
  }
}

const rgb = ([r, g, b]: [number, number, number]): Color => new Color().setRGB(r / 255, g / 255, b / 255, 'srgb')

/** A soft round glow, drawn once. */
function halo(): CanvasTexture {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 128
  const context = canvas.getContext('2d')
  if (context !== null) {
    const gradient = context.createRadialGradient(64, 64, 0, 64, 64, 64)
    gradient.addColorStop(0, 'rgb(255 255 255 / 85%)')
    gradient.addColorStop(0.25, 'rgb(255 255 255 / 34%)')
    gradient.addColorStop(0.6, 'rgb(255 255 255 / 8%)')
    gradient.addColorStop(1, 'rgb(255 255 255 / 0%)')
    context.fillStyle = gradient
    context.fillRect(0, 0, 128, 128)
  }
  return new CanvasTexture(canvas)
}

export const toScene = ([x, y, z]: Point3): Vector3 => new Vector3(x, z, -y)
