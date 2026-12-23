import { Color, DoubleSide, FrontSide, MeshDepthMaterial, MeshStandardMaterial, ShaderChunk, Vector2, Vector3, Vector4, type IUniform, type Texture } from 'three'

import type { LifelikeRoom, RoomMaterial } from '../model/lifelike'
import { GRAIN, uGrain } from './taken'

export const MAX_GROUPS = 48
/** Lamps and windows the relief of a wall or a sofa is lit from. */
export const MAX_SOURCES = 20
const MAX_MIRRORS = 8

export interface LifelikeUniforms {
  /** All light of the lamps, the sky and what the sun gives back, added up. */
  uLight: IUniform<Texture | null>
  uLevel: IUniform<number>
  uLeast: IUniform<number>
  uExposure: IUniform<number>
  uSun: IUniform<Color>
  uSource: IUniform<Vector4[]>
  uMirrorLow: IUniform<Vector3[]>
  uMirrorHigh: IUniform<Vector3[]>
  uMirrorAt: IUniform<Vector3[]>
  uSeen: IUniform<number[]>
  /** 0: the house draws this room, 1: this one is there. */
  uTaken: IUniform<number>
  /** Where the house is cut through; the same one as for the house itself. */
  uCut: IUniform<Vector2>
}

export function lifelikeUniforms(room: LifelikeRoom, uCut: IUniform<Vector2> = { value: new Vector2() }): LifelikeUniforms {
  const mirror = (pick: (m: LifelikeRoom['mirrors'][number]) => Vector3): Vector3[] => Array.from({ length: MAX_MIRRORS }, (_, i) => {
    const m = room.mirrors[Math.min(i, room.mirrors.length - 1)]
    return m === undefined ? new Vector3() : pick(m)
  })
  return {
    uLight: { value: null }, uLevel: { value: 1 }, uLeast: { value: 0 }, uExposure: { value: 1 }, uSun: { value: new Color(0, 0, 0) },
    uSource: { value: Array.from({ length: MAX_SOURCES }, () => new Vector4()) },
    uMirrorLow: { value: mirror((m) => new Vector3(m.x[0], m.z[0], -m.y[1])) },
    uMirrorHigh: { value: mirror((m) => new Vector3(m.x[1], m.z[1], -m.y[0])) },
    uMirrorAt: { value: mirror((m) => new Vector3(m.centre[0], m.centre[2], -m.centre[1])) },
    uSeen: { value: Array.from({ length: MAX_GROUPS }, () => 1) },
    uTaken: { value: 0 },
    uCut,
  }
}

const seen = `uniform float uSeen[${String(MAX_GROUPS)}];\nattribute float aGroup;\nvarying float vSeen;`
/** The lamps and the sky are in the pictures of light: only the sun still shines on the shapes. */
const onlySun = ShaderChunk.lights_fragment_begin
  .replace('NUM_POINT_LIGHTS > 0', '0 > 1').replace('NUM_SPOT_LIGHTS > 0', '0 > 1')
  .replace(/getDirectionalLightInfo\([^;]*;/, (line) => `${line}\n directLight.color *= uSun;`)
const film = ShaderChunk.tonemapping_pars_fragment.replace(/toneMappingExposure/g, 'uExposure')

/**
 * In the cut house a kitchen or a cupboard against the wall that is gone is seen from behind. Its back is taken off, and so
 * is what is then seen from the inside, or it would hide the room.
 */
const opened = /* glsl */ `
  float past = (vAt.x - uCut.y) * uCut.x;
  if (uCut.x != 0.0 && (past > -0.06 || (past > -0.75 && !gl_FrontFacing))) discard;`

const received = /* glsl */ `
  vec3 lit = texture2D(uLight, vLight).rgb;
  float own = dot(lit, vec3(0.3, 0.59, 0.11));
  lit += uLeast * exp(-dot(lit, vec3(1.0)) / max(uLeast * 2.0, 0.000001));
  vec3 way = inverseTransformDirection(geometryNormal, viewMatrix);
  vec3 flat_ = inverseTransformDirection(nonPerturbedNormal, viewMatrix);
  // Where the light comes from here: every lamp and window by its strength and distance. The relief follows it.
  vec3 from = vec3(0.0);
  for (int i = 0; i < ${String(MAX_SOURCES)}; i++) {
    vec3 to = uSource[i].xyz - vAt; float far = max(dot(to, to), 0.04);
    from += normalize(to) * uSource[i].w / far * max(0.0, dot(to, flat_) / sqrt(far) + 0.2);
  }
  float strong = length(from);
  if (strong > 0.000001) {
    from /= strong;
    lit *= clamp(mix(1.0, (max(dot(way, from), 0.0) + 0.45) / (max(dot(flat_, from), 0.0) + 0.45), 0.85), 0.35, 1.8);
  }
  irradiance += lit * PI;
  #ifdef USE_ENVMAP
  {
    vec3 back = reflect(-geometryViewDir, geometryNormal);
    back = inverseTransformDirection(normalize(mix(back, geometryNormal, pow4(material.roughness))), viewMatrix);
    // The reflection belongs to the walls around this spot, not to something far away.
    int here = ${String(MAX_MIRRORS - 1)};
    for (int i = ${String(MAX_MIRRORS - 1)}; i >= 0; i--) if (all(greaterThan(vAt, uMirrorLow[i] - 0.05)) && all(lessThan(vAt, uMirrorHigh[i] + 0.05))) here = i;
    vec3 low = uMirrorLow[here]; vec3 high = uMirrorHigh[here];
    vec3 p = clamp(vAt, low + 0.01, high - 0.01);
    vec3 reach = max((high - p) / back, (low - p) / back);
    vec3 hit = p + back * min(min(reach.x, reach.y), reach.z);
    vec3 look = mix(normalize(hit - uMirrorAt[here]), back, smoothstep(0.5, 1.0, material.roughness));
    // Nothing shines where hardly any light comes.
    float open = clamp(pow(own / uLevel, 0.7), 0.06, 1.15);
    radiance += textureLod(envMap, look, roughnessToMip(material.roughness)).rgb * open;
  }
  #endif`

/** A material of the lifelike room: its own light, reflections and exposure, whatever the house around it does. */
export function dress(name: string, m: RoomMaterial, shared: LifelikeUniforms, picture: (name: string, coloured: boolean, repeat?: [number, number]) => Texture | null): MeshStandardMaterial {
  const material = new MeshStandardMaterial({ roughness: m.roughness, metalness: m.metalness, side: m.both ? DoubleSide : FrontSide, toneMapped: false, fog: false })
  if (m.colour !== undefined) material.color.set(m.colour)
  if (m.map !== undefined) material.map = picture(m.map, true)
  if (m.normal !== undefined) {
    material.normalMap = picture(m.normal, false, m.grain)
    material.normalScale.setScalar(m.bump)
  }
  if (m.shine !== undefined) material.roughnessMap = picture(m.shine, false)
  if (m.clear !== undefined) {
    material.transparent = true
    material.opacity = m.clear
    material.depthWrite = false
  }
  material.name = name
  material.onBeforeCompile = (shader) => {
    Object.assign(shader.uniforms, { uGrain }, shared)
    shader.vertexShader = `${seen}\nattribute vec2 aLight;\nvarying vec2 vLight;\nvarying vec3 vAt;\n${shader.vertexShader}`
      .replace('#include <begin_vertex>', `#include <begin_vertex>
        vLight = aLight; vAt = position; vSeen = uSeen[int(aGroup + 0.5)];
        if (vSeen <= 0.0) transformed = vec3(0.0);`)
    shader.fragmentShader = `uniform float uGrain;\nuniform sampler2D uLight;\nuniform float uLevel;\nuniform float uLeast;\nuniform float uTaken;\nuniform vec2 uCut;\nuniform vec3 uSun;\nuniform vec4 uSource[${String(MAX_SOURCES)}];\nuniform vec3 uMirrorLow[${String(MAX_MIRRORS)}];\nuniform vec3 uMirrorHigh[${String(MAX_MIRRORS)}];\nuniform vec3 uMirrorAt[${String(MAX_MIRRORS)}];\nvarying vec2 vLight;\nvarying vec3 vAt;\nvarying float vSeen;\n${film}\n${shader.fragmentShader}`
      .replace('#include <clipping_planes_fragment>', `if (${GRAIN} >= min(vSeen, uTaken)) discard;\n${opened}\n#include <clipping_planes_fragment>`)
      .replace('#include <lights_fragment_begin>', onlySun)
      .replace('#include <lights_fragment_maps>', received)
      .replace('#include <tonemapping_fragment>', 'gl_FragColor.rgb = AgXToneMapping(gl_FragColor.rgb);')
  }
  material.customProgramCacheKey = () => 'lifelike'
  return material
}

/** What throws the shadow: the whole room, also the walls that are left out of the picture. Only curtains come and go. */
export function shadowOf(uCast: IUniform<number[]>): MeshDepthMaterial {
  const material = new MeshDepthMaterial({ side: DoubleSide })
  material.onBeforeCompile = (shader) => {
    shader.uniforms.uSeen = uCast
    shader.vertexShader = `${seen}\n${shader.vertexShader}`.replace('#include <begin_vertex>', '#include <begin_vertex>\nif (uSeen[int(aGroup + 0.5)] < 0.5) transformed = vec3(0.0);')
  }
  material.customProgramCacheKey = () => 'lifelike-shadow'
  return material
}
