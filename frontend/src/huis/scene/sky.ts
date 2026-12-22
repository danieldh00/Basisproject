import { BackSide, Color, Mesh, PMREMGenerator, Scene, ShaderMaterial, SphereGeometry, Vector3, type WebGLRenderer, type WebGLRenderTarget } from 'three'

import type { Look } from './look'

const vertexShader = 'varying vec3 vDir; void main() { vDir = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }'
const noise = /* glsl */ `
  float hash(vec2 p) { p = fract(p * vec2(127.1, 311.7)); p += dot(p, p + 34.5); return fract(p.x * p.y); }
  float value(vec2 p) {
    vec2 i = floor(p); vec2 f = fract(p); f = f * f * (3.0 - 2.0 * f);
    return mix(mix(hash(i), hash(i + vec2(1, 0)), f.x), mix(hash(i + vec2(0, 1)), hash(i + 1.0), f.x), f.y);
  }`
/** The sky as a lamp: soft and brighter than a screen can show. */
const lampShader = /* glsl */ `
  uniform vec3 uTop, uSide, uGround, uSunColour, uSun;
  uniform float uStrength;
  varying vec3 vDir;
  void main() {
    vec3 d = normalize(vDir);
    vec3 sky = mix(uSide, uTop, pow(max(d.y, 0.0), 0.55));
    float glow = pow(max(dot(d, uSun), 0.0), 24.0) * uStrength * 0.6;
    gl_FragColor = vec4(mix(uGround, sky, smoothstep(-0.08, 0.06, d.y)) + glow * uSunColour, 1.0);
  }`
/** The sky as it is seen. Its horizon has exactly the colour of the fog, so the ground runs into it without an edge. */
const viewShader = /* glsl */ `
  uniform vec3 uZenith, uHorizon, uSunColour, uSun, uMoon;
  uniform float uNight, uClouds, uDrift, uLit, uWaxing, uFlash;
  varying vec3 vDir;
  ${noise}
  void main() {
    vec3 d = normalize(vDir);
    float up = max(d.y, 0.0);
    vec3 colour = mix(uHorizon, uZenith, 1.0 - exp(-up * 4.2));
    float open = 1.0 - smoothstep(0.35, 0.95, uClouds);
    float side = dot(d, uSun);
    float day = 1.0 - uNight;
    colour += uSunColour * open * smoothstep(-0.12, 0.02, uSun.y) * (0.16 * pow(max(side, 0.0), 10.0) + 0.3 * pow(max(side, 0.0), 180.0));
    vec2 flat2 = d.xz / (up + 0.16);
    float stars = 0.0;
    vec2 cell = floor(d.xz / (up + 0.5) * 110.0);
    vec2 within = fract(d.xz / (up + 0.5) * 110.0) - 0.5;
    float pick = hash(cell);
    if (pick > 0.988) stars = smoothstep(0.28, 0.0, length(within)) * (0.35 + 0.65 * hash(cell + 7.0));
    float clear = 1.0 - smoothstep(0.1, 0.7, uClouds);
    colour += vec3(0.8, 0.88, 1.0) * stars * clear * smoothstep(0.55, 1.0, uNight) * smoothstep(0.02, 0.22, d.y);
    // The moon with its real phase: the lit side looks towards the sun.
    float near = dot(d, uMoon);
    if (near > 0.9994 && uMoon.y > 0.0) {
      vec3 right = normalize(cross(vec3(0.0, 1.0, 0.0), uMoon));
      vec3 over = cross(uMoon, right);
      vec2 p = vec2(dot(d, right), dot(d, over)) / 0.0262;
      float r = length(p);
      float edge = sqrt(max(0.0, 1.0 - p.y * p.y)) * (1.0 - 2.0 * uLit);
      float lit = smoothstep(-0.06, 0.06, (uWaxing > 0.5 ? -p.x : p.x) - edge);
      float face = 0.82 + 0.18 * value(p * 2.6 + 4.0);
      colour = mix(colour, vec3(0.95, 0.95, 0.9) * face, lit * smoothstep(1.0, 0.92, r) * (0.35 + 0.65 * uNight) * (1.0 - 0.9 * smoothstep(0.4, 1.0, uClouds)));
    }
    colour += vec3(0.4, 0.5, 0.75) * 0.3 * uLit * uNight * open * pow(max(near, 0.0), 260.0) * step(0.0, uMoon.y);
    float shape = value(flat2 * 1.1 + uDrift) * 0.55 + value(flat2 * 2.7 + uDrift * 1.6) * 0.3 + value(flat2 * 6.1 + uDrift * 2.0) * 0.15;
    float cover = smoothstep(0.86 - uClouds * 0.72, 1.12 - uClouds * 0.62, shape) * smoothstep(0.0, 0.2, d.y);
    vec3 puff = mix(vec3(1.0, 0.99, 0.97), uHorizon, 0.35 + 0.35 * uClouds) * (1.0 - 0.28 * uClouds * shape);
    colour = mix(colour, mix(puff, uHorizon * 0.8 + uZenith * 0.3, uNight), cover * 0.85);
    // The sun itself: a small bright core, drawn last so thin clouds let it through.
    if (uSun.y > -0.03) colour += mix(uSunColour, vec3(1.0), 0.6) * open * (1.0 - cover * 0.7) * (smoothstep(0.99985, 0.99994, side) * 2.0 + 0.55 * pow(max(side, 0.0), 2600.0)) * day;
    gl_FragColor = vec4(colour + uFlash * vec3(0.5, 0.55, 0.7), 1.0);
    #include <colorspace_fragment>
  }`

/** The sky: a dome that is seen and, from the same colours, the soft light and reflections in the scene. */
export class Dome {
  readonly mesh: Mesh<SphereGeometry, ShaderMaterial>
  private readonly lamp: Mesh<SphereGeometry, ShaderMaterial>
  private readonly studio = new Scene()
  private generator: PMREMGenerator | null = null
  private target: WebGLRenderTarget | null = null

  constructor(private readonly renderer: WebGLRenderer) {
    const colour = (): { value: Color } => ({ value: new Color() })
    const number = (value = 0): { value: number } => ({ value })
    const geometry = new SphereGeometry(50, 48, 24)
    this.lamp = new Mesh(geometry, new ShaderMaterial({
      side: BackSide, vertexShader, fragmentShader: lampShader, uniforms: { uTop: colour(), uSide: colour(), uGround: colour(), uSunColour: colour(), uSun: { value: new Vector3(0, 1, 0) }, uStrength: number() },
    }))
    this.studio.add(this.lamp)
    this.mesh = new Mesh(geometry, new ShaderMaterial({
      side: BackSide, vertexShader, fragmentShader: viewShader, depthTest: false, depthWrite: false, toneMapped: false, fog: false,
      uniforms: {
        uZenith: colour(), uHorizon: colour(), uSunColour: colour(), uSun: { value: new Vector3(0, 1, 0) }, uMoon: { value: new Vector3(0, -1, 0) },
        uNight: number(), uClouds: number(), uDrift: number(), uLit: number(), uWaxing: number(), uFlash: number(),
      },
    }))
    this.mesh.frustumCulled = false
    this.mesh.renderOrder = -100
  }

  set(name: 'uClouds' | 'uDrift' | 'uLit' | 'uWaxing' | 'uFlash', value: number): void {
    const uniform = this.mesh.material.uniforms[name]
    if (uniform !== undefined) uniform.value = value
  }

  paint(look: Look, sun: Vector3, moon: Vector3): void {
    const { uniforms } = this.mesh.material
    ;(uniforms.uZenith?.value as Color).copy(look.zenith)
    ;(uniforms.uHorizon?.value as Color).copy(look.horizon)
    ;(uniforms.uSunColour?.value as Color).copy(look.sun)
    ;(uniforms.uSun?.value as Vector3).copy(sun)
    ;(uniforms.uMoon?.value as Vector3).copy(moon)
    if (uniforms.uNight !== undefined) uniforms.uNight.value = look.night
  }

  /** Works out the light of this sky; the caller decides how often, because it takes a few milliseconds. */
  shine(look: Look, sun: Vector3, scene: Scene): void {
    const { uniforms } = this.lamp.material
    ;(uniforms.uTop?.value as Color).copy(look.top)
    ;(uniforms.uSide?.value as Color).copy(look.side)
    ;(uniforms.uGround?.value as Color).copy(look.ground)
    ;(uniforms.uSunColour?.value as Color).copy(look.sun)
    ;(uniforms.uSun?.value as Vector3).copy(sun)
    if (uniforms.uStrength !== undefined) uniforms.uStrength.value = look.strength
    this.generator ??= new PMREMGenerator(this.renderer)
    const before = this.target
    this.target = this.generator.fromScene(this.studio, 0.02)
    scene.environment = this.target.texture
    before?.dispose()
  }

  /** After the browser gave the 3D context back, nothing on the graphics card is left. */
  reset(): void {
    this.generator?.dispose()
    this.target?.dispose()
    this.generator = null
    this.target = null
  }

  dispose(): void {
    this.reset()
    this.mesh.geometry.dispose()
    this.mesh.material.dispose()
    this.lamp.material.dispose()
  }
}
