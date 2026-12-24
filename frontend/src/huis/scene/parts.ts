import { ShaderChunk, Vector2, Vector3, Vector4, type IUniform, type Material, type WebGLProgramParametersWithUniforms } from 'three'

import { litHead, litUniforms, type LitUniforms } from './lit'
import { MAX_SPOTS, spotLight, type SpotUniforms } from './spots'
import { GRAIN, takenHead, takenUniforms, uGrain, type TakenUniforms } from './taken'
import { daylightHead, daylightUniforms, type DaylightUniforms } from './windows'

/**
 * Everything that moves when the house opens is a "part": a wall that sinks, a roof that lifts. All parts share one
 * small table in the shader, so the whole house stays a handful of draw calls.
 */
export const MAX_PARTS = 160
const OPEN = 1000
/** The ground stays when the house is cut through. */
const CUT_FLOOR = '0.0'

/** What the weather does to every surface, shared by all materials. */
export interface WeatherUniforms {
  uTime: IUniform<number>
  /** Direction and strength in one, in metres a leaf moves. */
  uWind: IUniform<Vector2>
  uWet: IUniform<number>
  uSnow: IUniform<number>
  /** 0 by day, 1 in the dark, when the eye sees hardly any colour. */
  uNight: IUniform<number>
  /** Outside in the evening: takes back the neutral light that an open floor gets, and some of the blue (`Firmament.paint`). */
  uOutside: IUniform<Vector3>
}
/** The house cut through from the side, and the light of the spots inside it. */
export interface CutUniforms extends SpotUniforms, DaylightUniforms, TakenUniforms, LitUniforms {
  /** Which side is taken away (-1, 0 or 1) and where the cut is. */
  uCut: IUniform<Vector2>
  /** 1 with an open floor in the dark: then what is outside steps back. */
  uOpen: IUniform<number>
  /** Per light of the devices: 1 for a lamp in a room, 0 for one outside. */
  uIndoors: IUniform<number[]>
}
/** `leaf` and `card` move in the wind, `blade` only at its tip; `plain` is for depth, the shades are for shadows. */
export type Surface = 'solid' | 'glass' | 'leaf' | 'blade' | 'plain' | 'card' | 'shade' | 'card-shade'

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
  diffuseColor.rgb *= mix(1.0, 0.8 + 0.42 * broad, land);
  // Little light gets to the foot of a wall, a fence or a shrub.
  diffuseColor.rgb *= mix(1.0, mix(0.58, 1.0, smoothstep(-0.05, 1.1, vSpot.y)), step(1.5, vPart.w) * (1.0 - step(0.95, vUp)));
  // Moonlight: hardly any colour is left, and what is left is blue.
  diffuseColor.rgb = mix(diffuseColor.rgb, dot(diffuseColor.rgb, vec3(0.3, 0.55, 0.15)) * vec3(0.8, 0.95, 1.2), 0.6 * uNight * outdoors);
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
  /** Keeps its shadow when it fades: a tree that makes way for the view is still there. */
  shade: boolean
}


/**
 * Soft light of its own on an open floor in the evening, as on a scale model, so a room without a lamp still can be read.
 * White gets a third of it, otherwise a fridge or a window sill looks like a lamp.
 */
const MODEL_LIGHT = 0.62
/** By day on an open floor: what is left of the sky light from above, and how strong the windows are. */
const BOUNCED = 0.42
const WINDOW_LIGHT = 34
/** So many lamps of the devices shine at once; every light costs time on every pixel. */
export const MAX_LIGHTS = 4
/** A step smaller than one dot of the shadow, in metres or as a share of a part that fades: nobody sees it. */
const SHADE_STEP = 0.01

/** A lamp indoors does not shine through the wall on the garden, nor the lamp on the wall into the rooms. */
const lights = ShaderChunk.lights_fragment_begin.replace('getPointLightInfo( pointLight, geometryPosition, directLight );', `getPointLightInfo( pointLight, geometryPosition, directLight );
\t\tdirectLight.color *= abs(uIndoors[ i ] - outdoors);`)

export class Parts {
  readonly uniform: IUniform<Vector4[]> = { value: Array.from({ length: MAX_PARTS }, () => new Vector4(OPEN, 1, 0, 0)) }
  /** The same table for the shadows: there the house stays whole, so the sun only comes in through the windows. */
  private readonly casting: IUniform<Vector4[]> = { value: Array.from({ length: MAX_PARTS }, () => new Vector4(OPEN, 1, 0, 0)) }
  private readonly standing = new Set<number>()
  /** Whether the last `step` changed anything that throws a shadow. Most of what makes way for the view keeps its shadow. */
  cast = true
  readonly weather: WeatherUniforms = { uTime: { value: 0 }, uWind: { value: new Vector2() }, uWet: { value: 0 }, uSnow: { value: 0 }, uNight: { value: 0 }, uOutside: { value: new Vector3(1, 1, 1) } }
  readonly cut: CutUniforms = {
    uCut: { value: new Vector2() }, uOpen: { value: 0 }, uIndoors: { value: Array.from({ length: MAX_LIGHTS }, () => 1) }, uSpotCount: { value: 0 },
    uSpotAt: { value: Array.from({ length: MAX_SPOTS }, () => new Vector4()) }, uSpotRoom: { value: Array.from({ length: MAX_SPOTS }, () => new Vector4()) }, uSpotLight: { value: Array.from({ length: MAX_SPOTS }, () => new Vector3()) },
    ...daylightUniforms(),
    ...takenUniforms(),
    ...litUniforms(),
  }
  private readonly uncut: CutUniforms = { ...this.cut, uCut: { value: new Vector2() } }
  private readonly goals: Part[] = []

  get free(): number {
    return MAX_PARTS - this.goals.length
  }

  add(): number {
    if (this.goals.length >= MAX_PARTS) throw new Error('Te veel onderdelen in het huisbestand.')
    return this.goals.push({ cut: OPEN, fade: 1, lift: 0, shade: false }) - 1
  }

  /** This part keeps throwing its whole shadow when it makes way for the view. */
  stay(part: number): void {
    this.standing.add(part)
  }

  /** `from` is the top of the part, so a wall sinks from there instead of from the clouds. */
  aim(index: number, goal: Partial<Part>, from: number): void {
    const part = this.goals[index]
    const now = this.uniform.value[index]
    if (part === undefined || now === undefined) return
    part.cut = goal.cut ?? OPEN
    part.fade = goal.fade ?? 1
    part.lift = goal.lift ?? 0
    part.shade = goal.shade ?? false
    if (part.cut < OPEN && now.x >= OPEN) now.x = from
    if (part.cut >= OPEN && now.x < OPEN) part.cut = from + 0.01
  }

  /** Moves towards the goals; false once everything stands still. */
  step(seconds: number, jump: boolean): boolean {
    const t = jump ? 1 : 1 - Math.exp(-seconds * 7)
    let moving = false
    this.cast = false
    this.goals.forEach((goal, i) => {
      const now = this.uniform.value[i]
      if (now === undefined) return
      const next = (from: number, to: number): number => {
        if (from === to) return to
        moving = true
        return Math.abs(to - from) < 0.004 ? to : from + (to - from) * t
      }
      now.set(next(now.x, goal.cut), next(now.y, goal.fade), next(now.z, goal.lift), goal.shade ? 1 : 0)
      const shade = this.casting.value[i]
      if (this.standing.has(i) || shade === undefined) return
      // As in the shader of the shadow: a part with a lasting shadow does not fade there, and what is gone throws none.
      const [was, is] = [Math.max(shade.y, shade.w), Math.max(now.y, now.w)]
      const far = Math.max(Math.abs(is - was), was + is === 0 ? 0 : Math.max(Math.abs(now.x - shade.x), Math.abs(now.z - shade.z)))
      const arrived = now.x === goal.cut && now.y === goal.fade && now.z === goal.lift
      if (far === 0 || (far < SHADE_STEP && !arrived)) return
      this.cast = true
      shade.copy(now)
    })
    return moving
  }

  /** Teaches a standard or depth material to follow the table, and the weather. */
  attach(material: Material, surface: Surface = 'plain'): void {
    const moves = surface === 'leaf' || surface === 'blade' || surface.startsWith('card')
    const loose = surface !== 'blade' ? 'smoothstep(0.1, 2.5, position.y)' : 'smoothstep(0.02, 0.08, position.y) * 0.3'
    const sway = /* glsl */ `
        float gust = sin(uTime * 1.3 + position.x * 0.35 + position.z * 0.28) + 0.45 * sin(uTime * 3.7 + position.x * 2.1 + position.y * 1.7) + 0.25 * sin(uTime * 7.3 + position.z * 5.0);
        transformed.xz += uWind * (0.5 + 0.5 * gust) * ${loose};`
    material.onBeforeCompile = (shader: WebGLProgramParametersWithUniforms) => {
      const shadow = surface.endsWith('shade')
      const grain = shadow ? '0.5' : GRAIN
      shader.uniforms.uParts = shadow ? this.casting : this.uniform
      Object.assign(shader.uniforms, { uGrain }, this.weather, shadow ? this.uncut : this.cut)
      shader.vertexShader = `attribute vec4 aPart;\nuniform vec4 uParts[${String(MAX_PARTS)}];\nuniform float uTime;\nuniform vec2 uWind;\nvarying vec4 vPart;\nvarying vec3 vSpot;\nvarying float vUp;\n${shader.vertexShader}`.replace(
        '#include <begin_vertex>',
        `#include <begin_vertex>
        vec4 part = uParts[int(aPart.x + 0.5)];
        vPart = vec4(part.x, ${surface.endsWith('shade') ? 'max(part.y, part.w)' : 'part.y'}, position.y, aPart.w);
        vSpot = position;
        vUp = normal.y;
        if (aPart.y > -999.0) {
          vPart.z = aPart.y < part.x && part.x < aPart.z ? part.x - 1.0 : part.x + 1.0;
          transformed.y = part.x - 0.0005;
        }${moves ? sway : ''}
        transformed.y += part.z;
        // What is gone altogether does not have to be filled in.
        if (vPart.y <= 0.0) transformed = vec3(0.0);`,
      )
      shader.fragmentShader = `varying vec4 vPart;\nvarying vec3 vSpot;\nvarying float vUp;\nuniform float uWet;\nuniform float uSnow;\nuniform float uNight;\nuniform vec2 uCut;\nuniform float uGrain;\nuniform float uOpen;\nuniform vec3 uOutside;\nuniform float uIndoors[${String(MAX_LIGHTS)}];\nuniform int uSpotCount;\nuniform vec4 uSpotAt[${String(MAX_SPOTS)}];\nuniform vec4 uSpotRoom[${String(MAX_SPOTS)}];\nuniform vec3 uSpotLight[${String(MAX_SPOTS)}];\n${patches}\n${surface === 'solid' ? `${daylightHead}\n${litHead}` : ''}\n${takenHead}\n${shader.fragmentShader}`.replace(
        '#include <clipping_planes_fragment>',
        `${surface === 'solid' ? 'if (uCut.x == 0.0 && !gl_FrontFacing) discard;\n' : ''}if (vPart.z > vPart.x || ${GRAIN} >= vPart.y) discard;
        // A lifelike room draws this part itself.
        if (uTakenCount > 0 && takenAt(vSpot) > ${grain}) discard;
        if (uCut.x != 0.0 && (vSpot.x - uCut.y) * uCut.x > 0.0 && vSpot.y > ${CUT_FLOOR}) discard;
        // Of what is around the plot nothing stays standing there, not even the foot of a fence.
        if (uCut.x != 0.0 && vPart.w > 1.5 && (${surface === 'solid' ? '!gl_FrontFacing || ' : ''}vUp < 0.5 && (vSpot.x - uCut.y) * uCut.x > -0.4)) discard;
        #include <clipping_planes_fragment>`,
      )
      if (surface === 'solid') {
        // Indoors there is a ceiling, even when it is not drawn: a black worktop does not mirror the blue sky.
        shader.fragmentShader = shader.fragmentShader.replace('#include <lights_fragment_maps>', `#include <lights_fragment_maps>
        #if defined(RE_IndirectDiffuse) && defined(USE_ENVMAP)
          irradiance = mix(mix(vec3(dot(irradiance, vec3(0.3, 0.5, 0.2))), irradiance, 0.35), irradiance, outdoors);
          // By day the storeys above keep the sky out: what is left is what the walls pass on, and the windows give the rest.
          if (outdoors < 0.5 && uRoofed > 0.0) irradiance = irradiance * mix(1.0, ${BOUNCED.toFixed(2)}, uRoofed) + uDay * uRoofed * ${WINDOW_LIGHT.toFixed(2)} * daylight(vSpot, inverseTransformDirection(normal, viewMatrix));
          // Right under a lamp white keeps its drawing, as in a photo that is exposed for the lamp.
          float strong = max(irradiance.r, max(irradiance.g, irradiance.b));
          float knee = mix(1.5, 5.5, uRoofed);
          if (outdoors < 0.5 && strong > knee) irradiance *= (knee + (strong - knee) / (1.0 + (strong - knee) / 1.1)) / strong;
        #endif
        #if defined(RE_IndirectSpecular) && defined(USE_ENVMAP)
          radiance = mix(vec3(dot(radiance, vec3(0.3, 0.5, 0.2))) * vec3(0.5, 0.48, 0.45), radiance * uOutside, outdoors);
        #endif`)
        // A wall that is cut through shows its inside: that is drawn as one even face.
        shader.fragmentShader = shader.fragmentShader.replace('#include <opaque_fragment>', `if (uCut.x != 0.0 && !gl_FrontFacing) outgoingLight = vec3(0.045, 0.041, 0.038);\n#include <opaque_fragment>`)
      }
      if (surface !== 'plain' && surface !== 'glass' && !shadow) shader.fragmentShader = shader.fragmentShader.replace('#include <lights_fragment_begin>', lights)
      // A card stands for a round clump: both of its sides catch the light of that clump.
      if (surface === 'card') shader.fragmentShader = shader.fragmentShader.replace('#include <normal_fragment_maps>', 'normal = normalize(vNormal);')
      // No two leaves are the same green.
      const tint = surface === 'card' ? 'diffuseColor.rgb *= 0.78 + 0.44 * patches(vSpot.xz * 1.3 + vSpot.y);' : surface === 'leaf' ? 'diffuseColor.rgb *= 0.72 + 0.5 * speck(floor(vSpot.xz * 9.0) + floor(vSpot.y * 9.0) * 3.1);' : ''
      if (surface !== 'plain' && surface !== 'glass' && !surface.endsWith('shade')) shader.fragmentShader = shader.fragmentShader.replace('#include <lights_physical_fragment>', `${tint}\n${weathered(!moves, surface === 'blade')}\n${surface === 'solid' ? `if (vPart.w < 0.5 && uSpotCount > 0) {${spotLight}}\nif (vPart.w < 0.5 && uLitCount > 0) totalEmissiveRadiance += diffuseColor.rgb * litAt(vSpot, inverseTransformDirection(normal, viewMatrix));` : ''}\ndiffuseColor.rgb *= mix(vec3(1.0), uOutside, outdoors);\n// The see-through house stands on solid ground.\ndiffuseColor.a = max(diffuseColor.a, outdoors * step(0.9, vUp) * step(vSpot.y, 0.35));\nfloat nook = 1.0;\n#ifdef USE_AOMAP\n  nook = texture2D(aoMap, vAoMapUv).r;\n#endif\ntotalEmissiveRadiance += diffuseColor.rgb * vec3(1.0, 0.87, 0.7) * ${MODEL_LIGHT.toFixed(2)} * uOpen * (1.0 - outdoors) * (1.0 - 0.68 * smoothstep(0.25, 0.75, dot(diffuseColor.rgb, vec3(0.3, 0.6, 0.1)))) * (0.3 + 0.7 * nook * nook) * (0.5 + 0.35 * max(vUp, 0.0) + 0.25 * max(dot(normal, normalize(vec3(0.5, 0.35, 0.8))), 0.0));\n#include <lights_physical_fragment>`)
    }
    material.customProgramCacheKey = () => `house-parts-${surface}`
  }
}
