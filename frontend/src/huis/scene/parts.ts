import { Vector2, Vector4, type IUniform, type Material, type WebGLProgramParametersWithUniforms } from 'three'

/**
 * Everything that moves when the house opens is a "part": a wall that sinks, a roof that lifts. All parts share one
 * small table in the shader, so the whole house stays a handful of draw calls.
 */
export const MAX_PARTS = 160
const OPEN = 1000

/** What the weather does to every surface, shared by all materials. */
export interface WeatherUniforms {
  uTime: IUniform<number>
  /** Direction and strength in one, in metres a leaf moves. */
  uWind: IUniform<Vector2>
  uWet: IUniform<number>
  uSnow: IUniform<number>
  /** 0 by day, 1 in the dark, when the eye sees hardly any colour. */
  uNight: IUniform<number>
}
/** `leaf` moves in the wind, `blade` only at its tip; `plain` is for depth and shadows. */
export type Surface = 'solid' | 'glass' | 'leaf' | 'blade' | 'plain'

const patches = /* glsl */ `
  float speck(vec2 p) { p = fract(p * vec2(127.1, 311.7)); p += dot(p, p + 34.5); return fract(p.x * p.y); }
  float patches(vec2 p) {
    vec2 i = floor(p); vec2 f = fract(p); f = f * f * (3.0 - 2.0 * f);
    return mix(mix(speck(i), speck(i + vec2(1, 0)), f.x), mix(speck(i + vec2(0, 1)), speck(i + 1.0), f.x), f.y);
  }`
/** Leaves get darker when wet, but no shine: thousands of tiny mirrors look like glitter. */
const weathered = (shines: boolean, tufts: boolean): string => /* glsl */ `
  float outdoors = step(0.5, vPart.w);
  float upward = ${tufts ? '1.0' : 'smoothstep(0.25, 0.8, vUp)'};
  float broad = patches(vSpot.xz * 0.09) * 0.6 + patches(vSpot.xz * 0.31) * 0.4;
  // Large soft patches, so wide ground does not show its repeating texture.
  float land = step(1.5, vPart.w) * step(0.95, vUp) * step(vSpot.y, 0.0);
  diffuseColor.rgb *= mix(1.0, 0.86 + 0.32 * broad, land);
  diffuseColor.rgb = mix(diffuseColor.rgb, vec3(dot(diffuseColor.rgb, vec3(0.3, 0.55, 0.15))), 0.62 * uNight * outdoors);
  if (outdoors > 0.5 && uWet + uSnow > 0.001) {
    float puddle = smoothstep(0.52, 0.72, patches(vSpot.xz * 0.9) * 0.65 + patches(vSpot.xz * 2.7) * 0.35) * step(0.97, vUp) * step(vSpot.y, 0.3);
    diffuseColor.rgb *= 1.0 - uWet * (0.16 + 0.26 * upward);
    roughnessFactor = mix(roughnessFactor, mix(0.34, 0.07, puddle), uWet * upward * ${shines ? '1.0' : '0.0'});
    normal = normalize(mix(normal, nonPerturbedNormal, uWet * puddle * 0.9));
    float lying = uSnow * upward * smoothstep(0.0, 0.35, uSnow * 1.3 - patches(vSpot.xz * 1.7 + vSpot.y) * 0.4);
    diffuseColor.rgb = mix(diffuseColor.rgb, vec3(0.86, 0.89, 0.94) * (0.94 + 0.06 * broad), lying);
    roughnessFactor = mix(roughnessFactor, 0.9, lying);
    normal = normalize(mix(normal, nonPerturbedNormal, lying * 0.75));
  }
`

export interface Part {
  /** Height above which the part is cut away. */
  cut: number
  /** 1 is solid, 0 is gone. */
  fade: number
  lift: number
}

export class Parts {
  readonly uniform: IUniform<Vector4[]> = { value: Array.from({ length: MAX_PARTS }, () => new Vector4(OPEN, 1, 0, 0)) }
  readonly weather: WeatherUniforms = { uTime: { value: 0 }, uWind: { value: new Vector2() }, uWet: { value: 0 }, uSnow: { value: 0 }, uNight: { value: 0 } }
  private readonly goals: Part[] = []

  get free(): number {
    return MAX_PARTS - this.goals.length
  }

  add(): number {
    if (this.goals.length >= MAX_PARTS) throw new Error('Te veel onderdelen in het huisbestand.')
    return this.goals.push({ cut: OPEN, fade: 1, lift: 0 }) - 1
  }

  /** `from` is the top of the part, so a wall sinks from there instead of from the clouds. */
  aim(index: number, goal: Partial<Part>, from: number): void {
    const part = this.goals[index]
    const now = this.uniform.value[index]
    if (part === undefined || now === undefined) return
    part.cut = goal.cut ?? OPEN
    part.fade = goal.fade ?? 1
    part.lift = goal.lift ?? 0
    if (part.cut < OPEN && now.x >= OPEN) now.x = from
    if (part.cut >= OPEN && now.x < OPEN) part.cut = from + 0.01
  }

  /** Moves towards the goals; false once everything stands still. */
  step(seconds: number, jump: boolean): boolean {
    const t = jump ? 1 : 1 - Math.exp(-seconds * 7)
    let moving = false
    this.goals.forEach((goal, i) => {
      const now = this.uniform.value[i]
      if (now === undefined) return
      const next = (from: number, to: number): number => {
        if (from === to) return to
        moving = true
        return Math.abs(to - from) < 0.004 ? to : from + (to - from) * t
      }
      now.set(next(now.x, goal.cut), next(now.y, goal.fade), next(now.z, goal.lift), 0)
    })
    return moving
  }

  /** Teaches a standard or depth material to follow the table, and the weather. */
  attach(material: Material, surface: Surface = 'plain'): void {
    const moves = surface === 'leaf' || surface === 'blade'
    const loose = surface === 'leaf' ? 'smoothstep(0.1, 2.5, position.y)' : 'smoothstep(0.02, 0.08, position.y) * 0.3'
    const sway = /* glsl */ `
        float gust = sin(uTime * 1.3 + position.x * 0.35 + position.z * 0.28) + 0.45 * sin(uTime * 3.7 + position.x * 2.1 + position.y * 1.7) + 0.25 * sin(uTime * 7.3 + position.z * 5.0);
        transformed.xz += uWind * (0.5 + 0.5 * gust) * ${loose};`
    material.onBeforeCompile = (shader: WebGLProgramParametersWithUniforms) => {
      shader.uniforms.uParts = this.uniform
      Object.assign(shader.uniforms, this.weather)
      shader.vertexShader = `attribute vec4 aPart;\nuniform vec4 uParts[${String(MAX_PARTS)}];\nuniform float uTime;\nuniform vec2 uWind;\nvarying vec4 vPart;\nvarying vec3 vSpot;\nvarying float vUp;\n${shader.vertexShader}`.replace(
        '#include <begin_vertex>',
        `#include <begin_vertex>
        vec4 part = uParts[int(aPart.x + 0.5)];
        vPart = vec4(part.x, part.y, position.y, aPart.w);
        vSpot = position;
        vUp = normal.y;
        if (aPart.y > -999.0) {
          vPart.z = aPart.y < part.x && part.x < aPart.z ? part.x - 1.0 : part.x + 1.0;
          transformed.y = part.x - 0.0005;
        }${moves ? sway : ''}
        transformed.y += part.z;`,
      )
      shader.fragmentShader = `varying vec4 vPart;\nvarying vec3 vSpot;\nvarying float vUp;\nuniform float uWet;\nuniform float uSnow;\nuniform float uNight;\n${patches}\n${shader.fragmentShader}`.replace(
        '#include <clipping_planes_fragment>',
        `if (vPart.z > vPart.x || fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715)))) >= vPart.y) discard;
        #include <clipping_planes_fragment>`,
      )
      // No two leaves are the same green.
      const tint = surface === 'leaf' ? 'diffuseColor.rgb *= 0.72 + 0.5 * speck(floor(vSpot.xz * 9.0) + floor(vSpot.y * 9.0) * 3.1);' : ''
      if (surface !== 'plain' && surface !== 'glass') shader.fragmentShader = shader.fragmentShader.replace('#include <lights_physical_fragment>', `${tint}\n${weathered(!moves, surface === 'blade')}\n#include <lights_physical_fragment>`)
    }
    material.customProgramCacheKey = () => `house-parts-${surface}`
  }
}
