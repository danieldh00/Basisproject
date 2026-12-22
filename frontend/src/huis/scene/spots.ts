import { Color, Vector3, Vector4, type IUniform } from 'three'

import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { contains } from '../model/rooms'
import type { HouseModel, Point2 } from '../model/schema'

/** So many spots can be on in the picture at once. */
export const MAX_SPOTS = 16

export interface SpotUniforms {
  uSpotCount: IUniform<number>
  /** Place in the scene, and the height of the room below it. */
  uSpotAt: IUniform<Vector4[]>
  /** The room it hangs in: lowest and highest x and z. Light does not go through a wall. */
  uSpotRoom: IUniform<Vector4[]>
  uSpotLight: IUniform<Vector3[]>
}

interface Spot { level: number; entity: string; at: Vector4; room: Vector4 }

/** Light of the spots on what lies under them: a round pool on the floor and the bed, an arch on the wall. */
export const spotLight = /* glsl */ `
  vec3 spotted = vec3(0.0);
  for (int i = 0; i < ${String(MAX_SPOTS)}; i++) {
    if (i >= uSpotCount) break;
    vec4 at = uSpotAt[i];
    vec4 room = uSpotRoom[i];
    float down = at.y - vSpot.y;
    if (down < 0.02 || down > at.w || vSpot.x < room.x || vSpot.x > room.y || vSpot.z < room.z || vSpot.z > room.w) continue;
    float wide = 0.07 + down * 0.5;
    float pool = 1.0 - smoothstep(0.0, wide, length(vSpot.xz - at.xz));
    spotted += uSpotLight[i] * pool * pool * (0.35 + 0.65 * max(vUp, 0.0)) * 5.5 / (0.8 + down * down * 0.4);
  }
  totalEmissiveRadiance += diffuseColor.rgb * spotted;`

/** The small lamps in the ceilings of the house file, and the ceiling lamps. The lamps themselves hang in a ceiling that is not drawn, so only their light is seen. */
export class Spots {
  private readonly fixed: Spot[] = []
  private hung: { file: HouseDevices; list: Spot[] } | null = null
  /** Null for the closed house, 'all' for the house cut through. */
  private level: number | 'all' | null = null
  private last: [HouseDevices | null, Map<string, DeviceNow>] = [null, new Map()]

  constructor(private readonly house: HouseModel, private readonly uniforms: SpotUniforms) {
    house.levels.forEach((level, i) => {
      for (const { entity, at } of level.spots) {
        if (entity !== undefined) for (const [x, y, z] of at) this.fixed.push(this.spot(i, entity, [x, y], z))
      }
    })
  }

  private spot(level: number, entity: string, [x, y]: Point2, z: number): Spot {
    const at = this.house.levels[level]
    const outline = at?.rooms.find((r) => contains(r.outline, [x, y]))?.outline ?? [[x - 2, y - 2], [x + 2, y + 2]]
    const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
    return { level, entity, at: new Vector4(x, (at?.floor ?? 0) + z, -y, z + 0.05), room: new Vector4(Math.min(...xs) - 0.02, Math.max(...xs) + 0.02, -Math.max(...ys) - 0.02, -Math.min(...ys) + 0.02) }
  }

  open(level: number | 'all' | null): void {
    this.level = level
    this.update(...this.last)
  }

  update(file: HouseDevices | null, now: Map<string, DeviceNow>): void {
    this.last = [file, now]
    if (file !== null && this.hung?.file !== file) {
      const lamps = file.devices.filter((d) => d.kind === 'ceiling-lamp' && d.placed && !d.hidden)
      this.hung = { file, list: lamps.map((d) => this.spot(Math.max(0, this.house.levels.findIndex((l) => l.id === d.level)), d.entities.state ?? '', [d.at[0], d.at[1]], d.at[2])) }
    }
    const { uSpotAt, uSpotRoom, uSpotLight, uSpotCount } = this.uniforms
    let count = 0
    for (const spot of [...this.fixed, ...(this.hung?.list ?? [])]) {
      if (count >= MAX_SPOTS || this.level === null || (this.level !== 'all' && spot.level !== this.level)) continue
      const device = file?.devices.find((d) => d.entities.state === spot.entity)
      const glow = device === undefined ? null : (now.get(device.id)?.glow ?? null)
      if (glow === null) continue
      uSpotAt.value[count]?.copy(spot.at)
      uSpotRoom.value[count]?.copy(spot.room)
      const colour = new Color().setRGB(glow.colour[0] / 255, glow.colour[1] / 255, glow.colour[2] / 255, 'srgb')
      // The eye sees a lamp at ten per cent as clearly dimmed, not as nearly off.
      uSpotLight.value[count]?.set(colour.r, colour.g, colour.b).multiplyScalar(0.06 + 0.94 * Math.pow(glow.level, 1.3))
      count++
    }
    uSpotCount.value = count
  }
}
