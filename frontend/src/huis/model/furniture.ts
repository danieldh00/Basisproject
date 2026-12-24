import type { Layout, Placing } from './layout'
import type { FloorArea, Furniture, RoomPlan } from './lifelike'
import { contains } from './rooms'
import type { Point2 } from './schema'

/** Arithmetic behind moving furniture (ADR 0102): where each piece stands, and what it stands in the way of. */
export interface Pose { at: Point2; turn: number }
/** A room with furniture that can be moved; `level` is the id in the house file. */
export interface FurnishedRoom { name: string; level: string; pieces: Furniture[]; plan: RoomPlan | undefined }
export interface Standing { piece: Furniture; pose: Pose; there: boolean }
/** A turned rectangle on the floor. */
export interface Foot { at: Point2; turn: number; w: number; d: number }

const RAD = Math.PI / 180
/** Pieces may touch each other this far. */
const TOUCH = 0.02

/** Under this name the place of a piece is kept, next to those of the devices. */
export const itemOf = (id: string): string => `piece-${id}`
/** From just over -180 to 180 degrees. */
export const plainTurn = (turn: number): number => 180 - ((((180 - turn) % 360) + 360) % 360)

export function standing(pieces: Furniture[], layout: Layout): Standing[] {
  return pieces.map((piece) => {
    const { spot, hidden, shown }: Placing = layout[itemOf(piece.id)] ?? {}
    return {
      piece,
      pose: spot === undefined ? { at: piece.at, turn: piece.turn } : { at: [spot.at[0], spot.at[1]], turn: spot.turn },
      there: hidden !== true && (!piece.spare || shown === true),
    }
  })
}

export const isMoved = ({ piece, pose, there }: Standing): boolean => there === piece.spare || (there && (Math.hypot(pose.at[0] - piece.at[0], pose.at[1] - piece.at[1]) > 0.004 || Math.abs(plainTurn(pose.turn - piece.turn)) > 0.1))

/** A point of something that stands there, in the directions of the room. `x` is to its side and `y` to its back. */
export function outward({ at, turn }: Pose, [x, y]: Point2): Point2 {
  const [c, s] = [Math.cos(turn * RAD), Math.sin(turn * RAD)]
  return [at[0] + c * x - s * y, at[1] + s * x + c * y]
}
export function inward({ at, turn }: Pose, [x, y]: Point2): Point2 {
  const [c, s] = [Math.cos(turn * RAD), Math.sin(turn * RAD)]
  const [dx, dy] = [x - at[0], y - at[1]]
  return [c * dx + s * dy, -s * dx + c * dy]
}

export const footOf = (piece: Furniture, pose: Pose): Foot => ({ ...pose, w: piece.size[0], d: piece.size[1] })
export const areaFoot = ({ x, y }: FloorArea): Foot => ({ at: [(x[0] + x[1]) / 2, (y[0] + y[1]) / 2], turn: 0, w: x[1] - x[0], d: y[1] - y[0] })
export const cornersOf = (foot: Foot): Point2[] => ([[-1, -1], [1, -1], [1, 1], [-1, 1]] as const).map(([i, j]) => outward(foot, [(i * foot.w) / 2, (j * foot.d) / 2]))

/** How deep two rectangles stand in each other; 0 when they are apart. */
export function overlapOf(a: Foot, b: Foot): number {
  let least = Infinity
  const [ca, cb] = [cornersOf(a), cornersOf(b)]
  for (const { turn } of [a, b]) {
    for (const angle of [turn, turn + 90]) {
      const [nx, ny] = [Math.cos(angle * RAD), Math.sin(angle * RAD)]
      const along = (points: Point2[]): [number, number] => {
        const all = points.map(([x, y]) => x * nx + y * ny)
        return [Math.min(...all), Math.max(...all)]
      }
      const [[a0, a1], [b0, b1]] = [along(ca), along(cb)]
      least = Math.min(least, Math.min(a1, b1) - Math.max(a0, b0))
      if (least <= 0) return 0
    }
  }
  return least
}

/** A rug lies under everything, and a chair goes under its table. */
const mayMeet = (a: Furniture, b: Furniture): boolean => a.kind === 'rug' || b.kind === 'rug' || (a.kind === 'chair' && b.kind === 'table') || (a.kind === 'table' && b.kind === 'chair')

const isInside = (plan: RoomPlan, foot: Foot): boolean => cornersOf({ ...foot, w: foot.w - 2 * TOUCH, d: foot.d - 2 * TOUCH }).every((p) => contains(plan.outline, p))

export type Trouble = { kind: 'piece'; name: string } | { kind: 'door' } | { kind: 'wall' }
/** What a piece is in the way of. */
export function troubleOf(one: Standing, all: Standing[], plan: RoomPlan | undefined): Trouble | null {
  if (!one.there) return null
  const foot = footOf(one.piece, one.pose)
  if (plan !== undefined && (!isInside(plan, foot) || plan.fixed.some((f) => overlapOf(foot, areaFoot(f)) > TOUCH))) return { kind: 'wall' }
  const other = all.find((o) => o.there && o.piece.id !== one.piece.id && !mayMeet(one.piece, o.piece) && overlapOf(foot, footOf(o.piece, o.pose)) > TOUCH)
  if (other !== undefined) return { kind: 'piece', name: other.piece.name }
  return one.piece.kind !== 'rug' && plan?.doors.some((d) => overlapOf(foot, areaFoot(d.keep)) > TOUCH) === true ? { kind: 'door' } : null
}

/** Keeps a piece between the outermost walls, in whole centimetres; a piece that almost stands against one goes against it. */
export function settled(piece: Furniture, pose: Pose, plan: RoomPlan | undefined): Pose {
  const turn = plainTurn(Math.round(pose.turn))
  let [x, y] = pose.at
  if (plan !== undefined) {
    const corners = cornersOf(footOf(piece, { at: [x, y], turn }))
    const shift = (axis: 0 | 1): number => {
      const [walls, own] = [plan.outline.map((p) => p[axis]), corners.map((p) => p[axis])]
      const low = Math.min(...own) - Math.min(...walls) - TOUCH
      const high = Math.max(...walls) - TOUCH - Math.max(...own)
      return low < 0.08 ? -low : high < 0.08 ? high : 0
    }
    x += shift(0)
    y += shift(1)
  }
  return { at: [Math.round(x * 100) / 100, Math.round(y * 100) / 100], turn }
}

/** The chairs that stand at a table: they go where it goes. */
export function followers(one: Standing, all: Standing[]): Standing[] {
  if (one.piece.kind !== 'table') return []
  const reach = Math.max(...one.piece.size.slice(0, 2)) / 2 + 0.7
  return all.filter((o) => o.there && o.piece.kind === 'chair' && Math.hypot(o.pose.at[0] - one.pose.at[0], o.pose.at[1] - one.pose.at[1]) < reach)
}
/** Where something goes that keeps its place beside a piece that moves. */
export const along = (from: Pose, to: Pose, other: Pose): Pose => ({ at: outward(to, inward(from, other.at)), turn: other.turn + to.turn - from.turn })

/** How far away a line from the eye meets a piece; null when it passes by. */
export function hitPiece({ piece, pose }: Standing, floor: number, from: [number, number, number], way: [number, number, number]): number | null {
  const start = inward(pose, [from[0], from[1]])
  const end = inward(pose, [from[0] + way[0], from[1] + way[1]])
  const eye = [start[0], start[1], from[2] - floor]
  const step = [end[0] - start[0], end[1] - start[1], way[2]]
  const [w, d, h] = piece.size
  const box = [[-w / 2, w / 2], [-d / 2, d / 2], [0, Math.max(0.04, h)]]
  let [near, far] = [0, Infinity]
  for (let i = 0; i < 3; i++) {
    const [low = 0, high = 0] = box[i] ?? []
    const [e = 0, s = 0] = [eye[i], step[i]]
    if (Math.abs(s) < 1e-9) {
      if (e < low || e > high) return null
      continue
    }
    const [a, b] = [(low - e) / s, (high - e) / s]
    near = Math.max(near, Math.min(a, b))
    far = Math.min(far, Math.max(a, b))
  }
  return near <= far ? near : null
}
