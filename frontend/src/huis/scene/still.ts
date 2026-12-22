import {
  DepthTexture, LinearFilter, Mesh, NoBlending, OrthographicCamera, PlaneGeometry, Scene, ShaderMaterial, SRGBColorSpace, UnsignedIntType, Vector2, WebGLRenderTarget, type Camera, type WebGLRenderer,
} from 'three'

/** What moves by itself while the camera stands still: running lights, rain and the pulse of a room. */
export const LIVE = 1

/**
 * The drawn house, kept as a picture with its depth. While nobody turns the house only the running lights are drawn
 * again, on top of this picture: a phone then does a few per cent of the work and stays cool.
 */
export class Still {
  private readonly target: WebGLRenderTarget
  private readonly scene = new Scene()
  private readonly camera = new OrthographicCamera(-1, 1, 1, -1, 0, 1)
  private readonly plane = new PlaneGeometry(2, 2)
  private readonly material: ShaderMaterial
  private readonly size = new Vector2()

  constructor(private readonly renderer: WebGLRenderer) {
    this.target = new WebGLRenderTarget(1, 1, { samples: 4, minFilter: LinearFilter, magFilter: LinearFilter, colorSpace: SRGBColorSpace })
    // Three gives the smooth copy and the picture itself different formats for this kind of target, and copying between
    // the two then fails: the house was gone as soon as it stood still. A named format is the same for both.
    this.target.texture.internalFormat = 'RGBA8'
    this.target.depthTexture = new DepthTexture(1, 1, UnsignedIntType)
    // Drawn exactly as on the screen: the same tone mapping and colour space, so nothing shifts when the picture takes over.
    Object.assign(this.target, { isXRRenderTarget: true })
    this.material = new ShaderMaterial({
      vertexShader: 'varying vec2 vUv; void main() { vUv = uv; gl_Position = vec4(position.xy, 0.0, 1.0); }',
      fragmentShader: 'uniform sampler2D uColour; uniform sampler2D uDepth; varying vec2 vUv; void main() { gl_FragColor = texture2D(uColour, vUv); gl_FragDepth = texture2D(uDepth, vUv).r; }',
      uniforms: { uColour: { value: this.target.texture }, uDepth: { value: this.target.depthTexture } },
      blending: NoBlending,
      depthFunc: 1,
      toneMapped: false,
    })
    const screen = new Mesh(this.plane, this.material)
    screen.frustumCulled = false
    this.scene.add(screen)
  }

  /** Draws everything that stands still into the picture. */
  take(scene: Scene, camera: Camera): void {
    this.renderer.getDrawingBufferSize(this.size)
    this.target.setSize(this.size.x, this.size.y)
    camera.layers.set(0)
    this.renderer.setRenderTarget(this.target)
    this.renderer.render(scene, camera)
    this.renderer.setRenderTarget(null)
    camera.layers.enable(LIVE)
  }

  /** The picture on the screen, with what moves on top. */
  show(scene: Scene, camera: Camera): void {
    const { renderer } = this
    const { background } = scene
    renderer.render(this.scene, this.camera)
    renderer.autoClear = false
    scene.background = null
    camera.layers.set(LIVE)
    renderer.render(scene, camera)
    camera.layers.enable(0)
    scene.background = background
    renderer.autoClear = true
  }

  dispose(): void {
    this.target.depthTexture?.dispose()
    this.target.dispose()
    this.material.dispose()
    this.plane.dispose()
  }
}
