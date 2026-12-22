import { Vector4, type IUniform, type Material, type WebGLProgramParametersWithUniforms } from 'three'

/**
 * Everything that moves when the house opens is a "part": a wall that sinks, a roof that lifts. All parts share one
 * small table in the shader, so the whole house stays a handful of draw calls.
 */
export const MAX_PARTS = 160
const OPEN = 1000

export interface Part {
  /** Height above which the part is cut away. */
  cut: number
  /** 1 is solid, 0 is gone. */
  fade: number
  lift: number
}

export class Parts {
  readonly uniform: IUniform<Vector4[]> = { value: Array.from({ length: MAX_PARTS }, () => new Vector4(OPEN, 1, 0, 0)) }
  private readonly goals: Part[] = []

  add(): number {
    if (this.goals.length >= MAX_PARTS) throw new Error('Te veel onderdelen in het huisbestand.')
    return this.goals.push({ cut: OPEN, fade: 1, lift: 0 }) - 1
  }

  /** `from` is the top of the part, so a wall sinks from there instead of from the clouds. */
  aim(index: number, goal: Partial<Part>, from: number): void {
    const part = this.goals[index]
    const now = this.uniform.value[index]
    if (part === undefined || now === undefined) return
    part.cut = goal.cut ?? OPEN
    part.fade = goal.fade ?? 1
    part.lift = goal.lift ?? 0
    if (part.cut < OPEN && now.x >= OPEN) now.x = from
    if (part.cut >= OPEN && now.x < OPEN) part.cut = from + 0.01
  }

  /** Moves towards the goals; false once everything stands still. */
  step(seconds: number, jump: boolean): boolean {
    const t = jump ? 1 : 1 - Math.exp(-seconds * 7)
    let moving = false
    this.goals.forEach((goal, i) => {
      const now = this.uniform.value[i]
      if (now === undefined) return
      const next = (from: number, to: number): number => {
        if (from === to) return to
        moving = true
        return Math.abs(to - from) < 0.004 ? to : from + (to - from) * t
      }
      now.set(next(now.x, goal.cut), next(now.y, goal.fade), next(now.z, goal.lift), 0)
    })
    return moving
  }

  /** Teaches a standard or depth material to follow the table. */
  attach(material: Material): void {
    material.onBeforeCompile = (shader: WebGLProgramParametersWithUniforms) => {
      shader.uniforms.uParts = this.uniform
      shader.vertexShader = `attribute vec3 aPart;\nuniform vec4 uParts[${String(MAX_PARTS)}];\nvarying vec3 vPart;\n${shader.vertexShader}`.replace(
        '#include <begin_vertex>',
        `#include <begin_vertex>
        vec4 part = uParts[int(aPart.x + 0.5)];
        vPart = vec3(part.x, part.y, position.y);
        if (aPart.y > -999.0) {
          vPart.z = aPart.y < part.x && part.x < aPart.z ? part.x - 1.0 : part.x + 1.0;
          transformed.y = part.x - 0.0005;
        }
        transformed.y += part.z;`,
      )
      shader.fragmentShader = `varying vec3 vPart;\n${shader.fragmentShader}`.replace(
        '#include <clipping_planes_fragment>',
        `if (vPart.z > vPart.x || fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(0.06711056, 0.00583715)))) >= vPart.y) discard;
        #include <clipping_planes_fragment>`,
      )
    }
    material.customProgramCacheKey = () => 'house-parts'
  }
}
