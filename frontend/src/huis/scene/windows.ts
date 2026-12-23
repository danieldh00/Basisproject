import { Color, Vector2, Vector4, type IUniform } from 'three'

import { windowInDormer } from '../model/dormer'
import { contains } from '../model/rooms'
import type { HouseModel, Point2, Point3 } from '../model/schema'

/** So many windows give light in the picture at once. */
export const MAX_PANES = 24

export interface DaylightUniforms {
  uPaneCount: IUniform<number>
  /** The middle of the glass in the scene, and half its width. */
  uPaneAt: IUniform<Vector4[]>
  /** Which way it looks into the room, and half its height. */
  uPaneWay: IUniform<Vector4[]>
  /** The room it belongs to: lowest and highest x and z. Light does not go through a wall. */
  uPaneRoom: IUniform<Vector4[]>
  /** Lowest and highest point of that storey. */
  uPaneTall: IUniform<Vector2[]>
  /** The light that comes in, per square metre of glass. */
  uDay: IUniform<Color>
  /** 1 by day on an open floor: the rooms are lit as if the storeys above are still there. */
  uRoofed: IUniform<number>
}

export const daylightUniforms = (): DaylightUniforms => ({
  uPaneCount: { value: 0 },
  uPaneAt: { value: Array.from({ length: MAX_PANES }, () => new Vector4()) },
  uPaneWay: { value: Array.from({ length: MAX_PANES }, () => new Vector4()) },
  uPaneRoom: { value: Array.from({ length: MAX_PANES }, () => new Vector4()) },
  uPaneTall: { value: Array.from({ length: MAX_PANES }, () => new Vector2()) },
  uDay: { value: new Color(0, 0, 0) },
  uRoofed: { value: 0 },
})

export const daylightHead = /* glsl */ `
  uniform int uPaneCount;
  uniform vec4 uPaneAt[${String(MAX_PANES)}];
  uniform vec4 uPaneWay[${String(MAX_PANES)}];
  uniform vec4 uPaneRoom[${String(MAX_PANES)}];
  uniform vec2 uPaneTall[${String(MAX_PANES)}];
  uniform vec3 uDay;
  uniform float uRoofed;
  /** Daylight from the windows of this room: bright beside the glass, less and less towards the back. */
  float daylight(vec3 p, vec3 n) {
    float sum = 0.0;
    for (int i = 0; i < ${String(MAX_PANES)}; i++) {
      if (i >= uPaneCount) break;
      vec4 at = uPaneAt[i]; vec4 way = uPaneWay[i]; vec4 room = uPaneRoom[i]; vec2 tall = uPaneTall[i];
      if (p.x < room.x || p.x > room.y || p.z < room.z || p.z > room.w || p.y < tall.x || p.y > tall.y) continue;
      vec3 side = normalize(vec3(way.z, 0.0, -way.x));
      vec3 up = cross(way.xyz, side);
      vec3 off = p - at.xyz;
      // The part of the glass that is closest counts most.
      vec3 d = at.xyz + side * clamp(dot(off, side), -at.w, at.w) * 0.8 + up * clamp(dot(off, up), -way.w, way.w) * 0.8 - p;
      float far = dot(d, d);
      d /= sqrt(far + 0.0001);
      float seen = max(dot(-d, way.xyz), 0.0) * max(dot(n, d) * 0.85 + 0.15, 0.0);
      float glass = 4.0 * at.w * way.w;
      sum += glass * seen / (3.1416 * far + glass);
    }
    return sum;
  }`

interface Pane { level: number; at: Vector4; way: Vector4; room: Vector4; tall: Vector2 }

/** The windows of the house as lamps: by day the light in a room comes from there. */
export class Daylight {
  private readonly panes: Pane[] = []

  constructor(house: HouseModel, private readonly uniforms: DaylightUniforms) {
    house.levels.forEach((level, index) => {
      const add = (at: Point3, way: Point3, wide: number, high: number): void => {
        const inside: Point2 = [at[0] + way[0] * 0.4, at[1] + way[1] * 0.4]
        const outline = level.rooms.find((r) => contains(r.outline, inside))?.outline
        if (outline === undefined) return
        const [xs, ys] = [outline.map((p) => p[0]), outline.map((p) => p[1])]
        const [x0, x1, y0, y1] = [Math.min(...xs, at[0]), Math.max(...xs, at[0]), Math.min(...ys, at[1]), Math.max(...ys, at[1])]
        this.panes.push({
          level: index,
          at: new Vector4(at[0], at[2], -at[1], wide / 2),
          way: new Vector4(way[0], way[2], -way[1], high / 2),
          room: new Vector4(x0 - 0.03, x1 + 0.03, -y1 - 0.03, -y0 + 0.03),
          tall: new Vector2(level.floor - 0.05, house.levels[index + 1]?.floor ?? 100),
        })
      }
      for (const { from, to, outer, openings } of level.walls) {
        if (!outer) continue
        const long = Math.hypot(to[0] - from[0], to[1] - from[1])
        const [tx, ty] = [(to[0] - from[0]) / long, (to[1] - from[1]) / long]
        for (const o of openings) {
          if (o.kind !== 'window' && o.kind !== 'glass-door') continue
          const middle = (o.from + o.to) / 2
          add([from[0] + tx * middle, from[1] + ty * middle, level.floor + (o.sill + o.head) / 2], [-ty, tx, 0], o.to - o.from, o.head - o.sill)
        }
      }
      const { roof } = house
      if (roof === undefined || index < house.levels.length - 1) return
      const middle = roof.ridge[0]
      for (const w of roof.windows) {
        const eave = roof[w.side]
        const [run, rise] = [middle - eave[0], roof.ridge[1] - eave[1]]
        const slope = Math.hypot(run, rise)
        const share = w.along / slope
        add([w.x, eave[0] + run * share, eave[1] + rise * share], [0, (rise / slope) * Math.sign(run), -Math.abs(run) / slope], w.width, w.height)
      }
      for (const d of roof.dormers) {
        if (windowInDormer(house, d) !== null) continue
        const front = d.side === 'back' ? d.y[0] : d.y[1]
        add([(d.x[0] + d.x[1]) / 2, front, (d.z[0] + d.z[1]) / 2 + 0.15], [0, d.side === 'back' ? 1 : -1, 0], d.x[1] - d.x[0] - 0.2, d.z[1] - d.z[0] - 0.5)
      }
    })
  }

  open(level: number | 'all' | null): void {
    const { uPaneCount, uPaneAt, uPaneWay, uPaneRoom, uPaneTall } = this.uniforms
    const list = level === null ? [] : this.panes.filter((p) => level === 'all' || p.level === level).slice(0, MAX_PANES)
    list.forEach((p, i) => {
      uPaneAt.value[i]?.copy(p.at)
      uPaneWay.value[i]?.copy(p.way)
      uPaneRoom.value[i]?.copy(p.room)
      uPaneTall.value[i]?.copy(p.tall)
    })
    uPaneCount.value = list.length
  }

  /** `day` is 0 in the dark and 1 by day; `sky` is the colour and strength of the light outside. */
  shine(sky: Color, day: number, open: boolean): void {
    const light = Math.max(sky.r, sky.g, sky.b, 0.001)
    // Daylight indoors is a little cool, also when the sky at the horizon is yellow.
    this.uniforms.uDay.value.setRGB(0.93, 0.99, 1.07).multiplyScalar(light * day)
    this.uniforms.uRoofed.value = open ? day : 0
  }
}
