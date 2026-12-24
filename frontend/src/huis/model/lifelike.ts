import { z } from 'zod'

/**
 * A lifelike room (ADR 0092): one room of the house as it was worked out beforehand, with its real shapes and materials and
 * with the light of every lamp, of the sky and of the sun as pictures. The house file keeps saying what the house is; this
 * file only shows one room of it better. It is private, so it comes from the dashboard and never from the web files.
 */
const metres = z.number().min(-200).max(200)
const span = z.tuple([metres, metres])
const spot = z.tuple([metres, metres, metres])
/** As in the house file: x to the right, y to the front, z up from the floor of the level. */
const box = z.object({ x: span, y: span, z: span })
export type RoomBox = z.infer<typeof box>
const name = z.string().regex(/^[a-zA-Z0-9_]{1,40}$/)
const colour = z.string().regex(/^#[0-9a-f]{6}$/i)
const share = z.number().min(0).max(1)
const direction = z.number().min(0).max(360)
const positive = z.number().min(0).max(1000)
/** Where a piece of the geometry starts and how long it is, in bytes. */
const piece = z.tuple([z.int().min(0), z.int().min(0)])
/** Lowest value and range, per direction. */
const range = z.tuple([z.number(), z.number()])

/** A picture of light: `scale` is what full white stands for, `mean` how bright the room is by it. */
const light = z.object({
  map: name,
  scale: positive,
  mean: positive,
  /** The same light, on the same scale, without the furniture that can be moved: each piece as if it stood there alone. */
  free: name.optional(),
})
/** The same light as it is reflected. */
const mirrored = light.extend({ env: name, shine: positive })

const material = z.object({
  colour: colour.optional(),
  map: name.optional(),
  normal: name.optional(),
  bump: z.number().min(0).max(4).default(1),
  /** The relief repeats this much finer than the picture. */
  grain: z.tuple([positive, positive]).optional(),
  shine: name.optional(),
  /** With a picture of the shine this is what that picture is multiplied by. */
  roughness: z.number().min(0).max(2),
  metalness: share,
  both: z.boolean().default(false),
  /** How much of it is seen, for glass. */
  clear: share.optional(),
  /** A bulb of this lamp. */
  bulb: name.optional(),
  /** The glass of a window: the real surroundings are behind it. */
  pane: z.boolean().default(false),
})
export type RoomMaterial = z.infer<typeof material>

const areaOnFloor = z.object({ x: span, y: span })
export type FloorArea = z.infer<typeof areaOnFloor>
export const pieceKinds = ['sofa', 'seat', 'coffee', 'table', 'chair', 'rug', 'plant', 'other'] as const
/** A piece of furniture that can be moved (ADR 0102). Turn 0: its front looks to the back of the house, counted as in the house file. */
const furniture = z.object({
  id: z.string().regex(/^[a-z0-9-]{1,30}$/),
  name: z.string().min(1).max(40),
  kind: z.enum(pieceKinds),
  groups: z.array(name).min(1).max(8),
  /** The middle on the floor, as it stands in the shapes of this file. */
  at: span,
  turn: z.number().min(-360).max(360),
  /** Width and depth before it is turned, and height. */
  size: z.tuple([z.number().min(0.05).max(8), z.number().min(0.05).max(8), z.number().min(0).max(4)]),
  /** Pieces with the same word stand in for each other: one of them is in the room. */
  swap: name.optional(),
  /** Not in the room as it is now. */
  spare: z.boolean().default(false),
  /** Its shade on the floor: the square in the picture, and how far that reaches from its middle. */
  shade: z.object({ tile: z.tuple([z.int().min(0).max(7), z.int().min(0).max(7)]), reach: z.number().min(0.1).max(8) }).optional(),
})
export type Furniture = z.infer<typeof furniture>
/** What a room asks of its furniture: only used to propose other arrangements and to warn. */
const plan = z.object({
  /** Where one can walk. */
  outline: z.array(span).min(3).max(40),
  /** The part of it that is meant for furniture, when that is not all of it. */
  living: z.array(span).min(3).max(40).optional(),
  /** What stands fast; `heater`: rather no sofa right in front of it. */
  fixed: z.array(areaOnFloor.extend({ heater: z.boolean().default(false) })).max(40).default([]),
  /** Where one comes in, and the floor that stays free for it. */
  doors: z.array(z.object({ at: span, keep: areaOnFloor })).max(12).default([]),
  windows: z.array(areaOnFloor).max(12).default([]),
  /** Lamps on the ceiling that belong above something; one walks into a low one. */
  lamps: z.array(z.object({ at: span, over: z.enum(pieceKinds), low: z.boolean().default(false) })).max(12).default([]),
})
export type RoomPlan = z.infer<typeof plan>

export const lifelikeSchema = z.object({
  version: z.literal(1),
  name: z.string().min(1).max(60),
  /** Index of the level it is on. */
  level: z.int().min(0).max(5),
  /** What this room takes over from the house: everything in here is left out there. */
  boxes: z.array(box).min(1).max(8),
  /** The walls that reflections come from; the first one a spot is in counts. */
  mirrors: z.array(box.extend({ centre: spot })).min(1).max(8),
  /** What can be left out together, such as a wall with all that hangs on it. */
  groups: z.array(z.object({
    id: name,
    /** Left out when the viewer is on this side of all of these. */
    away: z.array(z.object({ axis: z.enum(['x', 'y', 'z']), side: z.union([z.literal(1), z.literal(-1)]), at: metres })).max(4).default([]),
    /** Only there while the curtains are open, or closed. */
    curtains: z.enum(['open', 'closed']).optional(),
  })).min(1).max(48),
  pieces: z.array(furniture).max(40).default([]),
  plan: plan.optional(),
  /** The shades of all pieces, eight squares wide and high: how much light is left on the floor. */
  shades: name.optional(),
  /** Inner walls of the house that stay whole as long as this group is there. */
  stands: z.array(z.object({ group: name, from: span, to: span })).max(24).default([]),
  /** Devices that are already drawn in this room, by one of their entities. */
  devices: z.array(z.string().max(255)).max(40).default([]),
  meshes: z.array(z.object({
    material: name,
    count: z.int().min(1).max(400_000),
    triangles: z.int().min(1).max(600_000),
    box: z.array(range).length(3),
    tile: z.array(range).length(2),
    /** Group and number of points, one after the other. */
    groups: z.array(z.tuple([z.int().min(0).max(47), z.int().min(0)])).min(1),
    at: piece, normal: piece, uv: piece, light: piece, index: piece,
  })).min(1).max(120),
  materials: z.record(name, material),
  lights: z.array(mirrored.extend({ id: name, entity: z.string().max(255), at: z.array(spot).min(1).max(8), reach: positive, halo: positive })).max(6),
  /** `windows`: where the sky comes in, and between which directions the sun does. */
  sky: mirrored.extend({ windows: z.array(z.object({ at: spot, sun: z.tuple([direction, direction]) })).max(8) }),
  /** Light from above for a room without its ceiling. */
  top: light,
  sun: z.array(light.extend({ azimuth: direction, elevation: z.number().min(0).max(90) })).max(64),
})
export type LifelikeRoom = z.infer<typeof lifelikeSchema>

export type Files = Map<string, Uint8Array<ArrayBuffer>>
/** A room that can be fetched, and the level it is on. */
export interface RoomSource {
  level: number
  load: () => Promise<Files>
}
export const roomParts = ['shared', 'phone', 'desktop'] as const
export type RoomPart = (typeof roomParts)[number]

const MARK = 'KAMER001'
const listed = z.record(z.string().max(60), z.tuple([z.int().min(0), z.int().min(0)]))

/** Takes a room file or one of its parts apart; throws when it is something else. */
export function unpack(bytes: Uint8Array<ArrayBuffer>): Files {
  const start = MARK.length + 4
  if (bytes.length < start || new TextDecoder().decode(bytes.subarray(0, MARK.length)) !== MARK) throw new Error('Geen kamerbestand.')
  const long = new DataView(bytes.buffer, bytes.byteOffset).getUint32(MARK.length, true)
  const from = start + long
  if (from > bytes.length) throw new Error('Kamerbestand is niet compleet.')
  const list = listed.parse(JSON.parse(new TextDecoder().decode(bytes.subarray(start, from))))
  return new Map(Object.entries(list).map(([key, [at, size]]) => {
    if (from + at + size > bytes.length) throw new Error('Kamerbestand is niet compleet.')
    return [key, bytes.subarray(from + at, from + at + size)]
  }))
}

export function readRoom(files: Files): LifelikeRoom {
  const text = files.get('manifest')
  if (text === undefined) throw new Error('Kamerbestand zonder beschrijving.')
  return lifelikeSchema.parse(JSON.parse(new TextDecoder().decode(text)))
}

/** The shapes are packed as differences between neighbours, high and low bytes apart: small after gzip, and quick to read. */
export async function readShapes(files: Files): Promise<Uint8Array<ArrayBuffer>> {
  const packed = files.get('geometry')
  if (packed === undefined) throw new Error('Kamerbestand zonder vormen.')
  return new Uint8Array(await new Response(new Blob([packed]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer())
}

const take = (all: Uint8Array<ArrayBuffer>, [from, long]: [number, number], expected: number | null): Uint8Array<ArrayBuffer> => {
  if (from + long > all.length || (expected !== null && long !== expected)) throw new Error('Kamerbestand is niet compleet.')
  return all.subarray(from, from + long)
}

export function words(all: Uint8Array<ArrayBuffer>, at: [number, number], points: number, width: number): Uint16Array<ArrayBuffer> {
  const n = points * width
  const from = take(all, at, n * 2)
  const result = new Uint16Array(n)
  for (let c = 0, r = 0; c < width; c++) {
    let was = 0
    for (let i = c; i < n; i += width, r++) {
      const step = ((from[r] ?? 0) << 8) | (from[n + r] ?? 0)
      was = (was + ((step >>> 1) ^ -(step & 1))) & 0xffff
      result[i] = was
    }
  }
  return result
}

export function directions(all: Uint8Array<ArrayBuffer>, at: [number, number], points: number): Int8Array<ArrayBuffer> {
  const n = points * 3
  const from = take(all, at, n)
  const result = new Int8Array(n)
  for (let c = 0, r = 0; c < 3; c++) {
    let was = 0
    for (let i = c; i < n; i += 3, r++) {
      was = (was + (from[r] ?? 0)) & 0xff
      result[i] = was
    }
  }
  return result
}

export function corners(all: Uint8Array<ArrayBuffer>, at: [number, number], triangles: number, points: number): Uint32Array<ArrayBuffer> {
  const from = take(all, at, null)
  const result = new Uint32Array(triangles * 3)
  let was = 0
  let r = 0
  for (let i = 0; i < result.length; i++) {
    let step = 0
    let shift = 0
    let byte: number
    do {
      byte = from[r++] ?? 0
      step |= (byte & 127) << shift
      shift += 7
    } while (byte > 127)
    was += (step >>> 1) ^ -(step & 1)
    if (was < 0 || was >= points) throw new Error('Kamerbestand is niet compleet.')
    result[i] = was
  }
  return result
}

/** The groups that are left out for a viewer at this spot. */
export function leftOut(room: LifelikeRoom, eye: [number, number, number], curtainsOpen: boolean): boolean[] {
  return room.groups.map((g) => {
    if (g.curtains !== undefined && (g.curtains === 'open') !== curtainsOpen) return true
    return g.away.length > 0 && g.away.every(({ axis, side, at }) => ((eye[axis === 'x' ? 0 : axis === 'y' ? 1 : 2]) - at) * side > 0)
  })
}
