import { Vector3, type IUniform } from 'three'

/** So many boxes can a lifelike room take over from the house. */
const MAX_BOXES = 8

/** What a lifelike room (ADR 0092) draws itself, so the house leaves it out. */
export interface TakenUniforms {
  /** 0: the house draws everything, 1: the lifelike room is there. */
  uTaken: IUniform<number>
  uTakenCount: IUniform<number>
  uTakenLow: IUniform<Vector3[]>
  uTakenHigh: IUniform<Vector3[]>
}

export const takenUniforms = (): TakenUniforms => ({
  uTaken: { value: 0 },
  uTakenCount: { value: 0 },
  uTakenLow: { value: Array.from({ length: MAX_BOXES }, () => new Vector3()) },
  uTakenHigh: { value: Array.from({ length: MAX_BOXES }, () => new Vector3()) },
})

export const takenHead = /* glsl */ `
  uniform float uTaken;
  uniform int uTakenCount;
  uniform vec3 uTakenLow[${String(MAX_BOXES)}];
  uniform vec3 uTakenHigh[${String(MAX_BOXES)}];
  bool isTaken(vec3 p) {
    for (int i = 0; i < ${String(MAX_BOXES)}; i++) {
      if (i >= uTakenCount) break;
      if (all(greaterThan(p, uTakenLow[i])) && all(lessThan(p, uTakenHigh[i]))) return true;
    }
    return false;
  }`
/** The grain in which one picture passes into another. */
export const GRAIN = 'fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715))))'
