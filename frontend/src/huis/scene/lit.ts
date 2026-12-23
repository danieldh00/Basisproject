import { Vector3, Vector4, type IUniform } from 'three'

/** So many rooms with a lamp on are seen through the windows of the closed house at once. */
export const MAX_LIT = 10

/** The rooms where a lamp is on, for the closed house in the evening: then the windows show a lit room and not a yellow pane. */
export interface LitUniforms {
  /** 0 by day and with an open floor, when the lamps themselves are seen. */
  uLitCount: IUniform<number>
  /** The lowest and the highest corner of the room. */
  uLitLow: IUniform<Vector4[]>
  uLitHigh: IUniform<Vector4[]>
  uLitLight: IUniform<Vector3[]>
}

export const litUniforms = (): LitUniforms => ({
  uLitCount: { value: 0 },
  uLitLow: { value: Array.from({ length: MAX_LIT }, () => new Vector4()) },
  uLitHigh: { value: Array.from({ length: MAX_LIT }, () => new Vector4()) },
  uLitLight: { value: Array.from({ length: MAX_LIT }, () => new Vector3()) },
})

export const litHead = /* glsl */ `
  uniform int uLitCount;
  uniform vec4 uLitLow[${String(MAX_LIT)}];
  uniform vec4 uLitHigh[${String(MAX_LIT)}];
  uniform vec3 uLitLight[${String(MAX_LIT)}];
  /** Light of a lamp in the middle of the room, somewhat below the ceiling. */
  vec3 litAt(vec3 p, vec3 n) {
    vec3 sum = vec3(0.0);
    vec3 q = p + n * 0.04;
    for (int i = 0; i < ${String(MAX_LIT)}; i++) {
      if (i >= uLitCount) break;
      vec3 low = uLitLow[i].xyz; vec3 high = uLitHigh[i].xyz;
      if (any(lessThan(q, low)) || any(greaterThan(q, high))) continue;
      vec3 to = vec3((low.x + high.x) * 0.5, mix(low.y, high.y, 0.72), (low.z + high.z) * 0.5) - p;
      float far = dot(to, to);
      sum += uLitLight[i] * (0.3 + max(dot(n, to) / sqrt(far + 0.01), 0.0)) / (1.0 + far * 0.16);
    }
    return sum;
  }`
