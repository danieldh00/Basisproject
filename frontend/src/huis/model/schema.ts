import { z } from 'zod'

import { bloomNames } from './blooms'
import { deviceKinds } from './devices'

/**
 * The house file (ADR 0078): geometry of one house as plain numbers, separate from the code that draws it and from the
 * place of the devices (`devices.ts`). Metres, seen from the back garden: x to the right, y from the back to the front, z up.
 * Real house files are private: they live in the dashboard's database, never in this repository.
 */
const metre = z.number().min(-200).max(200)
const size = z.number().min(0.005).max(200)
const name = z.string().min(1).max(60)
const id = z.string().regex(/^[a-z0-9-]{1,40}$/)
const colour = z.string().regex(/^#[0-9a-fA-F]{6}$/)
/** An empty part arrives from PHP as [] where an object is meant. */
const named = <T extends z.ZodType>(record: T) => z.preprocess((value) => (Array.isArray(value) && value.length === 0 ? {} : value), record)

export const point2 = z.tuple([metre, metre])
export const point3 = z.tuple([metre, metre, metre])
/** For the server, which checks a change with the same rules (`backend/resources/house/house-file.schema.json`). */
const ASCENDING = { 'x-ascending': true }
const range = z.tuple([metre, metre]).refine(([a, b]) => b > a, 'Een bereik loopt van klein naar groot.').meta(ASCENDING)

export const materialNames = [
  'brick', 'plaster', 'white', 'dark', 'trim', 'glass', 'frosted', 'planks', 'carpet', 'tiles', 'pavers', 'concrete', 'soil', 'grass',
  'clinkers', 'corrugated', 'corrugated-roof', 'roof-tiles', 'roofing', 'metal', 'clay', 'solar', 'wood', 'cabinet', 'worktop', 'fabric', 'leaves', 'blossom',
  'paint', 'paint-low', 'leather', 'cognac', 'mahogany', 'wenge', 'rug',
  'cream', 'wallpaper', 'panelling', 'zebrano', 'rust', 'slate', 'marble', 'stone', 'pine', 'brass',
  'lacquer', 'iron', 'navy', 'moss', 'forest', 'anthracite', 'sage', 'taupe', 'lime', 'jungle', 'tiles-wall', 'tiles-blue',
  // Only for what stands around the plot: quieter than the house itself.
  'asphalt', 'far-brick', 'far-roof', 'far-glass', 'far-wood',
] as const
export const materialName = z.enum(materialNames)
export type MaterialName = z.infer<typeof materialName>

/** Colours a flower can have. */
export type { Bloom } from './blooms'

/** A part of a door leaf, as fractions of its width and height. */
const part = z.tuple([z.number().min(0).max(1), z.number().min(0).max(1)]).refine(([a, b]) => b > a, 'Een bereik loopt van klein naar groot.').meta(ASCENDING)

/** `from` and `to` are measured along the wall, `sill` and `head` from the floor of the level. */
const opening = z.object({
  from: metre,
  to: metre,
  sill: metre,
  head: metre,
  kind: z.enum(['open', 'window', 'door', 'glass-door']),
  /** Where the uprights stand, as a fraction of the width. */
  mullions: z.array(z.number().min(0).max(1)).max(8).default([]),
  frame: materialName.default('white'),
  /** The door itself; of a glass door the rails and stiles around the glass. */
  leaf: materialName.default('white'),
  /** The end of the opening where the handle of a door is. */
  handle: z.enum(['from', 'to']).default('to'),
  /** Glass in a door leaf, divided in small panes. */
  panes: z.object({ x: part, z: part, across: z.number().int().min(1).max(6).default(1), down: z.number().int().min(1).max(6).default(1) }).optional(),
  /** Raised panels on a door leaf. */
  panels: z.array(z.object({ x: part, z: part })).max(6).default([]),
})

const wall = z.object({
  from: point2,
  to: point2,
  thickness: size,
  /** Height range above the floor of the level; left out = up to the ceiling. */
  base: metre.default(0),
  height: size.optional(),
  /** Right-hand side, walking from `from` to `to`. An outer wall has its outside here. */
  right: materialName.default('plaster'),
  left: materialName.default('plaster'),
  /** An outer wall sinks away when it stands between the viewer and the rooms. */
  outer: z.boolean().default(false),
  /** Follows the underside of the sloping roof. */
  underRoof: z.boolean().default(false),
  openings: z.array(opening).max(12).default([]),
})

const item = z.object({
  /** Furniture has its back or head end at y+ before turning. */
  shape: z.enum(['box', 'cylinder', 'dome', 'bowl', 'toilet', 'basin', 'sofa', 'chesterfield', 'table', 'antique-table', 'steel-table', 'chair', 'steel-chair', 'folding-chair', 'office-chair', 'blinds', 'radiator', 'bed', 'pillow', 'duvet', 'curtain', 'plant', 'tube']),
  /** Middle of the underside. */
  at: point3,
  /** Width (x), depth (y) and height. */
  size: z.tuple([size, size, size]),
  turn: z.number().min(-360).max(360).default(0),
  material: materialName.default('white'),
  /** Hangs on or stands against the nearest wall of its level, and disappears with it when that wall sinks. */
  hangs: z.boolean().default(false),
  /** Course of a bent `tube`, from `at`; its width is the first number of `size`. */
  path: z.array(point3).min(2).max(12).optional(),
  /** Where a curtain goes when it is open: it and blinds open in the morning (`curtains`) and close at sunset, only in the picture. */
  gather: z.enum(['both', 'left', 'right']).default('both'),
})

const stairs = z.object({
  x: range,
  y: range,
  z: range,
  steps: z.number().int().min(2).max(30),
  up: z.enum(['front', 'back']),
  /** A winder turns twice around a post in the middle of its open side (`newel`) and has open treads. */
  shape: z.enum(['straight', 'winder']).default('straight'),
  newel: z.enum(['left', 'right']).default('left'),
  material: materialName.default('planks'),
})

const room = z.object({
  id,
  name,
  outline: z.array(point2).min(3).max(40),
  floor: materialName.default('planks'),
  /** True when the measurements are estimates instead of taken from a plan or tape measure. */
  estimated: z.boolean().default(false),
})

/** Small lamps in a ceiling that go on and off together. */
const spots = z.object({
  /** The lamp or switch in Home Assistant that they follow; left out when nothing tells whether they are on. */
  entity: z.string().regex(/^(light|switch)\.[a-z0-9_]{1,200}$/).optional(),
  /** Underside of the ceiling there, above the floor of the level. */
  at: z.array(point3).min(1).max(40),
})

const level = z.object({
  id,
  name,
  /** For the narrow buttons on a phone. */
  short: z.string().min(1).max(14).optional(),
  /** Height of the finished floor above the ground. */
  floor: metre,
  ceiling: size,
  slab: z.object({ outline: z.array(point2).min(3).max(40), thickness: size, material: materialName.default('concrete') }).optional(),
  walls: z.array(wall).max(60),
  rooms: z.array(room).min(1).max(30),
  stairs: z.array(stairs).max(4).default([]),
  items: z.array(item).max(600).default([]),
  spots: z.array(spots).max(20).default([]),
})

const onSlope = z.object({
  side: z.enum(['back', 'front']),
  /** Middle, from the left (x) and measured up along the slope from the eave. */
  x: metre,
  along: metre,
  width: size,
  height: size,
})

const gableRoof = z.object({
  x: range,
  /** Points of the outside as [y, z]: back eave, ridge, front eave. */
  back: point2,
  ridge: point2,
  front: point2,
  thickness: size.default(0.22),
  material: materialName.default('roof-tiles'),
  gutter: materialName.default('trim'),
  panels: z.array(onSlope).max(60).default([]),
  windows: z.array(onSlope).max(12).default([]),
  dormers: z.array(z.object({ side: z.enum(['back', 'front']), x: range, y: range, z: range, material: materialName.default('trim'), windows: z.number().int().min(1).max(6).default(3) })).max(4).default([]),
  chimneys: z.array(item).max(6).default([]),
})

const flatRoof = z.object({ level: id, x: range, y: range, z: metre, thickness: size, edge: materialName.default('white'), top: materialName.default('roofing') })

/** Where a device stands, named by one of its entities. What is not in this list gets a spot by itself (`placeDevices`). */
const place = z.object({
  entity: z.string().regex(/^[a-z_]{1,40}\.[a-z0-9_]{1,200}$/),
  /** When the page cannot tell from Home Assistant what it is. */
  kind: z.enum(deviceKinds).optional(),
  level: id,
  room: id.optional(),
  /** Middle of the underside; height above the floor of the level. */
  at: point3,
  turn: z.number().min(-360).max(360).default(0),
  estimated: z.boolean().default(true),
})

/** What lies around the plot. It only sets the scene, so it is drawn plainly: ground, houses, trees and hedges. */
const around = z.object({
  /** A material that comes first lies under the others; the rest is grass. */
  land: z.array(z.object({ outline: z.array(point2).min(3).max(60), material: materialName })).max(220).default([]),
  /** Blocks with the ridge along their own width; without `ridge` the roof is flat. Those that touch disappear together. */
  houses: z.array(z.object({
    at: point2, size: z.tuple([size, size]), turn: z.number().min(-360).max(360).default(0), eave: size, ridge: size.optional(),
    /** Boxes on the roof: along the ridge, and how high their flat top is. */
    dormers: z.array(z.object({ side: z.enum(['back', 'front']), x: range, top: size })).max(12).default([]),
  })).max(150).default([]),
  trees: z.array(z.object({ kind: z.enum(['tree', 'conifer', 'shrub']).default('tree'), at: point2, radius: size, height: size,
    /** Always in view from outside, also in front of the house. */
    keep: z.boolean().default(false),
  })).max(250).default([]),
  borders: z.array(z.object({ kind: z.enum(['hedge', 'fence']), from: point2, to: point2, height: size })).max(200).default([]),
})

export const houseModelSchema = z.object({
  version: z.literal(1),
  name,
  /** What was not measured, in plain Dutch; shown on the page. */
  estimates: z.array(z.string().min(1).max(200)).max(30).default([]),
  colours: named(z.partialRecord(materialName, colour)).default({}),
  levels: z.array(level).min(1).max(6),
  places: z.array(place).max(150).default([]),
  /** Where the stream "Niet gemeten" ends. */
  unmeasured: z.object({ level: id, at: point3 }).optional(),
  /** The corners of a power stream whose real course is known, by stream; the ends stay with what they belong to. */
  routes: named(z.record(z.string().regex(/^[a-z0-9-]{1,40}$/), z.array(point3).min(1).max(16))).default({}),
  /** From what time the curtains and blinds are open on Monday to Friday; without it, and at the weekend, from sunrise. */
  curtains: z.object({ workdays: z.string().regex(/^(0\d|1[01]):[0-5]\d$/) }).optional(),
  roof: gableRoof.optional(),
  flatRoofs: z.array(flatRoof).max(10).default([]),
  outside: z.object({
    ground: z.object({ x: range, y: range }),
    patches: z.array(z.object({ x: range, y: range, z: metre.default(0), material: materialName })).max(40).default([]),
    fences: z.array(z.object({ from: point2, to: point2, height: size, material: materialName.default('wood'),
      /** Boards between posts, or an edging of round posts side by side. */
      kind: z.enum(['boards', 'palisade']).default('boards'),
    })).max(20).default([]),
    /** Paths that bend: a line through the middle. The stones are laid along it. */
    paths: z.array(z.object({ line: z.array(point2).min(2).max(30), width: size, z: metre.default(0.02), material: materialName.default('pavers') })).max(10).default([]),
    items: z.array(item).max(160).default([]),
    /** Attached houses, drawn as plain volumes. The profile is [y, z], going round. */
    neighbours: z.array(z.object({ x: range, profile: z.array(point2).min(3).max(12) })).max(6).default([]),
    plants: z.array(z.object({
      kind: z.enum(['shrub', 'tree', 'stems', 'dahlia', 'hydrangea', 'rose', 'lavender', 'cover']),
      at: point2, radius: size, height: size, blossom: z.boolean().default(false),
      /** Colour of the flowers in their season. */
      bloom: z.enum(bloomNames).optional(),
      evergreen: z.boolean().optional(),
      /** Height of the soil it grows in, such as a pot. */
      floor: metre.default(0),
    })).max(120).default([]),
    /** Ground where fallen leaves stay lying from October until the spring; `amount` is how thick. */
    litter: z.array(z.object({ x: range, y: range, z: metre.default(0.02), amount: z.number().min(0).max(4).default(1) })).max(10).default([]),
    /** Cars of the people who live here. Each is only there while its `person`, as Home Assistant calls them, is at home. */
    cars: z.array(z.object({
      model: z.enum(['hatchback', 'city']),
      paint: colour,
      /** The middle of the car, and which way it stands: 0 has its nose to x-. */
      at: point2,
      turn: z.number().min(-360).max(360).default(0),
      person: z.string().regex(/^person\.[a-z0-9_]{1,200}$/),
    })).max(4).default([]),
    /** Compass direction the front looks at, in degrees clockwise from the north; for the sun and the wind. */
    facing: z.number().min(0).max(360).default(0),
    /** Latitude and longitude, for the course of the sun. One decimal is enough. */
    location: z.tuple([z.number().min(-90).max(90), z.number().min(-180).max(180)]).optional(),
    around: named(around).default({ land: [], houses: [], trees: [], borders: [] }),
  }),
})

export type HouseModel = z.infer<typeof houseModelSchema>
export type Level = HouseModel['levels'][number]
export type Wall = Level['walls'][number]
export type Opening = Wall['openings'][number]
export type Room = Level['rooms'][number]
export type Item = Level['items'][number]
export type GableRoof = NonNullable<HouseModel['roof']>
export type Point2 = z.infer<typeof point2>
export type Point3 = z.infer<typeof point3>
