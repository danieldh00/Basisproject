import { BufferAttribute, BufferGeometry, Color, DoubleSide, Mesh, ShaderMaterial, Vector2, type IUniform } from 'three'

import type { Point3 } from '../model/schema'

/** Shared by all streams: one clock and one screen size. */
export interface RibbonClock {
  uTime: IUniform<number>
  uScreen: IUniform<Vector2>
  /** Only the part of a line between these heights is drawn: an open level shows no lines of other levels. */
  uBetween: IUniform<Vector2>
}

/**
 * A line that keeps its width in pixels at every distance: a soft glow, a solid core and small lights that run along
 * it. Drawn without depth test, so a stream stays readable behind a wall.
 */
export class Ribbon {
  readonly mesh: Mesh<BufferGeometry, ShaderMaterial>
  private readonly width: IUniform<number> = { value: 2 }
  private readonly speed: IUniform<number> = { value: 0 }
  private readonly opacity: IUniform<number> = { value: 0 }

  constructor(readonly points: Point3[], colour: string, clock: RibbonClock) {
    const count = points.length
    const position = new Float32Array(count * 6)
    const before = new Float32Array(count * 6)
    const after = new Float32Array(count * 6)
    const side = new Float32Array(count * 4)
    const index: number[] = []
    let along = 0
    points.forEach((p, i) => {
      const prev = points[i - 1] ?? p
      const next = points[i + 1] ?? p
      along += Math.hypot(p[0] - prev[0], p[1] - prev[1], p[2] - prev[2])
      for (let k = 0; k < 2; k++) {
        const j = i * 2 + k
        // House (x, y, z) is scene (x, z, -y).
        position.set([p[0], p[2], -p[1]], j * 3)
        before.set([prev[0], prev[2], -prev[1]], j * 3)
        after.set([next[0], next[2], -next[1]], j * 3)
        side.set([k === 0 ? -1 : 1, along], j * 2)
      }
      if (i > 0) index.push(i * 2 - 2, i * 2 - 1, i * 2, i * 2, i * 2 - 1, i * 2 + 1)
    })
    const geometry = new BufferGeometry()
    geometry.setAttribute('position', new BufferAttribute(position, 3))
    geometry.setAttribute('aBefore', new BufferAttribute(before, 3))
    geometry.setAttribute('aAfter', new BufferAttribute(after, 3))
    geometry.setAttribute('aSide', new BufferAttribute(side, 2))
    geometry.setIndex(index)
    const material = new ShaderMaterial({
      transparent: true,
      depthTest: false,
      depthWrite: false,
      side: DoubleSide,
      uniforms: { ...clock, uWidth: this.width, uSpeed: this.speed, uOpacity: this.opacity, uColour: { value: new Color(colour) } },
      vertexShader: /* glsl */ `
        attribute vec3 aBefore;
        attribute vec3 aAfter;
        attribute vec2 aSide;
        uniform vec2 uScreen;
        uniform float uWidth;
        varying vec2 vSide;
        varying float vHeight;
        void main() {
          vHeight = position.y;
          vec4 here = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
          vec4 a = projectionMatrix * modelViewMatrix * vec4(aBefore, 1.0);
          vec4 b = projectionMatrix * modelViewMatrix * vec4(aAfter, 1.0);
          vec2 d = (b.xy / b.w - a.xy / a.w) * uScreen;
          // Straight at the viewer there is no direction on the screen; any will do.
          d = length(d) < 0.001 ? vec2(1.0, 0.0) : normalize(d);
          // The ribbon is four times the core, for the glow.
          here.xy += vec2(-d.y, d.x) * aSide.x * uWidth * 4.0 / uScreen * here.w;
          vSide = aSide;
          gl_Position = here;
        }`,
      fragmentShader: /* glsl */ `
        uniform vec3 uColour;
        uniform float uWidth;
        uniform float uSpeed;
        uniform float uOpacity;
        uniform float uTime;
        uniform vec2 uBetween;
        varying vec2 vSide;
        varying float vHeight;
        void main() {
          if (vHeight < uBetween.x || vHeight > uBetween.y) discard;
          float across = abs(vSide.x) * 4.0;
          float core = 1.0 - smoothstep(0.85, 1.15, across);
          float glow = 0.42 * pow(max(0.0, 1.0 - across / 4.0), 2.2);
          float run = abs(fract((vSide.y - uTime * uSpeed) / 0.62) - 0.5) * 0.62;
          float light = (1.0 - smoothstep(0.055, 0.075, run)) * (1.0 - smoothstep(0.5, 0.72, across));
          vec3 colour = mix(uColour, vec3(1.0), light);
          gl_FragColor = vec4(colour, max(core, glow) * uOpacity);
          #include <colorspace_fragment>
        }`,
    })
    this.mesh = new Mesh(geometry, material)
    this.mesh.frustumCulled = false
    this.mesh.renderOrder = 20
  }

  set(width: number, speed: number, opacity: number): void {
    this.width.value = width
    this.speed.value = speed
    this.opacity.value = opacity
    this.mesh.visible = opacity > 0.01
  }

  dispose(): void {
    this.mesh.geometry.dispose()
    this.mesh.material.dispose()
  }
}
