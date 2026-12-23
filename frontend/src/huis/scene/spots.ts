import { AdditiveBlending, CircleGeometry, Color, CylinderGeometry, DoubleSide, Group, Mesh, MeshBasicMaterial, ShaderMaterial, Vector3, Vector4, type IUniform } from 'three'

import type { HouseDevices } from '../model/devices'
import type { DeviceNow } from '../model/live'
import { spotHeight } from '../model/ceiling'
import { contains } from '../model/rooms'
import type { HouseModel, Point2, Point3 } from '../model/schema'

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

/** A lamp that is off. */
const DARK = '#8d8a84'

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
  /** The light itself, as it hangs in the air under a lamp in the evening. */
  readonly beams = new Group()
  /** The lamps in the ceiling themselves, for someone who walks through the house. */
  readonly lamps = new Group()
  private readonly glass = new CircleGeometry(0.034, 20).rotateX(Math.PI / 2)
  private readonly lit: { level: number; entity: string | undefined; at: Point3; mesh: Mesh<CircleGeometry, MeshBasicMaterial> }[] = []
  private readonly cone = new CylinderGeometry(0.03, 0.5, 1, 40, 1, true).translate(0, -0.5, 0)
  private readonly cones: Mesh<CylinderGeometry, ShaderMaterial>[] = []
  private readonly glasses: MeshBasicMaterial[] = []
  private dark = 0
  private readonly fixed: Spot[] = []
  private hung: { file: HouseDevices; list: Spot[] } | null = null
  /** Null for the closed house, 'all' for the house cut through. */
  private level: number | 'all' | null = null
  private last: [HouseDevices | null, Map<string, DeviceNow>] = [null, new Map()]

  constructor(private readonly house: HouseModel, private readonly uniforms: SpotUniforms) {
    this.lamps.visible = false
    house.levels.forEach((level, i) => {
      for (const { entity, at } of level.spots) {
        const material = new MeshBasicMaterial({ color: DARK, toneMapped: false })
        this.glasses.push(material)
        for (const spot of at) {
          const high = spotHeight(house, i, spot)
          if (high === null) continue
          const mesh = new Mesh(this.glass, material)
          mesh.position.set(spot[0], high - 0.0135, -spot[1])
          this.lamps.add(mesh)
          this.lit.push({ level: i, entity, at: [spot[0], spot[1], high], mesh })
        }
        if (entity !== undefined) for (const [x, y, z] of at) this.fixed.push(this.spot(i, entity, [x, y], z))
      }
    })
  }

  private beam(index: number): Mesh<CylinderGeometry, ShaderMaterial> {
    const known = this.cones[index]
    if (known !== undefined) return known
    const material = new ShaderMaterial({
      vertexShader: 'varying float vDown; varying vec3 vN; varying vec3 vE; void main() { vDown = -position.y; vec4 p = modelViewMatrix * vec4(position, 1.0); vN = normalMatrix * normal; vE = -p.xyz; gl_Position = projectionMatrix * p; }',
      // Dense in the middle and gone at the edge, and thinner the farther it falls.
      fragmentShader: 'uniform vec3 uColour; varying float vDown; varying vec3 vN; varying vec3 vE; void main() { float k = abs(dot(normalize(vN), normalize(vE))); gl_FragColor = vec4(uColour * k * k * pow(1.0 - vDown, 1.6), 1.0); }',
      uniforms: { uColour: { value: new Color() } }, transparent: true, depthWrite: false, blending: AdditiveBlending, side: DoubleSide, toneMapped: false,
    })
    const mesh = new Mesh(this.cone, material)
    this.cones.push(mesh)
    this.beams.add(mesh)
    return mesh
  }

  /** 0 by day, when no beam can be seen, 1 in the dark. */
  night(dark: number): void {
    if (Math.abs(this.dark - dark) < 0.01) return
    this.dark = dark
    this.update(...this.last)
  }

  dispose(): void {
    this.cone.dispose()
    this.glass.dispose()
    for (const m of this.glasses) m.dispose()
    for (const { material } of this.cones) material.dispose()
  }

  private spot(level: number, entity: string, [x, y]: Point2, z: number): Spot {
    const at = this.house.levels[level]
    const outline = at?.rooms.find((r) => contains(r.outline, [x, y]))?.outline ?? [[x - 2, y - 2], [x + 2, y + 2]]
    const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
    return { level, entity, at: new Vector4(x, (at?.floor ?? 0) + z, -y, z + 0.05), room: new Vector4(Math.min(...xs) - 0.02, Math.max(...xs) + 0.02, -Math.max(...ys) - 0.02, -Math.min(...ys) + 0.02) }
  }

  /** The lamps of one level with what they listen to; the ones that follow nothing are left out. */
  hanging(level: number): { entity: string; at: Point3 }[] {
    return this.lit.flatMap(({ level: own, entity, at }) => (own === level && entity !== undefined ? [{ entity, at }] : []))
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
    for (const { entity, mesh } of this.lit) {
      const device = entity === undefined ? undefined : file?.devices.find((d) => d.entities.state === entity)
      const glow = device === undefined ? null : (now.get(device.id)?.glow ?? null)
      if (glow === null) mesh.material.color.set(DARK)
      else mesh.material.color.setRGB(glow.colour[0] / 255, glow.colour[1] / 255, glow.colour[2] / 255, 'srgb').lerp(new Color('#ffffff'), 0.55)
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
      const beam = this.beam(count)
      const deep = spot.at.w * 0.94
      beam.position.set(spot.at.x, spot.at.y, spot.at.z)
      beam.scale.set(deep * 0.9, deep, deep * 0.9)
      ;(beam.material.uniforms.uColour?.value as Color).copy(colour).multiplyScalar(0.12 * this.dark * (0.35 + 0.65 * glow.level))
      count++
    }
    this.cones.forEach((beam, i) => {
      beam.visible = i < count && this.dark > 0.02
    })
    uSpotCount.value = count
  }
}
