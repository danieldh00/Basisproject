import { Vector3, Vector4, type IUniform } from 'three'

import type { RoomBox } from '../model/lifelike'

/** So many boxes can the lifelike rooms that are in the picture take over from the house together. */
const MAX_BOXES = 24

/** What the lifelike rooms (ADR 0092) draw themselves, so the house leaves it out. */
export interface TakenUniforms {
  uTakenCount: IUniform<number>
  /** The lowest corner, and how much of the room is there: 0, the house draws it, to 1. */
  uTakenLow: IUniform<Vector4[]>
  uTakenHigh: IUniform<Vector3[]>
}

export const takenUniforms = (): TakenUniforms => ({
  uTakenCount: { value: 0 },
  uTakenLow: { value: Array.from({ length: MAX_BOXES }, () => new Vector4()) },
  uTakenHigh: { value: Array.from({ length: MAX_BOXES }, () => new Vector3()) },
})

/** From now on the house leaves out what stands in these rooms, as far as each of them is there. */
export function takeOver({ uTakenCount, uTakenLow, uTakenHigh }: TakenUniforms, rooms: { boxes: RoomBox[]; floor: number; share: number }[]): void {
  let n = 0
  for (const { boxes, floor, share } of rooms) {
    if (share <= 0) continue
    for (const { x, y, z } of boxes) {
      if (n >= MAX_BOXES) break
      uTakenLow.value[n]?.set(x[0], floor + z[0], -y[1], share)
      uTakenHigh.value[n]?.set(x[1], floor + z[1], -y[0])
      n++
    }
  }
  uTakenCount.value = n
}

export const takenHead = /* glsl */ `
  uniform int uTakenCount;
  uniform vec4 uTakenLow[${String(MAX_BOXES)}];
  uniform vec3 uTakenHigh[${String(MAX_BOXES)}];
  /** How much of this spot a lifelike room draws. */
  float takenAt(vec3 p) {
    for (int i = 0; i < ${String(MAX_BOXES)}; i++) {
      if (i >= uTakenCount) break;
      if (all(greaterThan(p, uTakenLow[i].xyz)) && all(lessThan(p, uTakenHigh[i]))) return uTakenLow[i].w;
    }
    return 0.0;
  }`
/** Moves the grain on with every frame that is drawn while something passes, so the eye sees a fading wall and no dots. */
export const uGrain: IUniform<number> = { value: 0 }
export function nextGrain(): void {
  uGrain.value = (uGrain.value + 0.618034) % 1
}
/** The grain in which one picture passes into another. */
export const GRAIN = 'fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715))) + uGrain)'
