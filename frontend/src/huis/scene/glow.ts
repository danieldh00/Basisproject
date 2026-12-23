import { AdditiveBlending, BufferGeometry, CanvasTexture, Color, Float32BufferAttribute, Group, Mesh, MeshBasicMaterial, Vector3 } from 'three'

import { isOutdoors, type HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { contains } from '../model/rooms'
import type { HouseModel, Point2, Point3 } from '../model/schema'
import { MAX_LIT, type LitUniforms } from './lit'

/** What hangs in front of it when it is closed. */
type Cover = 'blinds' | 'curtain' | null
interface Pane { room: string; cover: Cover; corners: [Point3, Point3, Point3, Point3]; out: Point3 }
interface Room {
  id: string
  low: Vector3
  high: Vector3
  halo: MeshBasicMaterial
  /** Light past the edges of closed blinds. */
  leak: MeshBasicMaterial
  /** The shine of windows that closed blinds or curtains cover. */
  covered: MeshBasicMaterial
  light: Vector3
  bright: number
}

const roomAt = (house: HouseModel, level: number, at: Point2): string | null => house.levels[level]?.rooms.find((r) => contains(r.outline, at))?.id ?? null

/** Whether blinds or a curtain hang right behind these corners of a window. */
function coverOf(house: HouseModel, level: number, corners: Pane['corners']): Cover {
  const [a, , c] = corners
  const [x, y] = [(a[0] + c[0]) / 2, (a[1] + c[1]) / 2]
  const item = house.levels[level]?.items.find((it) => {
    if (it.shape !== 'blinds' && it.shape !== 'curtain') return false
    const angle = (it.turn * Math.PI) / 180
    const [dx, dy] = [x - it.at[0], y - it.at[1]]
    return Math.abs(dx * Math.cos(angle) + dy * Math.sin(angle)) < it.size[0] / 2 && Math.abs(dy * Math.cos(angle) - dx * Math.sin(angle)) < 0.6
  })
  return item === undefined ? null : item.shape === 'blinds' ? 'blinds' : 'curtain'
}

/** Every window to the outside with the room behind it. */
export function panes(house: HouseModel): Pane[] {
  const result: Pane[] = []
  const add = (level: number, inside: Point2, corners: Pane['corners'], out: Point3): void => {
    const room = roomAt(house, level, inside)
    if (room !== null) result.push({ room, cover: coverOf(house, level, corners), corners, out })
  }
  house.levels.forEach((level, i) => {
    for (const wall of level.walls.filter((w) => w.outer)) {
      const [dx, dy] = [wall.to[0] - wall.from[0], wall.to[1] - wall.from[1]]
      const length = Math.hypot(dx, dy)
      if (length < 0.01) continue
      const t: Point2 = [dx / length, dy / length]
      const out: Point3 = [t[1], -t[0], 0]
      const at = (s: number, z: number): Point3 => [wall.from[0] + t[0] * s + out[0] * wall.thickness * 0.12, wall.from[1] + t[1] * s + out[1] * wall.thickness * 0.12, level.floor + z]
      for (const o of wall.openings) {
        if (o.kind !== 'window' && o.kind !== 'glass-door') continue
        const [a, b, low, high] = [o.from + 0.07, o.to - 0.07, o.sill + 0.07, o.head - 0.07]
        const middle = at((a + b) / 2, 0)
        add(i, [middle[0] - out[0] * 0.5, middle[1] - out[1] * 0.5], [at(a, low), at(b, low), at(b, high), at(a, high)], out)
      }
    }
  })
  const { roof } = house
  if (roof === undefined) return result
  const levelAt = (z: number): number => house.levels.reduce((best, l, i) => (l.floor <= z ? i : best), 0)
  for (const d of roof.dormers) {
    const s = d.side === 'back' ? -1 : 1
    const y = s < 0 ? d.y[0] : d.y[1]
    const [z0, z1] = [d.z[0] + Math.min(0.35, (d.z[1] - d.z[0]) * 0.25) + 0.07, d.z[1] - 0.12]
    const [x0, x1] = s < 0 ? [d.x[0] + 0.1, d.x[1] - 0.1] : [d.x[1] - 0.1, d.x[0] + 0.1]
    add(levelAt(d.z[0] + 0.3), [(x0 + x1) / 2, y - s * 0.9], [[x0, y, z0], [x1, y, z0], [x1, y, z1], [x0, y, z1]], [0, s, 0])
  }
  for (const w of roof.windows) {
    const eave = roof[w.side]
    const long = Math.hypot(roof.ridge[0] - eave[0], roof.ridge[1] - eave[1])
    const [dy, dz] = [(roof.ridge[0] - eave[0]) / long, (roof.ridge[1] - eave[1]) / long]
    const s = w.side === 'back' ? 1 : -1
    const n: Point3 = [0, -dz * s, dy * s]
    const at = (x: number, along: number): Point3 => [x, eave[0] + dy * along + n[1] * 0.05, eave[1] + dz * along + n[2] * 0.05]
    const [x0, x1] = [w.x - (s * w.width) / 2, w.x + (s * w.width) / 2]
    const [low, high] = [w.along - w.height / 2 + 0.05, w.along + w.height / 2 - 0.05]
    const middle = at(w.x, w.along)
    add(levelAt(middle[2] - 0.8), [w.x, middle[1]], [at(x0, low), at(x1, low), at(x1, high), at(x0, high)], n)
  }
  return result
}

/** How strong a lamp at full strength lights a room that is seen from outside. */
const LAMP = 1.5

/**
 * Lamps that are on, seen from outside in the dark. The rooms themselves are lit behind the glass (`lit.ts`); on top of that
 * comes only a soft shine around the window. Closed blinds keep nearly everything in.
 */
export class Glow {
  readonly group = new Group()
  private readonly rooms: Room[] = []
  private readonly geometries: BufferGeometry[] = []
  private readonly soft = shade()
  private readonly edges = leaks()
  private dark = 0
  private drawn = true

  constructor(house: HouseModel, private readonly lit: LitUniforms) {
    const byRoom = new Map<string, Pane[]>()
    for (const p of panes(house)) byRoom.set(p.room, [...(byRoom.get(p.room) ?? []), p])
    house.levels.forEach((level, index) => {
      for (const { id, outline } of level.rooms) {
        const list = byRoom.get(id)
        if (list === undefined) continue
        const make = (map: CanvasTexture): MeshBasicMaterial => new MeshBasicMaterial({ map, transparent: true, depthWrite: false, blending: AdditiveBlending, opacity: 0, fog: false })
        const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
        const room: Room = {
          id, halo: make(this.soft), leak: make(this.edges), covered: make(this.soft), light: new Vector3(), bright: 0,
          low: new Vector3(Math.min(...xs) - 0.05, level.floor - 0.05, -Math.max(...ys) - 0.05),
          high: new Vector3(Math.max(...xs) + 0.05, house.levels[index + 1]?.floor ?? level.floor + level.ceiling + 1, 0.05 - Math.min(...ys)),
        }
        this.rooms.push(room)
        for (const [some, material, out, grow] of [
          [list.filter((p) => p.cover === null), room.halo, 0.09, 0.6], [list.filter((p) => p.cover !== null), room.covered, 0.09, 0.6], [list.filter((p) => p.cover === 'blinds'), room.leak, 0.012, 0],
        ] as const) if (some.length > 0) this.group.add(new Mesh(this.quads(some, out, grow), material))
      }
    })
    this.group.visible = false
  }

  /** Which rooms have a lamp on. */
  update(file: HouseDevices | null, now: Map<string, DeviceNow>): void {
    for (const room of this.rooms) {
      const colour = new Color(0, 0, 0)
      let [sum, most] = [0, 0]
      for (const d of file?.devices ?? []) {
        const glow = d.room === room.id ? now.get(d.id)?.glow : null
        if (glow === null || glow === undefined || isOutdoors(d)) continue
        const k = 0.25 + 0.75 * glow.level
        colour.add(new Color().setRGB(glow.colour[0] / 255, glow.colour[1] / 255, glow.colour[2] / 255, 'srgb').multiplyScalar(k))
        sum += k
        most = Math.max(most, k)
      }
      room.bright = most
      if (sum <= 0) continue
      colour.multiplyScalar(1 / sum).lerp(new Color('#ffb566'), 0.4)
      for (const material of [room.halo, room.leak, room.covered]) material.color.copy(colour)
      room.light.set(colour.r, colour.g, colour.b)
    }
    this.show()
  }

  /** 0 by day and with an open floor, when the lamps themselves are seen, to 1 at night. `open`: the curtains and blinds are drawn open. */
  night(dark: number, open: boolean): void {
    if (this.dark === dark && this.drawn === open) return
    this.dark = dark
    this.drawn = open
    this.show()
  }

  private show(): void {
    const { uLitCount, uLitLow, uLitHigh, uLitLight } = this.lit
    const on = this.dark > 0.02 ? this.rooms.filter((r) => r.bright > 0).slice(0, MAX_LIT) : []
    on.forEach((room, i) => {
      uLitLow.value[i]?.set(room.low.x, room.low.y, room.low.z, 0)
      uLitHigh.value[i]?.set(room.high.x, room.high.y, room.high.z, 0)
      uLitLight.value[i]?.copy(room.light).multiplyScalar(LAMP * room.bright * this.dark)
    })
    uLitCount.value = on.length
    this.group.visible = on.length > 0
    for (const room of this.rooms) {
      const strength = this.dark * room.bright
      room.halo.opacity = strength * 0.13
      room.covered.opacity = strength * (this.drawn ? 0.13 : 0.03)
      room.leak.opacity = this.drawn ? 0 : strength * 0.5
    }
  }

  private quads(list: Pane[], out: number, grow: number): BufferGeometry {
    const position: number[] = []
    const uv: number[] = []
    for (const p of list) {
      const points = p.corners.map((c) => new Vector3(c[0] + p.out[0] * out, c[2] + p.out[2] * out, -c[1] - p.out[1] * out))
      const middle = points.reduce((sum, q) => sum.add(q), new Vector3()).multiplyScalar(0.25)
      if (grow > 0) points.forEach((q) => q.add(q.clone().sub(middle).normalize().multiplyScalar(grow)))
      for (const [i, u, v] of [[0, 0, 0], [1, 1, 0], [2, 1, 1], [0, 0, 0], [2, 1, 1], [3, 0, 1]] as const) {
        const q = points[i]
        if (q === undefined) continue
        position.push(q.x, q.y, q.z)
        uv.push(u, v)
      }
    }
    const geometry = new BufferGeometry()
    geometry.setAttribute('position', new Float32BufferAttribute(position, 3))
    geometry.setAttribute('uv', new Float32BufferAttribute(uv, 2))
    this.geometries.push(geometry)
    return geometry
  }

  dispose(): void {
    for (const { halo, leak, covered } of this.rooms) for (const material of [halo, leak, covered]) material.dispose()
    for (const item of [...this.geometries, this.soft, this.edges]) item.dispose()
  }
}

function drawing(size: number, draw: (context: CanvasRenderingContext2D) => void): CanvasTexture {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = size
  const context = canvas.getContext('2d')
  if (context !== null) draw(context)
  return new CanvasTexture(canvas)
}

/** The shine around a window, soft on all sides. */
const shade = (): CanvasTexture => drawing(64, (context) => {
  const gradient = context.createRadialGradient(32, 32, 4, 32, 32, 32)
  gradient.addColorStop(0, 'rgb(150 150 150)')
  gradient.addColorStop(0.5, 'rgb(55 55 55)')
  gradient.addColorStop(1, 'rgb(0 0 0)')
  context.fillStyle = gradient
  context.fillRect(0, 0, 64, 64)
})

/** What gets past closed blinds: a line of light at both sides and below, and hardly anything between the slats. */
const leaks = (): CanvasTexture => drawing(256, (context) => {
  context.fillStyle = 'rgb(0 0 0)'
  context.fillRect(0, 0, 256, 256)
  for (let y = 6; y < 250; y += 8) {
    context.fillStyle = `rgb(255 255 255 / ${String(3 + ((y * 7) % 5))}%)`
    context.fillRect(3, y, 250, 1)
  }
  for (const [x, y, w, h, light] of [[0, 0, 3, 256, 70], [253, 0, 3, 256, 60], [3, 253, 250, 3, 45]] as const) {
    context.fillStyle = `rgb(255 255 255 / ${String(light)}%)`
    context.fillRect(x, y, w, h)
  }
})
