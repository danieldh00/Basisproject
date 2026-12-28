import { z } from 'zod'

import { point3 } from './schema'

/**
 * Where the owner put devices and streams in the edit mode (ADR 0081). Kept by the server next to the house file, which
 * stays as it was measured: one entry per device, or for a stream `grid`, `attic`, `solar` or `unmeasured`.
 */
const id = z.string().regex(/^[a-z0-9-]{1,40}$/)
const placing = z.object({
  spot: z.object({ level: id, room: id.optional(), at: point3, turn: z.number().min(-360).max(360) }).optional(),
  hidden: z.boolean().optional(),
  /** For an automation or script: the owner wants it on the page. */
  shown: z.boolean().optional(),
  /** The corners between the two ends of its power stream, in the house. */
  route: z.array(point3).min(1).max(16).optional(),
})
export type Placing = z.infer<typeof placing>
/** An empty PHP array arrives as [] where an object is meant. */
export const layoutSchema = z.preprocess((value) => (Array.isArray(value) || value === undefined ? {} : value), z.record(z.string(), placing))
export type Layout = z.infer<typeof layoutSchema>

/** The same with its keys in a fixed order, as text. */
function text(value: unknown): string {
  return JSON.stringify(value, (_key, part: unknown) => (typeof part === 'object' && part !== null && !Array.isArray(part) ? Object.fromEntries(Object.entries(part).sort(([a], [b]) => (a < b ? -1 : 1))) : part))
}

/** Whether two layouts put everything in the same place, in whatever order they name it. */
export const sameLayout = (a: Layout, b: Layout): boolean => text(a) === text(b)
