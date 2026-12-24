import {
  AddEquation, CustomBlending, DepthTexture, HalfFloatType, LinearFilter, Matrix4, Mesh, NearestFilter, NoBlending, OneFactor, OrthographicCamera, PlaneGeometry, Scene, ShaderMaterial, SRGBColorSpace, UnsignedIntType, Vector2, Vector4, WebGLRenderTarget,
  type Object3D, type PerspectiveCamera, type WebGLRenderer,
} from 'three'

import { takenHead, takenUniforms, type TakenUniforms } from './taken'

/** What moves by itself while the camera stands still: running lights, rain and the pulse of a room. */
export const LIVE = 1
/** For what is drawn by itself (`rehearse`); the lights are in it too, because they are part of the program. */
export const ALONE = 2

const vertex = 'varying vec2 vUv; void main() { vUv = uv; gl_Position = vec4(position.xy, 0.0, 1.0); }'
const place = /* glsl */ `
  uniform sampler2D uDepth;
  uniform mat4 uBack;
  /** The spot in front of the camera that this pixel shows, in metres. */
  vec3 at(vec2 uv) {
    // The middle of the pixel that is measured; in between two pixels a wall seen from the side gets stripes.
    vec2 size = vec2(textureSize(uDepth, 0));
    uv = (floor(uv * size) + 0.5) / size;
    vec4 p = uBack * vec4(vec3(uv, texture2D(uDepth, uv).r) * 2.0 - 1.0, 1.0);
    return p.xyz / p.w;
  }`

/** How much of the light from around is blocked nearby: dark corners, and soft shade under everything that stands on a floor. */
const SAMPLES = 14
const shadeFragment = /* glsl */ `
  varying vec2 vUv;
  uniform vec2 uPixel;
  uniform float uScale;
  uniform int uCount;
  ${place}
  void main() {
    if (texture2D(uDepth, vUv).r >= 1.0) { gl_FragColor = vec4(1.0); return; }
    vec3 p = at(vUv);
    // The side with the smallest step is on the same surface.
    vec3 r = at(vUv + vec2(uPixel.x, 0.0)) - p; vec3 l = p - at(vUv - vec2(uPixel.x, 0.0));
    vec3 u = at(vUv + vec2(0.0, uPixel.y)) - p; vec3 d = p - at(vUv - vec2(0.0, uPixel.y));
    vec3 n = normalize(cross(abs(r.z) < abs(l.z) ? r : l, abs(u.z) < abs(d.z) ? u : d));
    float turn = fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715)))) * 6.2832;
    float near = 0.0; float wide = 0.0;
    for (int i = 0; i < ${String(SAMPLES)}; i++) {
      if (i >= uCount) break;
      float k = (float(i) + 0.5) / float(uCount);
      float a = turn + float(i) * 2.39996;
      vec2 way = vec2(cos(a), sin(a)) * uPixel.y * uScale / -p.z;
      // Close by for what touches, farther away for the corners of a room.
      vec3 v = at(vUv + way * vec2(uPixel.x / uPixel.y, 1.0) * (0.03 + 0.22 * k)) - p;
      near += max(0.0, dot(v, n) - 0.012) / (dot(v, v) + 0.012) * step(dot(v, v), 0.16);
      v = at(vUv + way * vec2(uPixel.x / uPixel.y, 1.0) * (0.12 + 0.95 * k)) - p;
      wide += max(0.0, dot(v, n) - 0.03) / (dot(v, v) + 0.1) * step(dot(v, v), 2.6);
    }
    float shade = clamp(1.0 - near * 0.34 / float(uCount), 0.0, 1.0) * clamp(1.0 - wide * 1.0 / float(uCount), 0.0, 1.0);
    gl_FragColor = vec4(vec3(max(0.1, shade)), 1.0);
  }`
/** Takes the grain out of the shade without letting it run over an edge. */
const smoothFragment = /* glsl */ `
  varying vec2 vUv;
  uniform sampler2D uFrom;
  uniform vec2 uStep;
  ${place}
  void main() {
    float here = at(vUv).z;
    float sum = 0.0; float all = 0.0;
    for (int i = -3; i <= 3; i++) {
      vec2 q = vUv + uStep * float(i);
      float w = exp(-float(i * i) * 0.12) * max(0.0001, 1.0 - abs(at(q).z - here) * 3.5 / (1.0 - here * 0.02));
      sum += texture2D(uFrom, q).r * w; all += w;
    }
    gl_FragColor = vec4(vec3(sum / all), 1.0);
  }`
const focus = /* glsl */ `
  uniform mat4 uWorld;
  uniform vec4 uPlot;
  uniform float uOpen;
  /** 0 on the plot, 1 well away from it. */
  float away(vec2 uv) {
    if (uOpen <= 0.0) return 0.0;
    vec4 p = uWorld * vec4(at(uv), 1.0);
    vec2 d = max(max(uPlot.xy - p.xz, p.xz - uPlot.zw), 0.0);
    return smoothstep(0.5, 14.0, length(d)) * uOpen;
  }`
/** A quarter of the size, with in alpha how far away it is, so the house itself never smears into its surroundings. */
const lessFragment = /* glsl */ `
  varying vec2 vUv;
  uniform sampler2D uFrom;
  uniform vec2 uPixel;
  uniform float uFar;
  ${place}
  ${focus}
  void main() {
    vec3 c = vec3(0.0);
    for (int y = 0; y < 2; y++) for (int x = 0; x < 2; x++) c += texture2D(uFrom, vUv + (vec2(float(x), float(y)) - 0.5) * 2.0 * uPixel).rgb * 0.25;
    if (uFar > 0.5) { float w = 0.002 + away(vUv); gl_FragColor = vec4(c * w, w); return; }
    float top = max(c.r, max(c.g, c.b));
    gl_FragColor = vec4(c * smoothstep(0.62, 1.0, top), 1.0);
  }`
const blurFragment = /* glsl */ `
  varying vec2 vUv;
  uniform sampler2D uFrom;
  uniform vec2 uStep;
  void main() {
    vec4 sum = vec4(0.0); float all = 0.0;
    for (int i = -5; i <= 5; i++) { float w = exp(-float(i * i) * 0.09); sum += texture2D(uFrom, vUv + uStep * float(i)) * w; all += w; }
    gl_FragColor = sum / all;
  }`
const showFragment = /* glsl */ `
  varying vec2 vUv;
  uniform sampler2D uColour;
  uniform sampler2D uShade;
  uniform sampler2D uShine;
  uniform sampler2D uSoft;
  uniform float uNight;
  uniform float uSolid;
  uniform float uWeight;
  ${place}
  ${focus}
  ${takenHead}
  /** The shade is worked out at half the size; along an edge only what is as far away counts, so it stays as straight as the edge. */
  float sharp() {
    vec2 size = vec2(textureSize(uShade, 0));
    vec2 q = vUv * size - 0.5; vec2 f = fract(q); vec2 low = (floor(q) + 0.5) / size;
    float here = at(vUv).z; float sum = 0.0; float all = 0.0;
    for (int y = 0; y < 2; y++) for (int x = 0; x < 2; x++) {
      vec2 o = vec2(float(x), float(y)); vec2 uv = low + o / size;
      float w = (x == 0 ? 1.0 - f.x : f.x) * (y == 0 ? 1.0 - f.y : f.y) + 0.001;
      w *= 1.0 / (0.0004 + pow(abs(at(uv).z - here) / -here, 2.0) * 400.0);
      sum += texture2D(uShade, uv).r * w; all += w;
    }
    return sum / all;
  }
  void main() {
    float depth = texture2D(uDepth, vUv).r;
    vec3 c = texture2D(uColour, vUv).rgb;
    // A lifelike room has its shade and its exposure of its own.
    float ready = uTakenCount > 0 && depth < 1.0 ? takenAt((uWorld * vec4(at(vUv), 1.0)).xyz) : 0.0;
    vec3 own = c;
    float shade = mix(1.0, sharp(), uSolid);
    // What gives light itself is not darkened, and shade keeps a little of the colour around it.
    float lamp = smoothstep(0.8, 1.0, max(c.r, max(c.g, c.b))) * uNight;
    shade = mix(shade, 1.0, lamp);
    c *= mix(vec3(shade), pow(vec3(max(shade, 0.001)), vec3(0.86, 1.0, 1.1)), 0.7);
    float far = depth < 1.0 ? away(vUv) : uOpen;
    if (far > 0.0) {
      vec4 soft = texture2D(uSoft, vUv);
      c = mix(c, soft.rgb / max(soft.a, 0.001), smoothstep(0.05, 0.6, far));
      vec3 dim = mix(vec3(0.88, 0.9, 0.93), vec3(0.6, 0.66, 0.78), uNight);
      c *= mix(vec3(1.0), dim, far);
    }
    // By day an open floor is under a roof that is not drawn: lift it, as a camera does with its
    // exposure, and take out the blue of the sky with its white balance.
    float inside = uOpen * (1.0 - uNight) * (1.0 - far);
    c = mix(c, pow(c, vec3(0.71)) * vec3(0.99, 1.0, 1.02), inside);
    // That lift makes colours pale; paint and carpet keep theirs.
    c = max(mix(vec3(dot(c, vec3(0.2126, 0.7152, 0.0722))), c, 1.0 + 0.16 * inside), 0.0);
    c = mix(c, own, ready);
    c += texture2D(uShine, vUv).rgb * mix(0.10, 0.5, uNight) * (1.0 - 0.6 * ready);
    own = c;
    // The look of a film: cool in the shade, warm in the light, and a little more depth in between.
    float grey = dot(c, vec3(0.2126, 0.7152, 0.0722));
    float light = smoothstep(0.0, 0.75, grey);
    // White stays white in a room by day.
    c *= mix(mix(vec3(0.95, 0.99, 1.06), vec3(1.05, 1.0, 0.93), light), vec3(1.0), max(0.25, inside));
    c = mix(vec3(grey), c, 0.93);
    c = mix(c, c * c * (3.0 - 2.0 * c), 0.24 * (1.0 - uNight * 0.6));
    c = mix(c, own, ready);
    vec2 q = vUv - 0.5;
    c *= 1.0 - smoothstep(0.35, 0.95, length(q * vec2(1.0, 0.9)) * 1.3) * mix(0.22, 0.4, uNight);
    gl_FragColor = vec4(clamp(c, 0.0, 1.0) * uWeight, uWeight);
  }`
/**
 * The finished picture on the screen. What a shader leaves out (a cut wall, a wall that makes way) and the shade have hard
 * steps along their edge, which the graphics card does not smooth: this looks along such an edge and softens it (FXAA).
 */
const screenFragment = /* glsl */ `
  varying vec2 vUv;
  uniform sampler2D uColour;
  uniform sampler2D uDepth;
  uniform vec2 uPixel;
  float light(vec3 c) { return dot(c, vec3(0.299, 0.587, 0.114)); }
  void main() {
    vec3 c = texture2D(uColour, vUv).rgb;
    float m = light(c);
    float a = light(texture2D(uColour, vUv + vec2(-1.0, 1.0) * uPixel).rgb);
    float b = light(texture2D(uColour, vUv + vec2(1.0, 1.0) * uPixel).rgb);
    float d = light(texture2D(uColour, vUv + vec2(-1.0, -1.0) * uPixel).rgb);
    float e = light(texture2D(uColour, vUv + vec2(1.0, -1.0) * uPixel).rgb);
    float low = min(m, min(min(a, b), min(d, e)));
    float high = max(m, max(max(a, b), max(d, e)));
    if (high - low > max(0.03, high * 0.12)) {
      vec2 way = vec2((d + e) - (a + b), (a + d) - (b + e));
      float least = max((a + b + d + e) * 0.03125, 0.0078);
      way = clamp(way / (min(abs(way.x), abs(way.y)) + least), -8.0, 8.0) * uPixel;
      vec3 near = 0.5 * (texture2D(uColour, vUv - way / 6.0).rgb + texture2D(uColour, vUv + way / 6.0).rgb);
      vec3 far = near * 0.5 + 0.25 * (texture2D(uColour, vUv - way * 0.5).rgb + texture2D(uColour, vUv + way * 0.5).rgb);
      float l = light(far);
      c = l < low || l > high ? near : far;
    }
    // Fine grain hides the steps in a dark, smooth sky.
    c += (fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715)))) - 0.5) / 200.0;
    gl_FragColor = vec4(c, 1.0);
    gl_FragDepth = texture2D(uDepth, vUv).r;
  }`
/** A picture that stays is drawn so many times, each a part of a pixel aside, and averaged: straight edges and calm detail. */
const STILLS: [number, number][] = [[-0.25, 0.1], [0.12, 0.3], [0.2, -0.28]]

function canvasTarget(size: number): WebGLRenderTarget {
  const target = new WebGLRenderTarget(size, size, { samples: 4, minFilter: LinearFilter, magFilter: LinearFilter, colorSpace: SRGBColorSpace })
  // Three gives the smooth copy and the picture itself different formats for this kind of target, and copying between
  // the two then fails: the house was gone as soon as it stood still. A named format is the same for both.
  target.texture.internalFormat = 'RGBA8'
  target.depthTexture = new DepthTexture(size, size, UnsignedIntType)
  target.depthTexture.minFilter = target.depthTexture.magFilter = NearestFilter
  // Drawn exactly as on the screen: the same tone mapping and colour space.
  Object.assign(target, { isXRRenderTarget: true })
  return target
}

export interface Mood {
  /** 0 by day, 1 in the dark. */
  night: number
  /** An open floor: what lies around the plot steps back and gets out of focus. */
  open: boolean
  /** A see-through house has no shade of its own. */
  solid: number
}

/**
 * The last hand on the picture: shade where things touch, a soft shine around what is bright, surroundings that are out of
 * focus, and the colours of a film. The drawn house is kept with its depth: while nobody turns it only the running lights
 * are drawn again, on top of the finished picture. A phone then does a few per cent of the work and stays cool.
 */
export class Finish {
  private readonly target: WebGLRenderTarget
  /** As small as can be, for `rehearse`. */
  private readonly stage: WebGLRenderTarget
  /** The finished picture, before its edges are softened. */
  private readonly done = new WebGLRenderTarget(1, 1, { type: HalfFloatType, depthBuffer: false, minFilter: LinearFilter, magFilter: LinearFilter })
  private readonly shade: [WebGLRenderTarget, WebGLRenderTarget]
  private readonly shine: [WebGLRenderTarget, WebGLRenderTarget]
  private readonly soft: [WebGLRenderTarget, WebGLRenderTarget]
  private readonly scene = new Scene()
  private readonly camera = new OrthographicCamera(-1, 1, 1, -1, 0, 1)
  private readonly plane = new PlaneGeometry(2, 2)
  private readonly screen: Mesh<PlaneGeometry, ShaderMaterial>
  private readonly passes: Record<'shade' | 'smooth' | 'less' | 'blur' | 'show' | 'screen', ShaderMaterial>
  private readonly size = new Vector2()
  private readonly back = new Matrix4()
  private readonly plot = new Vector4()
  private readonly straight = new Matrix4()

  /** `plot` is the ground around the house: from and to in x, and from and to in depth of the scene. */
  constructor(private readonly renderer: WebGLRenderer, [x0, x1]: [number, number], [z0, z1]: [number, number], taken: TakenUniforms = takenUniforms()) {
    this.plot.set(x0, z0, x1, z1)
    this.target = canvasTarget(1)
    this.stage = canvasTarget(8)
    const pair = (): [WebGLRenderTarget, WebGLRenderTarget] => [0, 1].map(() => new WebGLRenderTarget(1, 1, { depthBuffer: false, minFilter: LinearFilter, magFilter: LinearFilter })) as [WebGLRenderTarget, WebGLRenderTarget]
    this.shade = pair()
    this.shine = pair()
    this.soft = pair()
    const depth = { value: this.target.depthTexture }
    const shared = { uDepth: depth, uBack: { value: this.back }, uWorld: { value: new Matrix4() }, uPlot: { value: this.plot }, uOpen: { value: 0 } }
    const make = (fragmentShader: string, own: Record<string, { value: unknown }>): ShaderMaterial =>
      new ShaderMaterial({ vertexShader: vertex, fragmentShader, uniforms: { ...shared, ...own }, blending: NoBlending, depthTest: false, depthWrite: false, toneMapped: false })
    this.passes = {
      shade: make(shadeFragment, { uPixel: { value: new Vector2() }, uScale: { value: 1 }, uCount: { value: SAMPLES } }),
      smooth: make(smoothFragment, { uFrom: { value: null }, uStep: { value: new Vector2() } }),
      less: make(lessFragment, { uFrom: { value: this.target.texture }, uPixel: { value: new Vector2() }, uFar: { value: 0 } }),
      blur: make(blurFragment, { uFrom: { value: null }, uStep: { value: new Vector2() } }),
      show: make(showFragment, {
        uColour: { value: this.target.texture }, uShade: { value: this.shade[0].texture }, uShine: { value: this.shine[0].texture }, uSoft: { value: this.soft[0].texture }, uNight: { value: 0 }, uSolid: { value: 1 }, uWeight: { value: 1 }, ...taken,
      }),
      screen: make(screenFragment, { uColour: { value: this.done.texture }, uPixel: { value: new Vector2() } }),
    }
    Object.assign(this.passes.show, { blendEquation: AddEquation, blendSrc: OneFactor, blendDst: OneFactor })
    this.passes.screen.depthTest = this.passes.screen.depthWrite = true
    this.passes.screen.depthFunc = 1
    this.screen = new Mesh(this.plane, this.passes.show)
    this.screen.frustumCulled = false
    this.scene.add(this.screen)
  }

  /**
   * Draws something once where nobody sees it. A graphics card gets a program and its shapes really ready at the first
   * drawing; without this that would hold up the picture when a floor opens.
   */
  rehearse(object: Object3D, scene: Scene, camera: PerspectiveCamera): void {
    const { renderer, stage } = this
    const { shadowMap } = renderer
    const due = shadowMap.needsUpdate
    const { visible, frustumCulled } = object
    const { mask } = object.layers
    const eye = camera.clone()
    eye.layers.set(ALONE)
    shadowMap.needsUpdate = false
    object.visible = true
    object.frustumCulled = false
    object.layers.enable(ALONE)
    renderer.setRenderTarget(stage)
    renderer.render(scene, eye)
    renderer.setRenderTarget(null)
    object.layers.mask = mask
    object.visible = visible
    object.frustumCulled = frustumCulled
    shadowMap.needsUpdate = due
  }

  private set(pass: ShaderMaterial, values: Record<string, unknown>): void {
    for (const [key, value] of Object.entries(values)) {
      const uniform = pass.uniforms[key]
      if (uniform !== undefined) uniform.value = value
    }
  }

  private run(pass: ShaderMaterial, to: WebGLRenderTarget | null, values: Record<string, unknown>): void {
    this.set(pass, values)
    this.screen.material = pass
    this.renderer.setRenderTarget(to)
    this.renderer.render(this.scene, this.camera)
  }

  /**
   * Draws everything that stands still. `scale` is the size of the picture against that of the screen. A picture that is
   * gone again in the next frame is `quick`, with less shade. `once` leaves out the averaging: something in it keeps moving.
   */
  take(scene: Scene, camera: PerspectiveCamera, mood: Mood, quick: boolean, scale = 1, once = quick): void {
    const { renderer, size, passes } = this
    renderer.getDrawingBufferSize(size)
    const [w, h] = [Math.max(1, Math.round(size.x * scale)), Math.max(1, Math.round(size.y * scale))]
    this.target.setSize(w, h)
    this.done.setSize(w, h)
    for (const t of this.shade) t.setSize(Math.ceil(w / 2), Math.ceil(h / 2))
    for (const t of [...this.shine, ...this.soft]) t.setSize(Math.ceil(w / 4), Math.ceil(h / 4))
    for (const pass of Object.values(passes)) this.set(pass, { uWorld: camera.matrixWorld, uOpen: mood.open ? 1 : 0 })
    this.set(passes.show, { uNight: mood.night, uSolid: mood.solid })
    this.set(passes.screen, { uPixel: new Vector2(1 / w, 1 / h) })
    const { projectionMatrix, projectionMatrixInverse } = camera
    this.straight.copy(projectionMatrix)
    const steps = once ? [[0, 0] as const] : STILLS
    steps.forEach(([x, y], i) => {
      projectionMatrix.copy(this.straight)
      projectionMatrix.elements[8] += (2 * x) / w
      projectionMatrix.elements[9] += (2 * y) / h
      projectionMatrixInverse.copy(projectionMatrix).invert()
      this.once(scene, camera, mood, quick, w, h)
      passes.show.blending = i === 0 ? NoBlending : CustomBlending
      this.run(passes.show, this.done, { uWeight: 1 / steps.length })
      // Nothing moves between these drawings of one picture.
      scene.matrixWorldAutoUpdate = false
    })
    scene.matrixWorldAutoUpdate = true
    projectionMatrix.copy(this.straight)
    projectionMatrixInverse.copy(projectionMatrix).invert()
    renderer.autoClear = true
    renderer.setRenderTarget(null)
  }

  /** One drawing of the house with its shade, its shine and its blurred surroundings. */
  private once(scene: Scene, camera: PerspectiveCamera, mood: Mood, quick: boolean, w: number, h: number): void {
    const { renderer, passes } = this
    const [hw, hh] = [Math.ceil(w / 2), Math.ceil(h / 2)]
    const [qw, qh] = [Math.ceil(w / 4), Math.ceil(h / 4)]
    renderer.autoClear = true
    camera.layers.set(0)
    renderer.setRenderTarget(this.target)
    renderer.render(scene, camera)
    camera.layers.enable(LIVE)
    renderer.autoClear = false
    this.back.copy(camera.projectionMatrixInverse)

    const [a, b] = this.shade
    // Pixels per metre at one metre distance, in the half picture.
    this.run(passes.shade, a, { uPixel: new Vector2(1 / hw, 1 / hh), uScale: (hh * camera.projectionMatrix.elements[5]) / 2, uCount: quick ? 8 : SAMPLES })
    this.run(passes.smooth, b, { uFrom: a.texture, uStep: new Vector2(1 / hw, 0) })
    this.run(passes.smooth, a, { uFrom: b.texture, uStep: new Vector2(0, 1 / hh) })
    // As wide on every screen.
    const reach = h / 4 / 230
    const spread = ([to, by]: [WebGLRenderTarget, WebGLRenderTarget], far: boolean, wide: number): void => {
      this.run(passes.less, to, { uPixel: new Vector2(1 / w, 1 / h), uFar: far ? 1 : 0 })
      this.run(passes.blur, by, { uFrom: to.texture, uStep: new Vector2((wide * reach) / qw, 0) })
      this.run(passes.blur, to, { uFrom: by.texture, uStep: new Vector2(0, (wide * reach) / qh) })
    }
    spread(this.shine, false, 1.6)
    if (mood.open) spread(this.soft, true, 0.9)
  }

  /** The finished picture on the screen, with what moves on top. `placed`: straight after `take`, so everything has its place. */
  show(scene: Scene, camera: PerspectiveCamera, placed = false): void {
    const { renderer } = this
    const { background } = scene
    this.run(this.passes.screen, null, {})
    renderer.autoClear = false
    scene.background = null
    camera.layers.set(LIVE)
    // Only the whole house may draw the shadows: here they would hold nothing but what moves.
    const due = renderer.shadowMap.needsUpdate
    renderer.shadowMap.needsUpdate = false
    scene.matrixWorldAutoUpdate = !placed
    renderer.render(scene, camera)
    scene.matrixWorldAutoUpdate = true
    renderer.shadowMap.needsUpdate = due
    camera.layers.enable(0)
    scene.background = background
    renderer.autoClear = true
  }

  dispose(): void {
    for (const t of [this.target, this.stage]) t.depthTexture?.dispose()
    for (const t of [this.target, this.stage, this.done, ...this.shade, ...this.shine, ...this.soft]) t.dispose()
    for (const m of Object.values(this.passes)) m.dispose()
    this.plane.dispose()
  }
}
