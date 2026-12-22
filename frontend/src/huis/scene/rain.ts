import { BufferAttribute, BufferGeometry, LineSegments, NormalBlending, Points, ShaderMaterial, Vector2, Vector3, Vector4, type Camera } from 'three'

import type { Air } from '../model/air'
import { seeded } from './random'

const SIZE = 34
const HEIGHT = 17

/** Falls in a block of air around the viewer's subject; `uHouse` keeps it out of the house itself. */
const fall = /* glsl */ `
  attribute vec4 aDrop;
  uniform float uTime, uAmount, uTop, uSpeed;
  uniform vec2 uDrift, uMoved;
  uniform vec3 uMiddle;
  uniform vec4 uHouse;
  varying float vSeen;
  vec3 dropAt(float later) {
    float speed = uSpeed * (0.8 + 0.4 * aDrop.w);
    float y = mod(aDrop.y * ${HEIGHT.toFixed(1)} - uTime * speed, ${HEIGHT.toFixed(1)}) - later * speed;
    vec2 moved = uMoved + uDrift * later;
    vec2 p = mod(aDrop.xz * ${SIZE.toFixed(1)} + moved - uMiddle.xz, ${SIZE.toFixed(1)}) - ${(SIZE / 2).toFixed(1)} + uMiddle.xz;
    return vec3(p.x, y, p.y);
  }
  float seen(vec3 p) {
    bool inside = p.x > uHouse.x && p.x < uHouse.y && p.z > uHouse.z && p.z < uHouse.w && p.y < uTop;
    vec2 edge = abs(p.xz - uMiddle.xz) / ${(SIZE / 2).toFixed(1)};
    return aDrop.w < uAmount && !inside && p.y > 0.0 ? 1.0 - smoothstep(0.6, 1.0, max(edge.x, edge.y)) : 0.0;
  }`

/** Rain and snow, drawn as thin lines and soft flakes that the graphics chip moves by itself. */
export class Rain {
  readonly drops: LineSegments<BufferGeometry, ShaderMaterial>
  readonly flakes: Points<BufferGeometry, ShaderMaterial>
  private readonly shared = {
    uTime: { value: 0 }, uTop: { value: 9 }, uMiddle: { value: new Vector3() }, uHouse: { value: new Vector4() },
  }

  constructor(small: boolean) {
    const rnd = seeded(5)
    const make = (count: number, ends: number): BufferGeometry => {
      const data = new Float32Array(count * ends * 4)
      const end = new Float32Array(count * ends)
      for (let i = 0; i < count; i++) {
        const drop = [rnd(), rnd(), rnd(), rnd()]
        for (let k = 0; k < ends; k++) {
          data.set(drop, (i * ends + k) * 4)
          end[i * ends + k] = k
        }
      }
      const geometry = new BufferGeometry()
      geometry.setAttribute('position', new BufferAttribute(new Float32Array(count * ends * 3), 3))
      geometry.setAttribute('aDrop', new BufferAttribute(data, 4))
      geometry.setAttribute('aEnd', new BufferAttribute(end, 1))
      return geometry
    }
    const own = (speed: number): Record<string, { value: unknown }> => ({ ...this.shared, uAmount: { value: 0 }, uSpeed: { value: speed }, uDrift: { value: new Vector2() }, uMoved: { value: new Vector2() }, uLight: { value: 1 }, uSize: { value: 1 } })
    this.drops = new LineSegments(make(small ? 1400 : 4200, 2), new ShaderMaterial({
      uniforms: own(9.5), transparent: true, depthWrite: false, blending: NormalBlending,
      vertexShader: `attribute float aEnd;\n${fall}\nvoid main() { vec3 p = dropAt(aEnd * 0.034); vSeen = seen(dropAt(0.0)) * (1.0 - 0.75 * aEnd); gl_Position = projectionMatrix * viewMatrix * vec4(p, 1.0); }`,
      fragmentShader: 'uniform float uLight; varying float vSeen; void main() { if (vSeen <= 0.0) discard; gl_FragColor = vec4(vec3(0.86, 0.91, 0.98) * uLight, vSeen * 0.34); }',
    }))
    this.flakes = new Points(make(small ? 1200 : 3400, 1), new ShaderMaterial({
      uniforms: own(1.15), transparent: true, depthWrite: false, blending: NormalBlending,
      vertexShader: `uniform float uSize;\n${fall}\nvoid main() { vec3 p = dropAt(0.0); vSeen = seen(p); p.x += sin(uTime * 1.3 + aDrop.x * 40.0) * 0.22; p.z += cos(uTime * 1.1 + aDrop.z * 40.0) * 0.22; vec4 q = viewMatrix * vec4(p, 1.0); gl_Position = projectionMatrix * q; gl_PointSize = uSize * (0.6 + 0.8 * aDrop.y) / -q.z; }`,
      fragmentShader: 'uniform float uLight; varying float vSeen; void main() { float r = length(gl_PointCoord - 0.5); if (vSeen <= 0.0 || r > 0.5) discard; gl_FragColor = vec4(vec3(1.0) * uLight, vSeen * smoothstep(0.5, 0.12, r) * 0.9); }',
    }))
    for (const o of [this.drops, this.flakes]) {
      o.frustumCulled = false
      o.visible = false
      o.renderOrder = 50
    }
  }

  /** Where the house stands (scene x and z) and up to where it keeps the rain out. */
  shelter(x: [number, number], z: [number, number], top: number): void {
    this.shared.uHouse.value.set(x[0], x[1], z[0], z[1])
    this.shared.uTop.value = top
  }

  /** True while something falls. */
  update(air: Air, wind: Vector2, light: number, time: number, seconds: number, middle: Vector3, camera: Camera, height: number): boolean {
    this.shared.uTime.value = time
    this.shared.uMiddle.value.copy(middle)
    const pairs = [[this.drops, air.rain, 0.55], [this.flakes, air.snow, 0.35]] as const
    for (const [object, amount, drift] of pairs) {
      object.visible = amount > 0.01
      const { uniforms } = object.material
      if (uniforms.uAmount !== undefined) uniforms.uAmount.value = Math.min(1, 0.18 + amount * 0.82) * Math.min(1, amount * 8)
      if (uniforms.uLight !== undefined) uniforms.uLight.value = light
      const speed = (uniforms.uDrift?.value as Vector2).copy(wind).multiplyScalar(drift)
      // Added up, so a change of wind bends the rain instead of moving all of it at once.
      const moved = (uniforms.uMoved?.value as Vector2).addScaledVector(speed, seconds)
      moved.set(moved.x % SIZE, moved.y % SIZE)
      if (uniforms.uSize !== undefined) uniforms.uSize.value = height * 0.055 * camera.projectionMatrix.elements[5]
    }
    return air.rain > 0.01 || air.snow > 0.01
  }

  dispose(): void {
    for (const o of [this.drops, this.flakes]) {
      o.geometry.dispose()
      o.material.dispose()
    }
  }
}
