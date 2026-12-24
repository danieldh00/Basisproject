import {
  AddEquation, Box3, BufferGeometry, CustomBlending, DepthTexture, DoubleSide, FloatType, HalfFloatType, LinearFilter, Matrix4, Mesh, NearestFilter,
  NoBlending, OneFactor, OrthographicCamera, PlaneGeometry, RGBAFormat, Scene, ShaderMaterial, Sphere, UnsignedByteType, Vector3, WebGLRenderer,
  WebGLRenderTarget, type Texture,
} from 'three'

import { fingerprint } from '@/api/houseStore'

/**
 * Soft daylight, worked out once on the visitor's own graphics chip: from many directions of the sky it checks which
 * surfaces see it, and adds that up in the light map. That gives the soft corners and shade of an architect's model at
 * no cost while the page runs. A room is lit as if everything above it is lifted off, because that is how it is shown.
 */
const DIRECTIONS = 144
const SHADOW = 1024
/** Raise this when the way the light is worked out changes: kept light of an older way is then not used any more. */
const WAY = 1

const depthVertex = /* glsl */ `
  attribute vec2 aLight;
  uniform float uLevel;
  void main() {
    gl_Position = aLight.x > uLevel + 0.5 ? vec4(2.0, 2.0, 2.0, 1.0) : projectionMatrix * modelViewMatrix * vec4(position, 1.0);
  }`
const collectVertex = /* glsl */ `
  attribute vec2 aLight;
  attribute vec2 uv1;
  uniform float uLevel;
  uniform mat4 uSky;
  uniform vec3 uDirection;
  varying vec3 vSky;
  varying float vFacing;
  void main() {
    vFacing = dot(normal, uDirection);
    vec4 sky = uSky * vec4(position + normal * 0.035 + uDirection * 0.02, 1.0);
    vSky = sky.xyz * 0.5 + 0.5;
    gl_Position = abs(aLight.y - uLevel) > 0.5 ? vec4(2.0, 2.0, 2.0, 1.0) : vec4(uv1 * 2.0 - 1.0, 0.0, 1.0);
  }`
const collectFragment = /* glsl */ `
  uniform sampler2D uDepth;
  varying vec3 vSky;
  varying float vFacing;
  float seen(vec2 o) { return step(vSky.z - 0.0006, texture2D(uDepth, vSky.xy + o / ${SHADOW.toFixed(1)}).r); }
  void main() {
    float weight = max(vFacing, 0.0);
    float open = (seen(vec2(-0.7, -0.4)) + seen(vec2(0.7, 0.4)) + seen(vec2(-0.4, 0.7)) + seen(vec2(0.4, -0.7))) * 0.25;
    gl_FragColor = vec4(open * weight, weight, 0.0, 1.0);
  }`
const screenVertex = /* glsl */ `
  varying vec2 vUv;
  void main() { vUv = uv; gl_Position = vec4(position.xy, 0.0, 1.0); }`
/** Turns the sums into one brightness; empty texels take over their neighbours, so no dark seams appear. */
const finishFragment = /* glsl */ `
  uniform sampler2D uSum;
  uniform float uTexel;
  varying vec2 vUv;
  void main() {
    vec4 here = texture2D(uSum, vUv);
    vec2 total = here.a > 0.0 ? here.rg : vec2(0.0);
    if (here.a <= 0.0) {
      for (int y = -2; y <= 2; y++) for (int x = -2; x <= 2; x++) {
        vec4 near = texture2D(uSum, vUv + vec2(float(x), float(y)) * uTexel);
        if (near.a > 0.0) total += near.rg / float(x * x + y * y);
      }
    }
    float open = total.y > 0.001 ? total.x / total.y : 0.45;
    gl_FragColor = vec4(vec3(mix(0.24, 1.0, open)), 1.0);
  }`

/** The name under which the light of these shapes is kept; null where the browser cannot make one. */
export async function lightKey(geometry: BufferGeometry, atlas: number): Promise<string | null> {
  const lists = ['position', 'normal', 'uv1', 'aLight'].map((name) => geometry.getAttribute(name).array as Float32Array<ArrayBuffer>)
  const shapes = await fingerprint(new Uint8Array(await new Blob(lists).arrayBuffer()))
  return shapes === null ? null : `${String(WAY)} ${String(atlas)} ${shapes}`
}

export interface Bake {
  texture: Texture
  /** Does a part of the work; false when it is finished. */
  step: (directions: number) => boolean
  /** The finished light, one byte per texel. */
  read: () => Promise<Uint8Array<ArrayBuffer>>
  dispose: () => void
}

export function createBake(renderer: WebGLRenderer, geometry: BufferGeometry, atlas: number, levels: number[]): Bake {
  const bounds = new Box3().setFromBufferAttribute(geometry.getAttribute('position') as never).getBoundingSphere(new Sphere())
  const sum = new WebGLRenderTarget(atlas, atlas, { type: HalfFloatType, format: RGBAFormat, minFilter: NearestFilter, magFilter: NearestFilter, depthBuffer: false })
  const result = new WebGLRenderTarget(atlas, atlas, { type: UnsignedByteType, minFilter: LinearFilter, magFilter: LinearFilter, depthBuffer: false })
  const depth = new WebGLRenderTarget(SHADOW, SHADOW, { minFilter: NearestFilter, magFilter: NearestFilter })
  depth.depthTexture = new DepthTexture(SHADOW, SHADOW, FloatType)

  const camera = new OrthographicCamera(-bounds.radius, bounds.radius, bounds.radius, -bounds.radius, 0, bounds.radius * 2)
  const level = { value: 0 }
  const depthMaterial = new ShaderMaterial({
    vertexShader: depthVertex,
    fragmentShader: 'void main() { gl_FragColor = vec4(1.0); }',
    uniforms: { uLevel: level },
    side: DoubleSide,
    colorWrite: false,
  })
  const collectMaterial = new ShaderMaterial({
    vertexShader: collectVertex,
    fragmentShader: collectFragment,
    uniforms: { uLevel: level, uSky: { value: new Matrix4() }, uDirection: { value: new Vector3() }, uDepth: { value: depth.depthTexture } },
    side: DoubleSide,
    depthTest: false,
    depthWrite: false,
    transparent: true,
    blending: CustomBlending,
    blendEquation: AddEquation,
    blendSrc: OneFactor,
    blendDst: OneFactor,
  })
  const finishMaterial = new ShaderMaterial({
    vertexShader: screenVertex,
    fragmentShader: finishFragment,
    uniforms: { uSum: { value: sum.texture }, uTexel: { value: 1 / atlas } },
    depthTest: false,
    depthWrite: false,
    blending: NoBlending,
  })
  const mesh = new Mesh(geometry, depthMaterial)
  mesh.frustumCulled = false
  const scene = new Scene()
  scene.add(mesh)
  const plane = new PlaneGeometry(2, 2)
  const screen = new Mesh(plane, finishMaterial)
  screen.frustumCulled = false
  const screenScene = new Scene()
  screenScene.add(screen)

  let done = 0
  const direction = new Vector3()

  function draw(target: WebGLRenderTarget, what: Scene, clear: boolean): void {
    renderer.setRenderTarget(target)
    if (clear) renderer.clear()
    renderer.render(what, camera)
  }

  function one(index: number): void {
    // Evenly spread over the sky, a little above the horizon.
    const height = 0.04 + (0.96 * (index + 0.5)) / DIRECTIONS
    const angle = index * Math.PI * (3 - Math.sqrt(5))
    const flat = Math.sqrt(1 - height * height)
    direction.set(Math.cos(angle) * flat, height, Math.sin(angle) * flat)
    camera.position.copy(bounds.center).addScaledVector(direction, bounds.radius)
    camera.up.set(0, 0, 1)
    if (Math.abs(direction.z) > 0.95) camera.up.set(1, 0, 0)
    camera.lookAt(bounds.center)
    camera.updateMatrixWorld()
    const uniforms = collectMaterial.uniforms
    ;(uniforms.uSky?.value as Matrix4).multiplyMatrices(camera.projectionMatrix, camera.matrixWorldInverse)
    ;(uniforms.uDirection?.value as Vector3).copy(direction)
    for (const current of levels) {
      level.value = current
      mesh.material = depthMaterial
      draw(depth, scene, true)
      mesh.material = collectMaterial
      draw(sum, scene, false)
    }
  }

  function guarded(run: () => void): void {
    const { autoClear } = renderer
    const target = renderer.getRenderTarget()
    renderer.autoClear = false
    run()
    renderer.setRenderTarget(target)
    renderer.autoClear = autoClear
  }

  return {
    texture: result.texture,
    step(directions) {
      guarded(() => {
        if (done === 0) {
          renderer.setRenderTarget(sum)
          renderer.clear()
        }
        for (let i = 0; i < directions && done < DIRECTIONS; i++) one(done++)
        if (done === DIRECTIONS) draw(result, screenScene, true)
      })
      return done < DIRECTIONS
    },
    async read() {
      const all = new Uint8Array(atlas * atlas * 4)
      await renderer.readRenderTargetPixelsAsync(result, 0, 0, atlas, atlas, all)
      return Uint8Array.from({ length: atlas * atlas }, (_, i) => all[i * 4] ?? 0)
    },
    dispose() {
      for (const item of [sum, result, depth, depth.depthTexture, depthMaterial, collectMaterial, finishMaterial, plane]) item?.dispose()
    },
  }
}
