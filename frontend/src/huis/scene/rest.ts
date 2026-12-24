import { strength } from '../model/routes'
import type { HouseNow } from './view'

/**
 * How long leaves, rain and running lights go on after the visitor last did something. After that the picture stands
 * still and nothing is drawn, so a house that is left open costs a graphics card or a battery nothing.
 */
export const REST_MS = 6000

/** What of the live values can be seen, as two texts that only change when the picture does. */
export interface Seen {
  /** The house itself, and which lights run: another text means drawing it again. */
  house: string
  /** What is drawn on top of the kept picture: how wide and in which direction the lights run, and where someone moves. */
  lights: string
}

/**
 * Live values come every two seconds and most of them change nothing in the picture, such as a meter that goes up.
 * The sky and the cars are not in here: `Firmament.aim()` and `Cars.update()` tell themselves whether they changed.
 */
export function seen({ devices, rooms, streams, tint, ghost, open }: HouseNow): Seen {
  return {
    house: JSON.stringify([
      tint, ghost, open,
      [...devices].map(([id, { condition, glow, warnings }]) => [id, condition, warnings.length > 0, glow === null ? null : [glow.colour, glow.level.toFixed(2)]]),
      tint ? [...rooms].map(([id, { temperature }]) => [id, temperature?.toFixed(1) ?? null]) : null,
      [...streams.keys()],
    ]),
    lights: JSON.stringify([
      [...streams.values()].map(({ power, opacity }) => [Math.sign(power), strength(power).toFixed(1), opacity]),
      [...rooms].flatMap(([id, { motion }]) => (motion ? [id] : [])),
    ]),
  }
}
