import {
  AdditiveBlending, CanvasTexture, CircleGeometry, Color, CylinderGeometry, Group, Mesh, MeshBasicMaterial, MeshStandardMaterial, PlaneGeometry, PointLight,
} from 'three'

import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import type { HouseModel } from '../model/schema'

interface Ring {
  level: number
  entity: string | undefined
  group: Group
  face: MeshBasicMaterial
  pool: MeshBasicMaterial
  light: PointLight | null
}

const OFF = '#d8d2c6'
/** Real lights cost time on every pixel; the other groups only have their pools of light on the floor. */
const MAX_LIGHTS = 3

/** The small lamps in the ceilings of the house file, with a soft pool of light on the floor below while they are on. */
export class Spots {
  readonly group = new Group()
  private readonly rings: Ring[] = []
  private readonly body = new CylinderGeometry(0.05, 0.05, 0.035, 24)
  private readonly glass = new CircleGeometry(0.038, 24)
  private readonly floor = new PlaneGeometry(1.9, 1.9)
  private readonly metal = new MeshStandardMaterial({ color: '#efece6', roughness: 0.4 })
  private readonly soft = pool()

  constructor(house: HouseModel) {
    let lights = 0
    house.levels.forEach((level, i) => {
      for (const { entity, at } of level.spots) {
        const ring: Ring = {
          level: i,
          entity,
          group: new Group(),
          face: new MeshBasicMaterial({ color: OFF }),
          pool: new MeshBasicMaterial({ map: this.soft, transparent: true, depthWrite: false, blending: AdditiveBlending, opacity: 0, fog: false }),
          light: null,
        }
        for (const [x, y, z] of at) {
          const lamp = new Mesh(this.body, this.metal)
          lamp.position.set(x, level.floor + z - 0.0175, -y)
          // Seen from above the ceiling is open, so the light shows on both sides.
          const [down, up] = [new Mesh(this.glass, ring.face), new Mesh(this.glass, ring.face)]
          down.rotation.x = Math.PI / 2
          down.position.set(x, level.floor + z - 0.037, -y)
          up.rotation.x = -Math.PI / 2
          up.position.set(x, level.floor + z + 0.002, -y)
          const spot = new Mesh(this.floor, ring.pool)
          spot.rotation.x = -Math.PI / 2
          spot.position.set(x, level.floor + 0.02, -y)
          ring.group.add(lamp, down, up, spot)
        }
        if (entity !== undefined && lights < MAX_LIGHTS) {
          lights++
          const middle = [0, 1, 2].map((k) => at.reduce((sum, p) => sum + (p[k] ?? 0), 0) / at.length)
          ring.light = new PointLight('#ffd9a0', 0, 4, 1.6)
          ring.light.position.set(middle[0] ?? 0, level.floor + (middle[2] ?? 0) - 0.25, -(middle[1] ?? 0))
          ring.group.add(ring.light)
        }
        this.rings.push(ring)
        this.group.add(ring.group)
      }
    })
    this.open(null)
  }

  open(level: number | null): void {
    for (const ring of this.rings) ring.group.visible = ring.level === level
  }

  update(file: HouseDevices | null, now: Map<string, DeviceNow>): void {
    for (const ring of this.rings) {
      const device = ring.entity === undefined ? undefined : file?.devices.find((d) => d.entities.state === ring.entity)
      const glow = device === undefined ? null : (now.get(device.id)?.glow ?? null)
      const colour = glow === null ? new Color(OFF) : new Color().setRGB(glow.colour[0] / 255, glow.colour[1] / 255, glow.colour[2] / 255, 'srgb')
      ring.face.color.copy(glow === null ? colour : colour.clone().lerp(new Color('#ffffff'), 0.5))
      ring.pool.color.copy(colour)
      ring.pool.opacity = glow === null ? 0 : 0.12 + 0.26 * glow.level
      if (ring.light !== null) {
        ring.light.color.copy(colour)
        ring.light.intensity = glow === null ? 0 : 1 + 5 * glow.level
      }
    }
  }

  dispose(): void {
    for (const ring of this.rings) {
      ring.face.dispose()
      ring.pool.dispose()
      ring.light?.dispose()
    }
    for (const part of [this.body, this.glass, this.floor, this.metal, this.soft]) part.dispose()
  }
}

/** A round pool of light with a soft edge, drawn once. */
function pool(): CanvasTexture {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 128
  const context = canvas.getContext('2d')
  if (context !== null) {
    const gradient = context.createRadialGradient(64, 64, 0, 64, 64, 64)
    gradient.addColorStop(0, 'rgb(255 255 255 / 100%)')
    gradient.addColorStop(0.45, 'rgb(255 255 255 / 62%)')
    gradient.addColorStop(1, 'rgb(255 255 255 / 0%)')
    context.fillStyle = gradient
    context.fillRect(0, 0, 128, 128)
  }
  return new CanvasTexture(canvas)
}
