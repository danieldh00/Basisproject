import { Color, DataTexture, LinearFilter, Mesh, MultiplyBlending, OrthographicCamera, PlaneGeometry, Scene, ShaderMaterial, Vector2, Vector4, WebGLRenderTarget, type Texture, type WebGLRenderer } from 'three'

import type { Pose } from '../model/furniture'
import type { Furniture } from '../model/lifelike'

/** Pixels of the picture, along both sides of the room. */
const SIZE = 1024
/** Squares in the picture of shades, along both sides. */
const TILES = 8

/**
 * What the furniture takes away from the light on the floor, seen from above (ADR 0102). Each piece brings its own shade along, so one
 * that was moved does not float. Drawn again only when something moves.
 */
export class Shades {
  readonly target = new WebGLRenderTarget(SIZE, SIZE, { depthBuffer: false, minFilter: LinearFilter, magFilter: LinearFilter })
  /** The corner of the picture in the scene, and one over its size. */
  readonly box: Vector4
  private readonly scene = new Scene()
  private readonly camera: OrthographicCamera
  private readonly plane = new PlaneGeometry(2, 2)
  private readonly sheets = new Map<string, Mesh<PlaneGeometry, ShaderMaterial>>()

  constructor(private readonly renderer: WebGLRenderer, picture: Texture, pieces: Furniture[], x: [number, number], y: [number, number]) {
    this.box = new Vector4(x[0], y[0], 1 / (x[1] - x[0]), 1 / (y[1] - y[0]))
    this.camera = new OrthographicCamera(x[0], x[1], y[1], y[0], -1, 1)
    this.scene.background = new Color(1, 1, 1)
    for (const { id, shade } of pieces) {
      if (shade === undefined) continue
      const material = new ShaderMaterial({
        depthTest: false, depthWrite: false, transparent: true, blending: MultiplyBlending, premultipliedAlpha: true, toneMapped: false,
        uniforms: { uPicture: { value: picture }, uTile: { value: new Vector2(...shade.tile) } },
        vertexShader: 'varying vec2 vUv; void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
        // Half a pixel stays free, or the square next to it would show at the edge.
        fragmentShader: `varying vec2 vUv; uniform sampler2D uPicture; uniform vec2 uTile;
          void main() { gl_FragColor = vec4(texture2D(uPicture, (uTile + clamp(vUv, 0.004, 0.996)) / ${String(TILES)}.0).rgb, 1.0); }`,
      })
      const sheet = new Mesh(this.plane, material)
      sheet.scale.set(shade.reach, shade.reach, 1)
      sheet.frustumCulled = false
      this.sheets.set(id, sheet)
      this.scene.add(sheet)
    }
  }

  /** `poses`: where the pieces are that are in the room. */
  draw(poses: Map<string, Pose>): void {
    for (const [id, sheet] of this.sheets) {
      const pose = poses.get(id)
      sheet.visible = pose !== undefined
      if (pose === undefined) continue
      sheet.position.set(pose.at[0], pose.at[1], 0)
      sheet.rotation.z = (pose.turn * Math.PI) / 180
    }
    const { renderer } = this
    const { shadowMap } = renderer
    const due = shadowMap.needsUpdate
    const before = renderer.getRenderTarget()
    shadowMap.needsUpdate = false
    renderer.setRenderTarget(this.target)
    renderer.render(this.scene, this.camera)
    renderer.setRenderTarget(before)
    shadowMap.needsUpdate = due
  }

  dispose(): void {
    this.target.dispose()
    this.plane.dispose()
    for (const { material } of this.sheets.values()) material.dispose()
  }
}

/** Nothing takes any light away. */
export function noShade(): DataTexture {
  const texture = new DataTexture(new Uint8Array([255, 255, 255, 255]), 1, 1)
  texture.needsUpdate = true
  return texture
}
