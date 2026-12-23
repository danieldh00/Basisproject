import { DataTexture, HalfFloatType, LinearFilter, Mesh, NoBlending, OrthographicCamera, PlaneGeometry, Scene, ShaderMaterial, Vector3, WebGLRenderTarget, type Texture, type WebGLRenderer } from 'three'

/** Four lamps, the sky, the light from above and four places of the sun. */
const PARTS = 10

/** Adds pictures of light up into one, each with its own strength and colour. Only when the light changes, not every frame. */
export class LightMix {
  readonly target: WebGLRenderTarget
  private readonly none = new DataTexture(new Uint8Array([0, 0, 0, 255]), 1, 1)
  private readonly material: ShaderMaterial
  private readonly plane = new PlaneGeometry(2, 2)
  private readonly scene = new Scene()
  private readonly camera = new OrthographicCamera(-1, 1, 1, -1, 0, 1)

  constructor(private readonly renderer: WebGLRenderer, width: number, height: number) {
    this.none.needsUpdate = true
    this.target = new WebGLRenderTarget(width, height, { type: HalfFloatType, depthBuffer: false, minFilter: LinearFilter, magFilter: LinearFilter })
    this.material = new ShaderMaterial({
      depthTest: false, depthWrite: false, blending: NoBlending, toneMapped: false,
      uniforms: { uFrom: { value: Array.from({ length: PARTS }, () => this.none) }, uStrength: { value: Array.from({ length: PARTS }, () => new Vector3()) } },
      vertexShader: 'varying vec2 vUv; void main() { vUv = uv; gl_Position = vec4(position.xy, 0.0, 1.0); }',
      // Kept as the cube root, so the dark parts have enough steps in eight bits.
      fragmentShader: `varying vec2 vUv; uniform sampler2D uFrom[${String(PARTS)}]; uniform vec3 uStrength[${String(PARTS)}];
        void main() { vec3 sum = vec3(0.0); vec3 c; ${Array.from({ length: PARTS }, (_, i) => `c = texture2D(uFrom[${String(i)}], vUv).rgb; sum += c * c * c * uStrength[${String(i)}];`).join(' ')} gl_FragColor = vec4(sum, 1.0); }`,
    })
    const mesh = new Mesh(this.plane, this.material)
    mesh.frustumCulled = false
    this.scene.add(mesh)
  }

  draw(parts: { picture: Texture; strength: [number, number, number] }[]): void {
    const { uFrom, uStrength } = this.material.uniforms as { uFrom: { value: Texture[] }; uStrength: { value: Vector3[] } }
    for (let i = 0; i < PARTS; i++) {
      const part = parts[i]
      uFrom.value[i] = part?.picture ?? this.none
      uStrength.value[i]?.set(...(part?.strength ?? [0, 0, 0]))
    }
    const { renderer } = this
    const { shadowMap } = renderer
    // The shadows of the house wait for the house itself.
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
    this.none.dispose()
    this.material.dispose()
    this.plane.dispose()
  }
}
