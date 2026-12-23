import { Color, Vector2, Vector4, type IUniform } from 'three'

import { windowInDormer } from '../model/dormer'
import { contains } from '../model/rooms'
import type { HouseModel, Point2, Point3, Wall } from '../model/schema'

/** So many windows give light in the picture at once; one in a room with a corner counts for every part of that room. */
export const MAX_PANES = 40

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

/** A room with square corners as rectangles side by side, so light in one room does not show in the next. */
export function blocksOf(outline: Point2[]): { x: Point2; y: Point2 }[] {
  const cuts = [...new Set(outline.map((p) => p[0]))].sort((a, b) => a - b)
  const result: { x: Point2; y: Point2 }[] = []
  cuts.slice(1).forEach((to, i) => {
    const from = cuts[i] ?? to
    const middle = (from + to) / 2
    const crossed = outline.flatMap(([ax, ay], k): number[] => {
      const [bx, by] = outline[(k + 1) % outline.length] ?? [ax, ay]
      return (ax < middle) === (bx < middle) ? [] : [ay + ((by - ay) * (middle - ax)) / (bx - ax)]
    }).sort((a, b) => a - b)
    for (let k = 0; k + 1 < crossed.length; k += 2) {
      const y: Point2 = [crossed[k] ?? 0, crossed[k + 1] ?? 0]
      const last = result[result.length - 1]
      if (last !== undefined && last.x[1] === from && Math.abs(last.y[0] - y[0]) < 0.02 && Math.abs(last.y[1] - y[1]) < 0.02) last.x[1] = to
      else result.push({ x: [from, to], y })
    }
  })
  return result
}

/** An open kitchen gets light from the living room: there is no wall between the window and most of that part. */
function inSight(from: Point2, { x, y }: { x: Point2; y: Point2 }, walls: Wall[]): boolean {
  const shares = [0.2, 0.5, 0.8]
  const spots = shares.flatMap((a) => shares.map((b): Point2 => [x[0] + (x[1] - x[0]) * a, y[0] + (y[1] - y[0]) * b]))
  const side = (a: Point2, b: Point2, c: Point2): number => (b[0] - a[0]) * (c[1] - a[1]) - (b[1] - a[1]) * (c[0] - a[0])
  const free = spots.filter((to) => !walls.some((w) => side(from, to, w.from) * side(from, to, w.to) < 0 && side(w.from, w.to, from) * side(w.from, w.to, to) < 0))
  return free.length * 2 > spots.length
}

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
        const walls = level.walls.filter((w) => (w.height ?? level.ceiling) + w.base > 1.6)
        const others = level.rooms.filter((r) => r.outline !== outline).flatMap((r) => blocksOf(r.outline)).filter((b) => inSight(inside, b, walls))
        const lit = [...blocksOf(outline), ...others]
        for (const block of lit) {
          // Up to and with the walls, and up to the window itself; not over the edge of the next part.
          const edge = (axis: 'x' | 'y', end: 0 | 1): number => {
            const [value, glass, across] = [block[axis][end], at[axis === 'x' ? 0 : 1], axis === 'x' ? 'y' : 'x'] as const
            if (lit.some((q) => q !== block && Math.abs(q[axis][end === 0 ? 1 : 0] - value) < 0.02 && q[across][0] < block[across][1] - 0.02 && q[across][1] > block[across][0] + 0.02)) return value
            const facing = Math.abs(way[axis === 'x' ? 0 : 1]) > 0.7 && Math.abs(glass - value) < 0.4
            const out = end === 0 ? -1 : 1
            return Math.max(value * out + 0.03, facing ? glass * out : -Infinity) * out
          }
          this.panes.push({
            level: index,
            at: new Vector4(at[0], at[2], -at[1], wide / 2),
            way: new Vector4(way[0], way[2], -way[1], high / 2),
            room: new Vector4(edge('x', 0), edge('x', 1), -edge('y', 1), -edge('y', 0)),
            tall: new Vector2(level.floor - 0.05, house.levels[index + 1]?.floor ?? 100),
          })
        }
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
