import { AdditiveBlending, BufferGeometry, CanvasTexture, Color, Float32BufferAttribute, Group, Mesh, MeshBasicMaterial, Vector3 } from 'three'

import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { contains } from '../model/rooms'
import type { HouseModel, Point2, Point3 } from '../model/schema'

interface Pane { room: string; corners: [Point3, Point3, Point3, Point3]; out: Point3 }
interface Room { id: string; glass: MeshBasicMaterial; halo: MeshBasicMaterial; bright: number }

const roomAt = (house: HouseModel, level: number, at: Point2): string | null => house.levels[level]?.rooms.find((r) => contains(r.outline, at))?.id ?? null

/** Every window to the outside with the room behind it. */
export function panes(house: HouseModel): Pane[] {
  const result: Pane[] = []
  const add = (level: number, inside: Point2, corners: Pane['corners'], out: Point3): void => {
    const room = roomAt(house, level, inside)
    if (room !== null) result.push({ room, corners, out })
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

/** Lamps that are on, seen from outside in the dark: warm windows with a soft shine around them. */
export class Glow {
  readonly group = new Group()
  private readonly rooms: Room[] = []
  private readonly geometries: BufferGeometry[] = []
  private readonly curtain = shade(false)
  private readonly soft = shade(true)
  private dark = 0

  constructor(house: HouseModel) {
    const byRoom = new Map<string, Pane[]>()
    for (const p of panes(house)) byRoom.set(p.room, [...(byRoom.get(p.room) ?? []), p])
    for (const [id, list] of byRoom) {
      const make = (map: CanvasTexture): MeshBasicMaterial => new MeshBasicMaterial({ map, transparent: true, depthWrite: false, blending: AdditiveBlending, opacity: 0, fog: false })
      const room: Room = { id, glass: make(this.curtain), halo: make(this.soft), bright: 0 }
      this.rooms.push(room)
      this.group.add(new Mesh(this.quads(list, 0.012, 0), room.glass), new Mesh(this.quads(list, 0.09, 0.75), room.halo))
    }
    this.group.visible = false
  }

  /** Which rooms have a lamp on. */
  update(file: HouseDevices | null, now: Map<string, DeviceNow>): void {
    for (const room of this.rooms) {
      const colour = new Color(0, 0, 0)
      let [sum, most] = [0, 0]
      for (const d of file?.devices ?? []) {
        const glow = d.room === room.id ? now.get(d.id)?.glow : null
        if (glow === null || glow === undefined) continue
        const k = 0.35 + 0.65 * glow.level
        colour.add(new Color().setRGB(glow.colour[0] / 255, glow.colour[1] / 255, glow.colour[2] / 255, 'srgb').multiplyScalar(k))
        sum += k
        most = Math.max(most, k)
      }
      room.bright = most
      if (sum > 0) {
        colour.multiplyScalar(1 / sum).lerp(new Color('#ffbd6e'), 0.45)
        room.glass.color.copy(colour).multiplyScalar(1.5)
        room.halo.color.copy(colour)
      }
    }
    this.show()
  }

  /** 0 by day, 1 at night; nothing when a floor is open, because then the lamps themselves are seen. */
  night(dark: number): void {
    if (this.dark === dark) return
    this.dark = dark
    this.show()
  }

  private show(): void {
    this.group.visible = this.dark > 0.02 && this.rooms.some((r) => r.bright > 0)
    for (const room of this.rooms) {
      room.glass.opacity = this.dark * room.bright * 0.95
      room.halo.opacity = this.dark * room.bright * 0.3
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
    for (const room of this.rooms) {
      room.glass.dispose()
      room.halo.dispose()
    }
    for (const item of [...this.geometries, this.curtain, this.soft]) item.dispose()
  }
}

/** The light behind a window: brightest where the lamp hangs; or its shine, soft on all sides. */
function shade(halo: boolean): CanvasTexture {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 64
  const context = canvas.getContext('2d')
  if (context !== null) {
    const gradient = halo ? context.createRadialGradient(32, 32, 4, 32, 32, 32) : context.createRadialGradient(32, 20, 2, 32, 26, 46)
    gradient.addColorStop(0, halo ? 'rgb(150 150 150)' : 'rgb(255 255 255)')
    gradient.addColorStop(0.5, halo ? 'rgb(55 55 55)' : 'rgb(196 196 196)')
    gradient.addColorStop(1, halo ? 'rgb(0 0 0)' : 'rgb(110 110 110)')
    context.fillStyle = gradient
    context.fillRect(0, 0, 64, 64)
  }
  return new CanvasTexture(canvas)
}
